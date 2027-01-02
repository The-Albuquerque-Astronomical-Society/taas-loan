<?php
/**
 * Wait lists for packages that are on loan.
 *
 * Units of the same item ("Name #1", "Name #2") share a Package Number, so they
 * share one wait list. A package without a Package Number has its own.
 *
 * Each place in line is a row in the comments table, like loans are, with its
 * own type. The oldest row is first in line.
 *
 * When a unit is free it is held for the first in line (two free units, the
 * first two), who gets an email. comment_karma is 1 once that email was sent.
 *
 * @package TAAS_Loan_Program
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Joining, leaving and showing wait lists.
 */
class TAAS_Loan_Waitlist {

	/** Comment type. Also used as the comment status, so WordPress never shows or counts these as comments. */
	const TYPE = 'taas_waitlist';

	/** Form field and nonce on the item page. */
	const FIELD = 'taas_waitlist_action';

	/** Admin-post action for the Remove link. */
	const REMOVE_ACTION = 'taas_waitlist_remove';

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'handle_member' ) );
		add_action( 'admin_post_' . self::REMOVE_ACTION, array( __CLASS__, 'handle_remove' ) );
	}

	/**
	 * What identifies a unit's package.
	 *
	 * @param int $post_id Unit's post ID.
	 * @return string
	 */
	private static function key( $post_id ) {
		$number = TAAS_Loan_Package::get( $post_id );
		return '' !== $number ? 'package-' . $number : 'object-' . (int) $post_id;
	}

	/**
	 * Every package, with its units and the members waiting for it, first in line first.
	 *
	 * @return array<string,array{number:string,units:int[],waiting:array<int,array{id:int,post_id:int,user_id:int,since:string,emailed:bool}>}>
	 */
	public static function packages() {
		global $wpdb;
		$ids = get_posts(
			array(
				'post_type'      => 'shared_item',
				'post_status'    => 'any', // Leaves out the trash.
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'orderby'        => 'title',
				'order'          => 'ASC',
				'no_found_rows'  => true,
			)
		);
		update_meta_cache( 'post', $ids );

		$packages = array();
		$keys     = array();
		foreach ( $ids as $id ) {
			$key         = self::key( $id );
			$keys[ $id ] = $key;
			if ( ! isset( $packages[ $key ] ) ) {
				$packages[ $key ] = array(
					'number'  => TAAS_Loan_Package::get( $id ),
					'units'   => array(),
					'waiting' => array(),
				);
			}
			$packages[ $key ]['units'][] = (int) $id;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT c.comment_ID AS id, c.comment_post_ID AS post_id, c.user_id, c.comment_date AS since, c.comment_karma AS emailed
				FROM {$wpdb->comments} c
				INNER JOIN {$wpdb->users} u ON u.ID = c.user_id
				WHERE c.comment_type = %s
				ORDER BY c.comment_ID ASC",
				self::TYPE
			)
		);
		foreach ( (array) $rows as $row ) {
			$key = isset( $keys[ (int) $row->post_id ] ) ? $keys[ (int) $row->post_id ] : '';
			if ( '' === $key || in_array( (int) $row->user_id, array_column( $packages[ $key ]['waiting'], 'user_id' ), true ) ) {
				continue;
			}
			$packages[ $key ]['waiting'][] = array(
				'id'      => (int) $row->id,
				'post_id' => (int) $row->post_id,
				'user_id' => (int) $row->user_id,
				'since'   => $row->since,
				'emailed' => (bool) (int) $row->emailed,
			);
		}
		return $packages;
	}

	/**
	 * Units of a package that nobody has or has requested.
	 *
	 * @param array $package From packages().
	 * @param array $loans   From TAAS_Loan_Shortcodes::loans().
	 * @return int[]
	 */
	private static function free_units( array $package, array $loans ) {
		$free = array();
		foreach ( $package['units'] as $unit ) {
			if ( 'publish' === get_post_status( $unit ) && ( ! isset( $loans[ $unit ] ) || 'in' === $loans[ $unit ]['status'] ) ) {
				$free[] = $unit;
			}
		}
		return $free;
	}

	/**
	 * Available units that are held for members on a wait list.
	 *
	 * @return int[] Unit post IDs.
	 */
	public static function held_units() {
		$loans = TAAS_Loan_Shortcodes::loans();
		$held  = array();
		foreach ( self::packages() as $package ) {
			if ( $package['waiting'] ) {
				$free = self::free_units( $package, $loans );
				if ( count( $package['waiting'] ) >= count( $free ) ) {
					$held = array_merge( $held, $free );
				}
			}
		}
		return $held;
	}

	/**
	 * Whether a member may request an available unit, or it's held for someone ahead of them.
	 *
	 * @param int $post_id Unit's post ID.
	 * @param int $user_id Member.
	 * @return bool
	 */
	public static function can_request( $post_id, $user_id ) {
		return 'in' === TAAS_Loan_Shortcodes::loan( $post_id )['status'] && self::standing( $post_id, $user_id )['free'];
	}

	/**
	 * Email the members a free unit is now held for, once each.
	 *
	 * Call after anything that could free a unit or move the line.
	 *
	 * @param int $post_id Any unit of the package.
	 */
	public static function notify_next( $post_id ) {
		global $wpdb;
		$packages = self::packages();
		$key      = self::key( $post_id );
		if ( empty( $packages[ $key ]['waiting'] ) ) {
			return;
		}
		$free = self::free_units( $packages[ $key ], TAAS_Loan_Shortcodes::loans() );
		foreach ( $packages[ $key ]['waiting'] as $i => $entry ) {
			$emailed = $entry['emailed'];
			if ( ! isset( $free[ $i ] ) ) {
				// No longer held for them. Email again next time it is.
				$emailed = false;
			} elseif ( ! $emailed ) {
				$emailed = TAAS_Loan_Notify::send_available( get_post( $free[ $i ] ), get_userdata( $entry['user_id'] ) );
			}
			if ( $emailed !== $entry['emailed'] ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->update( $wpdb->comments, array( 'comment_karma' => $emailed ? 1 : 0 ), array( 'comment_ID' => $entry['id'] ) );
			}
		}
	}

	/**
	 * A loan's status changed: update the line and email whoever is next.
	 *
	 * @param int    $lending_id Loan record.
	 * @param string $state      Key from TAAS_Loan_Shortcodes::states(), or 'requested'.
	 */
	public static function loan_changed( $lending_id, $state ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$loan = $wpdb->get_row( $wpdb->prepare( "SELECT comment_post_ID AS post_id, user_id FROM {$wpdb->comments} WHERE comment_ID = %d", $lending_id ) );
		if ( ! $loan ) {
			return;
		}
		if ( in_array( $state, array( 'out', 'requested' ), true ) ) {
			// They have it or asked for it, so they're no longer waiting.
			self::leave( (int) $loan->post_id, (int) $loan->user_id );
		} else {
			self::notify_next( (int) $loan->post_id );
		}
	}

	/**
	 * How a member stands with a unit's package.
	 *
	 * @param int $post_id Unit's post ID.
	 * @param int $user_id Member.
	 * @return array{position:int,total:int,free:int,can_join:bool} Place in line (0 = not
	 *               waiting), members waiting, a unit they can request now (0 = none), and whether they can join.
	 */
	public static function standing( $post_id, $user_id ) {
		$packages = self::packages();
		$key      = self::key( $post_id );
		$out      = array(
			'position' => 0,
			'total'    => 0,
			'free'     => 0,
			'can_join' => false,
		);
		if ( ! isset( $packages[ $key ] ) ) {
			return $out;
		}

		$waiting         = array_column( $packages[ $key ]['waiting'], 'user_id' );
		$place           = array_search( (int) $user_id, $waiting, true );
		$out['position'] = false === $place ? 0 : $place + 1;
		$out['total']    = count( $waiting );

		$loans = TAAS_Loan_Shortcodes::loans();
		$busy  = false;
		$mine  = false;
		foreach ( $packages[ $key ]['units'] as $unit ) {
			if ( 'publish' === get_post_status( $unit ) && isset( $loans[ $unit ] ) && in_array( $loans[ $unit ]['status'], array( 'requested', 'out' ), true ) ) {
				$busy = true;
				$mine = $mine || (int) $user_id === $loans[ $unit ]['user_id'];
			}
		}
		// Free units go to the first in line. Anyone can request what's left over.
		$free  = self::free_units( $packages[ $key ], $loans );
		$ahead = $out['position'] ? $out['position'] - 1 : $out['total'];
		if ( count( $free ) > $ahead ) {
			$out['free'] = $free[0];
		}
		$busy = $busy || $free;
		$out['can_join'] = $user_id && $busy && ! $mine && ! $out['free'] && ! $out['position'];
		return $out;
	}

	/**
	 * Add a member to the end of the line, if they can join.
	 *
	 * @param int $post_id Unit's post ID.
	 * @param int $user_id Member.
	 * @return bool Whether they were added.
	 */
	public static function join( $post_id, $user_id ) {
		$user = get_userdata( $user_id );
		if ( ! $user || ! self::standing( $post_id, $user_id )['can_join'] ) {
			return false;
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return (bool) $wpdb->insert(
			$wpdb->comments,
			array(
				'comment_post_ID'      => $post_id,
				'user_id'              => $user_id,
				'comment_type'         => self::TYPE,
				'comment_approved'     => self::TYPE,
				'comment_author'       => $user->display_name,
				'comment_author_email' => $user->user_email,
				'comment_content'      => '',
				'comment_date'         => current_time( 'mysql' ),
				'comment_date_gmt'     => current_time( 'mysql', true ),
			)
		);
	}

	/**
	 * Take a member off a package's wait list.
	 *
	 * @param int $post_id Any unit of the package.
	 * @param int $user_id Member.
	 */
	public static function leave( $post_id, $user_id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT comment_ID AS id, comment_post_ID AS post_id FROM {$wpdb->comments} WHERE comment_type = %s AND user_id = %d", self::TYPE, $user_id ) );
		foreach ( (array) $rows as $row ) {
			if ( self::key( $row->post_id ) === self::key( $post_id ) ) {
				self::delete( $row->id );
			}
		}
		self::notify_next( $post_id );
	}

	/**
	 * Delete one wait list entry (and nothing else in the comments table).
	 *
	 * @param int $entry_id Entry ID.
	 */
	private static function delete( $entry_id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete(
			$wpdb->comments,
			array(
				'comment_ID'   => (int) $entry_id,
				'comment_type' => self::TYPE,
			)
		);
	}

	/**
	 * Join or leave from the item page.
	 */
	public static function handle_member() {
		if ( ! isset( $_POST[ self::FIELD ], $_POST[ self::FIELD . '_nonce' ] ) || ! is_user_logged_in() || ! is_singular( 'shared_item' ) ) {
			return;
		}
		$post_id = get_queried_object_id();
		if ( wp_verify_nonce( sanitize_key( $_POST[ self::FIELD . '_nonce' ] ), self::FIELD . $post_id ) ) {
			if ( 'leave' === $_POST[ self::FIELD ] ) {
				self::leave( $post_id, get_current_user_id() );
			} elseif ( self::join( $post_id, get_current_user_id() ) ) {
				$standing = self::standing( $post_id, get_current_user_id() );
				TAAS_Loan_Notify::send_joined( get_post( $post_id ), wp_get_current_user(), $standing['position'], $standing['total'] );
			}
		}
		wp_safe_redirect( get_permalink( $post_id ) );
		exit;
	}

	/**
	 * Wait list part of the item page, for a logged-in member who doesn't have the item.
	 *
	 * @param WP_Post $post Unit.
	 */
	public static function render_item( $post ) {
		$standing = self::standing( $post->ID, get_current_user_id() );

		if ( $standing['position'] ) {
			echo '<p class="taas-loan-note">';
			/* translators: 1: place in line, 2: number of members waiting. */
			echo esc_html( sprintf( __( 'You are on the wait list: number %1$d of %2$d.', 'sharing-club' ), $standing['position'], $standing['total'] ) );
			if ( $standing['free'] ) {
				echo ' <strong>' . esc_html__( 'It\'s your turn! This package is being held for you.', 'sharing-club' ) . '</strong>';
			}
			echo '</p>';
			self::button( $post, 'leave', __( 'Leave the wait list', 'sharing-club' ), 'taas-loan-button taas-loan-button-outline' );
		}

		if ( $standing['free'] && $standing['free'] !== $post->ID ) {
			$status = TAAS_Loan_Shortcodes::loan( $post->ID )['status'];
			if ( 'in' !== $status ) {
				printf(
					'<p>%1$s <a href="%2$s">%3$s</a></p>',
					esc_html__( 'Another one is available now:', 'sharing-club' ),
					esc_url( get_permalink( $standing['free'] ) ),
					esc_html( get_the_title( $standing['free'] ) )
				);
			}
		} elseif ( $standing['can_join'] ) {
			echo '<p>' . esc_html__( 'Would you like to be added to the wait list?', 'sharing-club' ) . ' ';
			if ( $standing['total'] ) {
				/* translators: %d: number of members waiting. */
				echo esc_html( sprintf( _n( '%d member is waiting.', '%d members are waiting.', $standing['total'], 'sharing-club' ), $standing['total'] ) );
			} else {
				esc_html_e( 'Nobody is waiting yet.', 'sharing-club' );
			}
			echo '</p>';
			self::button( $post, 'join', __( 'Join the wait list', 'sharing-club' ), 'taas-loan-button' );
		}
	}

	/**
	 * A one-button form for the item page.
	 *
	 * @param WP_Post $post   Unit.
	 * @param string  $action 'join' or 'leave'.
	 * @param string  $label  Button text.
	 * @param string  $css    Button classes.
	 */
	private static function button( $post, $action, $label, $css ) {
		?>
		<form method="post" action="<?php echo esc_url( get_permalink( $post ) ); ?>">
			<?php wp_nonce_field( self::FIELD . $post->ID, self::FIELD . '_nonce' ); ?>
			<button type="submit" class="<?php echo esc_attr( $css ); ?>" name="<?php echo esc_attr( self::FIELD ); ?>" value="<?php echo esc_attr( $action ); ?>"><?php echo esc_html( $label ); ?></button>
		</form>
		<?php
	}

	/**
	 * Number of members waiting for each unit's package.
	 *
	 * @return array<int,int> Unit's post ID => members waiting.
	 */
	public static function counts() {
		$counts = array();
		foreach ( self::packages() as $package ) {
			foreach ( $package['units'] as $unit ) {
				$counts[ $unit ] = count( $package['waiting'] );
			}
		}
		return $counts;
	}

	/**
	 * Wait Lists section of the Package Status page.
	 */
	public static function render_admin() {
		$packages = array_filter(
			self::packages(),
			static function ( $package ) {
				return (bool) $package['waiting'];
			}
		);
		$loans    = TAAS_Loan_Shortcodes::loans();
		?>
		<h2 id="taas-wait-lists"><?php esc_html_e( 'Wait Lists', 'sharing-club' ); ?></h2>
		<?php if ( ! $packages ) : ?>
			<p><?php esc_html_e( 'Nobody is waiting for a package.', 'sharing-club' ); ?></p>
			<?php
			return;
		endif;
		?>
		<p><?php esc_html_e( 'Members waiting for a package that is on loan, first in line first. When it comes back, it is held for the first in line and they get an email. Checking it out to a member takes them off the list, and so does their request.', 'sharing-club' ); ?></p>
		<table class="widefat striped">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Package Number', 'sharing-club' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Package', 'sharing-club' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Place in line', 'sharing-club' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Member', 'sharing-club' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Phone', 'sharing-club' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Waiting since', 'sharing-club' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Actions', 'sharing-club' ); ?></th>
				</tr>
			</thead>
			<tbody>
			<?php
			foreach ( $packages as $package ) :
				$units = self::free_units( $package, $loans );
				$free  = $units ? $units[0] : 0;
				foreach ( $package['waiting'] as $i => $entry ) :
					$user   = get_userdata( $entry['user_id'] );
					$member = TAAS_Loan_Notify::member_contact( $user );
					$phones = array_filter( array( $member['mobile'], $member['home'] ) );
					$remove = wp_nonce_url( admin_url( 'admin-post.php?action=' . self::REMOVE_ACTION . '&entry=' . $entry['id'] ), self::REMOVE_ACTION . $entry['id'] );
					?>
				<tr>
					<td><?php echo 0 === $i ? esc_html( '' !== $package['number'] ? $package['number'] : '—' ) : ''; ?></td>
					<td>
						<?php
						if ( 0 === $i ) {
							echo esc_html( implode( ', ', array_map( 'get_the_title', $package['units'] ) ) );
							if ( $free ) {
								echo '<br><strong>' . esc_html__( 'Available now', 'sharing-club' ) . '</strong>';
							}
						}
						?>
					</td>
					<td>
						<?php
						echo (int) $i + 1;
						if ( isset( $units[ $i ] ) ) {
							echo '<br><strong>' . esc_html__( 'Held for them', 'sharing-club' ) . '</strong><br>';
							echo $entry['emailed'] ? esc_html__( 'Email sent', 'sharing-club' ) : esc_html__( 'No email sent yet', 'sharing-club' );
						}
						?>
					</td>
					<td><?php echo esc_html( $member['name'] ); ?><br><a href="<?php echo esc_url( 'mailto:' . $member['email'] ); ?>"><?php echo esc_html( $member['email'] ); ?></a></td>
					<td><?php echo esc_html( $phones ? implode( ', ', $phones ) : '—' ); ?></td>
					<td><?php echo esc_html( mysql2date( TAAS_Loan_Shortcodes::DATE_FORMAT, $entry['since'] ) ); ?></td>
					<td>
						<?php if ( $free ) : ?>
							<a href="<?php echo esc_url( TAAS_Loan_Checkout::page_url( $free, $entry['user_id'] ) ); ?>"><?php esc_html_e( 'Check out', 'sharing-club' ); ?></a> |
						<?php endif; ?>
						<a href="<?php echo esc_url( $remove ); ?>" aria-label="<?php /* translators: %s: member name. */ echo esc_attr( sprintf( __( 'Remove %s from the wait list', 'sharing-club' ), $member['name'] ) ); ?>"><?php esc_html_e( 'Remove', 'sharing-club' ); ?></a>
					</td>
				</tr>
					<?php
				endforeach;
			endforeach;
			?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Remove link on the Package Status page.
	 */
	public static function handle_remove() {
		if ( ! current_user_can( TAAS_Loan_Access::CAP ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'sharing-club' ) );
		}
		$entry_id = isset( $_GET['entry'] ) ? absint( $_GET['entry'] ) : 0;
		check_admin_referer( self::REMOVE_ACTION . $entry_id );
		$entry = get_comment( $entry_id );
		self::delete( $entry_id );
		if ( $entry ) {
			self::notify_next( (int) $entry->comment_post_ID );
		}
		wp_safe_redirect( TAAS_Loan_Notify::portal_url() . '#taas-wait-lists' );
		exit;
	}
}

TAAS_Loan_Waitlist::init();
