<?php
/**
 * Who can do what, and a page for each group.
 *
 * [taas_loan_members]      Members: their own loans and requests, and the equipment. Needs a login.
 * [taas_loan_non_members]  Visitors: the equipment. They're asked to log in or join when they try to borrow.
 * [taas_loan_manager]      Telescope Loan Program Manager: links to every Loan Program screen and the settings.
 *
 * The first two also take the options of [taas_loan_items].
 *
 * Running the program needs the "manage_taas_loan" capability. Administrators
 * always have it; anyone else gets it from the Telescope Loan Program Manager role.
 *
 * @package TAAS_Loan_Program
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The manager role and the member, non-member and manager pages.
 */
class TAAS_Loan_Access {

	/** Capability needed to run the loan program. */
	const CAP = 'manage_taas_loan';

	/** Role for a manager who isn't a site administrator. */
	const ROLE = 'taas_loan_manager';

	/** Shortcodes. */
	const MEMBERS     = 'taas_loan_members';
	const NON_MEMBERS = 'taas_loan_non_members';
	const MANAGER     = 'taas_loan_manager';

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_filter( 'user_has_cap', array( __CLASS__, 'admin_caps' ) );
		add_filter( 'option_page_capability_scwp_options', array( __CLASS__, 'settings_cap' ) );
		add_action( 'init', array( __CLASS__, 'add_role' ) );
		add_shortcode( self::MEMBERS, array( __CLASS__, 'members' ) );
		add_shortcode( self::NON_MEMBERS, array( __CLASS__, 'non_members' ) );
		add_shortcode( self::MANAGER, array( __CLASS__, 'manager' ) );
	}

	/**
	 * Administrators can always run the loan program.
	 *
	 * @param array<string,bool> $caps What the user can do.
	 * @return array<string,bool>
	 */
	public static function admin_caps( $caps ) {
		if ( ! empty( $caps['manage_options'] ) ) {
			$caps[ self::CAP ] = true;
		}
		return $caps;
	}

	/**
	 * Capability needed to save the settings page.
	 *
	 * @return string
	 */
	public static function settings_cap() {
		return self::CAP;
	}

	/**
	 * Add the manager role if it isn't there. Nobody has it until an administrator gives it to them.
	 */
	public static function add_role() {
		if ( get_role( self::ROLE ) ) {
			return;
		}
		$caps = array(
			'read',
			'upload_files',
			self::CAP,
			// The package post type's own capabilities, see scwp_init().
			'publish_shared_item',
			'edit_shared_item',
			'edit_other_shared_item',
			'edit_others_shared_item',
			'delete_shared_item',
			'delete_others_shared_item',
			'read_private_shared_item',
		);
		add_role( self::ROLE, __( 'Telescope Loan Program Manager', 'sharing-club' ), array_fill_keys( $caps, true ) );
	}

	/**
	 * A box with Log in and Join TAAS buttons.
	 *
	 * @param string $text Message.
	 * @param bool   $join Whether to show the Join button.
	 * @return string HTML.
	 */
	private static function login_box( $text, $join = true ) {
		$html  = '<div class="taas-loan-callout"><p><strong>' . esc_html( $text ) . '</strong></p><p class="taas-loan-callout-actions">';
		$html .= '<a class="taas-loan-button" href="' . esc_url( TAAS_Loan_Shortcodes::login_url( (string) get_permalink() ) ) . '">' . esc_html__( 'Log in', 'sharing-club' ) . '</a>';
		if ( $join && TAAS_Loan_Shortcodes::join_url() ) {
			$html .= '<a class="taas-loan-button taas-loan-button-outline" href="' . esc_url( TAAS_Loan_Shortcodes::join_url() ) . '">' . esc_html__( 'Join TAAS', 'sharing-club' ) . '</a>';
		}
		return $html . '</p></div>';
	}

	/* ------------------------------------------------------------------
	 * [taas_loan_members]
	 * ------------------------------------------------------------------ */

	/**
	 * Member page.
	 *
	 * @param array|string $atts Same options as [taas_loan_items].
	 * @return string
	 */
	public static function members( $atts ) {
		TAAS_Loan_Shortcodes::enqueue_style();
		TAAS_Loan_Shortcodes::remember_page( self::MEMBERS );

		if ( ! is_user_logged_in() ) {
			return '<div class="taas-loan">' . self::login_box( __( 'This page is for TAAS members. Log in to see the equipment and request a loan.', 'sharing-club' ) ) . '</div>';
		}
		$html = self::my_loans( get_current_user_id() ) . TAAS_Loan_Shortcodes::listing( $atts, self::MEMBERS );
		// The question form goes under all the equipment, not under a single category.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation.
		return empty( $_GET[ TAAS_Loan_Shortcodes::CAT_PARAM ] ) ? $html . TAAS_Loan_Question::form() : $html;
	}

	/**
	 * What a member has, has requested, or is waiting for.
	 *
	 * @param int $user_id Member.
	 * @return string HTML, or '' if nothing.
	 */
	private static function my_loans( $user_id ) {
		$rows = array();
		foreach ( TAAS_Loan_Shortcodes::loans() as $post_id => $loan ) {
			if ( $loan['user_id'] === $user_id && in_array( $loan['status'], array( 'out', 'requested' ), true ) ) {
				$rows[ $post_id ] = 'out' === $loan['status'] ? __( 'You have this', 'sharing-club' ) : __( 'Requested', 'sharing-club' );
			}
		}
		foreach ( TAAS_Loan_Waitlist::packages() as $package ) {
			foreach ( $package['waiting'] as $i => $entry ) {
				if ( $entry['user_id'] === $user_id ) {
					/* translators: %d: place in line. */
					$rows[ $entry['post_id'] ] = sprintf( __( 'Wait list: number %d in line', 'sharing-club' ), $i + 1 );
				}
			}
		}

		$html = '';
		foreach ( $rows as $post_id => $text ) {
			if ( 'publish' === get_post_status( $post_id ) ) {
				$html .= '<li><a href="' . esc_url( get_permalink( $post_id ) ) . '">' . esc_html( get_the_title( $post_id ) ) . '</a> &ndash; ' . esc_html( $text ) . '</li>';
			}
		}
		return $html ? '<div class="taas-loan taas-loan-mine"><h2 class="taas-loan-heading">' . esc_html__( 'Your loans', 'sharing-club' ) . '</h2><ul>' . $html . '</ul></div>' : '';
	}

	/* ------------------------------------------------------------------
	 * [taas_loan_non_members]
	 * ------------------------------------------------------------------ */

	/**
	 * Visitor page. Anyone can see it, whatever the "Make TAAS Loan Program public"
	 * setting is: putting this on a page is what makes the equipment public. Item pages
	 * ask visitors to log in or join when they try to borrow something.
	 *
	 * @param array|string $atts Same options as [taas_loan_items].
	 * @return string
	 */
	public static function non_members( $atts ) {
		TAAS_Loan_Shortcodes::enqueue_style();
		TAAS_Loan_Shortcodes::remember_page( self::NON_MEMBERS );

		return TAAS_Loan_Shortcodes::listing( $atts, self::NON_MEMBERS );
	}

	/**
	 * Whether whoever is looking may see item pages: members always, and visitors if the
	 * loan program is public or there's a page with [taas_loan_non_members].
	 *
	 * @return bool
	 */
	public static function can_view_items() {
		return is_user_logged_in() || scwp_get_option( 'public' ) || TAAS_Loan_Shortcodes::page_with( self::NON_MEMBERS );
	}

	/**
	 * The button visitors see on an item page. It opens a message asking them to log in or join.
	 *
	 * @param string $label Button text.
	 */
	public static function render_visitor_button( $label ) {
		echo '<details class="taas-loan-ask"><summary class="taas-loan-button">' . esc_html( $label ) . '</summary>';
		echo self::login_box( __( 'To borrow equipment you need to be a TAAS member. Log in if you\'re a member, or join TAAS.', 'sharing-club' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
		echo '</details>';
	}

	/* ------------------------------------------------------------------
	 * [taas_loan_manager]
	 * ------------------------------------------------------------------ */

	/**
	 * Every Loan Program screen, grouped.
	 *
	 * @return array<string,array<int,array{0:string,1:string,2:string}>> Heading => address under wp-admin, name, description.
	 */
	private static function screens() {
		$menu = 'edit.php?post_type=shared_item';
		$page = $menu . '&page=';
		return array(
			__( 'Loans', 'sharing-club' )     => array(
				array( $page . 'display_lending_table', __( 'Package Status', 'sharing-club' ), __( 'Packages checked out, requested or damaged, and wait lists', 'sharing-club' ) ),
				array( $page . TAAS_Loan_Checkout::PAGE, __( 'Check out', 'sharing-club' ), __( 'Check a package out to a member', 'sharing-club' ) ),
				array( $page . TAAS_Loan_History::PAGE, __( 'Package History', 'sharing-club' ), __( 'Who had each package and when', 'sharing-club' ) ),
			),
			__( 'Packages', 'sharing-club' )  => array(
				array( $menu, __( 'All packages', 'sharing-club' ), __( 'Edit packages and mark them returned', 'sharing-club' ) ),
				array( 'post-new.php?post_type=shared_item', __( 'Add package', 'sharing-club' ), __( 'Add something new to lend', 'sharing-club' ) ),
				array( 'edit-tags.php?taxonomy=shared_item_category&post_type=shared_item', __( 'Categories', 'sharing-club' ), __( 'How packages are grouped on the website', 'sharing-club' ) ),
			),
			__( 'Equipment', 'sharing-club' ) => array(
				array( $page . TAAS_Loan_Equipment::PAGE, __( 'Equipment', 'sharing-club' ), __( 'Every telescope, eyepiece and accessory', 'sharing-club' ) ),
				array( $page . TAAS_Loan_Assets::PAGE, __( 'Asset Inventory', 'sharing-club' ), __( 'Total value of each category, to save as an Excel file', 'sharing-club' ) ),
				array( $page . TAAS_Loan_Inventory::PAGE, __( 'Inventory Sheets', 'sharing-club' ), __( 'What belongs in each package, to edit and print', 'sharing-club' ) ),
				array( $page . TAAS_Loan_Telescopes::PAGE, __( 'Telescope Numbers', 'sharing-club' ), __( 'Telescopes by type, aperture and tracking', 'sharing-club' ) ),
			),
			__( 'Setup', 'sharing-club' )     => array(
				array( 'options-general.php?page=theme-settings', __( 'Settings', 'sharing-club' ), __( 'Emails, links and shortcodes', 'sharing-club' ) ),
				array( $page . TAAS_Loan_Archive::PAGE, __( 'Archive', 'sharing-club' ), __( 'Export all the data to a file', 'sharing-club' ) ),
				array( $page . TAAS_Loan_Manual::PAGE, __( 'Manual', 'sharing-club' ), __( 'How to run the loan program', 'sharing-club' ) ),
			),
		);
	}

	/**
	 * How many published packages of each category are available, requested, on loan and
	 * being repaired. Each unit counts, and one in two categories counts in both.
	 *
	 * @return array<string,array<string,int>> Category name => status => number. 'held' is on hold for the wait list.
	 */
	private static function counts() {
		$none  = array_fill_keys( array( 'in', 'requested', 'out', 'repair', 'held' ), 0 );
		$names = get_terms(
			array(
				'taxonomy'   => TAAS_Loan_Shortcodes::TAXONOMY,
				'hide_empty' => false,
				'parent'     => 0,
				'orderby'    => 'term_id',
				'fields'     => 'id=>name',
			)
		);
		$names = is_wp_error( $names ) ? array() : $names;
		$out   = array_fill_keys( array_keys( $names ), $none );
		$other = $none;

		$statuses = TAAS_Loan_Shortcodes::statuses();
		$packages = get_posts(
			array(
				'post_type'      => TAAS_Loan_Shortcodes::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
			)
		);
		foreach ( $packages as $package ) {
			$status = isset( $statuses[ $package->ID ] ) ? $statuses[ $package->ID ] : 'in';
			$terms  = get_the_terms( $package, TAAS_Loan_Shortcodes::TAXONOMY );
			$tops   = array();
			foreach ( is_array( $terms ) ? $terms : array() as $term ) {
				// A subcategory counts as the category it's in.
				$above  = get_ancestors( $term->term_id, $term->taxonomy, 'taxonomy' );
				$tops[] = $above ? end( $above ) : $term->term_id;
			}
			$tops = array_intersect( array_unique( $tops ), array_keys( $out ) );
			foreach ( $tops as $top ) {
				++$out[ $top ][ $status ];
			}
			if ( ! $tops ) {
				++$other[ $status ];
			}
		}

		$named = array();
		foreach ( $out as $id => $count ) {
			$named[ wp_specialchars_decode( $names[ $id ], ENT_QUOTES ) ] = $count;
		}
		if ( array_sum( $other ) ) {
			$named[ __( 'No category', 'sharing-club' ) ] = $other;
		}
		return $named;
	}

	/**
	 * Program Statistics on the manager page: a column for each category.
	 *
	 * @return string HTML.
	 */
	private static function statistics() {
		$counts = self::counts();
		if ( ! $counts ) {
			return '';
		}
		$rows = array(
			'all'       => __( 'Packages', 'sharing-club' ),
			'in'        => __( 'Available for loan', 'sharing-club' ),
			'requested' => __( 'Requested', 'sharing-club' ),
			'out'       => __( 'On loan', 'sharing-club' ),
			'repair'    => __( 'Being repaired', 'sharing-club' ),
		);
		$html = '<div class="taas-loan-stats"><h2 class="taas-loan-heading">' . esc_html__( 'Program Statistics', 'sharing-club' ) . '</h2><table><thead><tr><td></td>';
		foreach ( array_keys( $counts ) as $name ) {
			$html .= '<th scope="col">' . esc_html( $name ) . '</th>';
		}
		$html .= '</tr></thead><tbody>';
		foreach ( $rows as $status => $label ) {
			$html .= '<tr><th scope="row">' . esc_html( $label ) . '</th>';
			foreach ( $counts as $count ) {
				$html .= '<td>' . ( 'all' === $status ? array_sum( $count ) : (int) $count[ $status ] ) . '</td>';
			}
			$html .= '</tr>';
		}
		$html .= '<tr><th scope="row">' . esc_html__( 'Percentage on loan', 'sharing-club' ) . '</th>';
		foreach ( $counts as $count ) {
			// Packages being repaired can't be lent, so they don't count.
			$usable = array_sum( $count ) - $count['repair'];
			$html  .= '<td>' . ( $usable ? round( 100 * $count['out'] / $usable ) . '%' : '&mdash;' ) . '</td>';
		}
		return $html . '</tr></tbody></table></div>';
	}

	/**
	 * Manager page.
	 *
	 * @return string
	 */
	public static function manager() {
		TAAS_Loan_Shortcodes::enqueue_style();
		TAAS_Loan_Shortcodes::remember_page( self::MANAGER );

		if ( ! is_user_logged_in() ) {
			return '<div class="taas-loan">' . self::login_box( __( 'This page is for the Telescope Loan Program Manager.', 'sharing-club' ), false ) . '</div>';
		}
		if ( ! current_user_can( self::CAP ) ) {
			return '<div class="taas-loan"><p class="taas-loan-note">' . esc_html__( 'This page is for the Telescope Loan Program Manager. Your account doesn\'t have access to it.', 'sharing-club' ) . '</p></div>';
		}

		$html = '<div class="taas-loan">' . self::statistics();
		foreach ( self::screens() as $heading => $links ) {
			$html .= '<h2 class="taas-loan-heading">' . esc_html( $heading ) . '</h2><ul class="taas-loan-screens">';
			foreach ( $links as $link ) {
				$html .= '<li><a href="' . esc_url( admin_url( $link[0] ) ) . '"><strong>' . esc_html( $link[1] ) . '</strong><span>' . esc_html( $link[2] ) . '</span></a></li>';
			}
			$html .= '</ul>';
		}
		return $html . '</div>';
	}

	/* ------------------------------------------------------------------
	 * Settings page
	 * ------------------------------------------------------------------ */

	/**
	 * List of shortcodes on the settings page.
	 */
	public static function render_settings() {
		$list = array(
			self::MEMBERS     => array( __( 'Member access', 'sharing-club' ), __( 'The member\'s own loans and requests, the equipment to request, and a form to ask the manager a question. Asks visitors to log in or join.', 'sharing-club' ) ),
			self::NON_MEMBERS => array( __( 'Non-member access', 'sharing-club' ), __( 'The equipment, for anyone to browse without logging in. Visitors who try to borrow something are asked to log in or join TAAS.', 'sharing-club' ) ),
			self::MANAGER     => array( __( 'Loan Program Manager', 'sharing-club' ), __( 'Links to every Loan Program menu item and these settings. Only works for administrators and the Telescope Loan Program Manager role.', 'sharing-club' ) ),
			'taas_loan_items' => array( __( 'Equipment only', 'sharing-club' ), __( 'One page for everyone: the equipment, without the parts above.', 'sharing-club' ) ),
		);
		?>
		<h2><?php esc_html_e( 'Shortcodes', 'sharing-club' ); ?></h2>
		<p><?php esc_html_e( 'Paste one into a Shortcode block on any page.', 'sharing-club' ); ?></p>
		<table class="widefat striped" style="max-width:1000px">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'For', 'sharing-club' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Shortcode', 'sharing-club' ); ?></th>
					<th scope="col"><?php esc_html_e( 'What it shows', 'sharing-club' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Used on', 'sharing-club' ); ?></th>
				</tr>
			</thead>
			<tbody>
			<?php foreach ( $list as $tag => $row ) : ?>
				<?php $page_id = TAAS_Loan_Shortcodes::page_with( $tag ); ?>
				<tr>
					<th scope="row"><?php echo esc_html( $row[0] ); ?></th>
					<td><code>[<?php echo esc_html( $tag ); ?>]</code></td>
					<td><?php echo esc_html( $row[1] ); ?></td>
					<td>
						<?php if ( $page_id ) : ?>
							<a href="<?php echo esc_url( get_permalink( $page_id ) ); ?>"><?php echo esc_html( get_the_title( $page_id ) ); ?></a>
						<?php else : ?>
							&mdash;
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<p>
			<?php
			printf(
				/* translators: 1-4: shortcode options. */
				esc_html__( 'Options for all except the manager page: %1$s or %2$s instead of category cards, %3$s for only those categories, %4$s to hide the In / Out labels.', 'sharing-club' ),
				'<code>view="list"</code>',
				'<code>view="grid"</code>',
				'<code>category="telescopes,accessories"</code>',
				'<code>status="no"</code>'
			);
			?>
		</p>
		<p><?php esc_html_e( 'To give someone manager access without making them a site administrator, an administrator can edit them under Users and set their Role to Telescope Loan Program Manager.', 'sharing-club' ); ?></p>
		<?php
	}
}

TAAS_Loan_Access::init();
