<?php
/**
 * Borrowers' TAAS memberships: expiration dates and contact information on the
 * Package Status page, and a daily check that emails the Telescope Loan Program Manager
 * once when someone who has a package is no longer a member.
 *
 * Expiration dates come from Participants Database or Restrict Content Pro. They're
 * looked up when they're needed and never copied, so a renewal shows right away.
 *
 * @package TAAS_Loan_Program
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Looks up, shows and checks memberships.
 */
class TAAS_Loan_Membership {

	/** Daily event. */
	const EVENT = 'taas_loan_check_memberships';

	/** Option with the time and result of the last daily check. */
	const LAST_OPTION = 'taas_loan_membership_check';

	/** User meta with the expiration date the manager was last emailed about. */
	const ALERTED_META = 'taas_loan_expiry_alerted';

	/** Setting with where expiration dates come from: 'rcp', 'pdb:<field>', or empty for automatic. */
	const SETTING = 'expiry_source';

	/** Expiration of a membership that doesn't end. Sorts after every date. */
	const NEVER = 'never';

	/**
	 * Expiration dates already looked up.
	 *
	 * @var array<int,string>
	 */
	private static $found = array();

	/**
	 * Register hooks.
	 */
	public static function init() {
		// Runs after an update too, not only on activation.
		add_action( 'init', array( __CLASS__, 'schedule' ) );
		add_action( self::EVENT, array( __CLASS__, 'check' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	/* ------------------------------------------------------------------
	 * Expiration dates
	 * ------------------------------------------------------------------ */

	/**
	 * Where expiration dates come from.
	 *
	 * @param bool $automatic Ignore the setting.
	 * @return string 'rcp', 'pdb:<field>', or '' if there's nowhere to look.
	 */
	public static function source( $automatic = false ) {
		$fields = TAAS_Loan_Notify::pdb_fields();
		$rcp    = function_exists( 'rcp_get_customer_by_user_id' ) && function_exists( 'rcp_get_customer_memberships' );
		$chosen = $automatic ? '' : (string) scwp_get_option( self::SETTING );
		if ( 'rcp' === $chosen ) {
			return $rcp ? $chosen : '';
		}
		if ( '' !== $chosen ) {
			return isset( $fields[ substr( $chosen, 4 ) ] ) ? $chosen : '';
		}
		foreach ( $fields as $name => $title ) {
			if ( preg_match( '/expir|(paid|valid|member)\w*[ _-]?(thru|through|until)/i', $name . ' ' . $title ) ) {
				return 'pdb:' . $name;
			}
		}
		return $rcp ? 'rcp' : '';
	}

	/**
	 * Name of a source.
	 *
	 * @param string $source From source().
	 * @return string
	 */
	private static function source_label( $source ) {
		if ( 'rcp' === $source ) {
			return 'Restrict Content Pro';
		}
		$fields = TAAS_Loan_Notify::pdb_fields();
		$name   = substr( $source, 4 );
		return 'Participants Database: ' . ( isset( $fields[ $name ] ) ? $fields[ $name ] : $name );
	}

	/**
	 * When a member's TAAS membership expires. They're a member through that day.
	 *
	 * @param int $user_id Member.
	 * @return string YYYY-MM-DD, NEVER, or '' if it isn't on file.
	 */
	public static function expires( $user_id ) {
		$user_id = (int) $user_id;
		if ( ! isset( self::$found[ $user_id ] ) ) {
			$user   = $user_id ? get_userdata( $user_id ) : false;
			$source = $user ? self::source() : '';
			$date   = '';
			if ( 'rcp' === $source ) {
				$date = self::rcp_expires( $user_id );
			} elseif ( '' !== $source ) {
				$record = TAAS_Loan_Notify::pdb_record( $user->user_email );
				$date   = $record ? self::parse( (string) ( $record[ substr( $source, 4 ) ] ?? '' ) ) : '';
			}
			self::$found[ $user_id ] = $date;
		}
		return self::$found[ $user_id ];
	}

	/**
	 * Read a date from Participants Database. Date fields hold a timestamp, but the
	 * field may also be plain text.
	 *
	 * @param string $value Saved value.
	 * @return string YYYY-MM-DD, NEVER or ''.
	 */
	private static function parse( $value ) {
		$value = trim( $value );
		if ( preg_match( '/^-?\d{6,}$/', $value ) ) {
			return (string) wp_date( 'Y-m-d', (int) $value );
		}
		if ( preg_match( '/\b(life|lifetime|never)\b/i', $value ) ) {
			return self::NEVER;
		}
		if ( 0 === strpos( $value, '0000' ) || ! preg_match( '/\d{4}/', $value ) || ! preg_match( '/^\w+\W+\w+\W+\w+/', $value ) ) {
			return '';
		}
		// The time zone doesn't matter: WordPress sets PHP to UTC, and only the day is kept.
		$time = strtotime( $value );
		return false === $time ? '' : gmdate( 'Y-m-d', $time );
	}

	/**
	 * The latest expiration of a member's Restrict Content Pro memberships.
	 *
	 * @param int $user_id Member.
	 * @return string YYYY-MM-DD, NEVER or ''.
	 */
	private static function rcp_expires( $user_id ) {
		$customer = rcp_get_customer_by_user_id( $user_id );
		$latest   = '';
		foreach ( $customer ? (array) rcp_get_customer_memberships( $customer->get_id() ) : array() as $membership ) {
			// Not paid yet, or replaced by another membership.
			if ( 'pending' === $membership->get_status() || $membership->is_disabled() ) {
				continue;
			}
			$date = (string) $membership->get_expiration_date( false );
			if ( 'none' === $date ) {
				if ( 'active' === $membership->get_status() ) {
					return self::NEVER;
				}
				continue;
			}
			$latest = max( $latest, self::parse( $date ) );
		}
		return $latest;
	}

	/**
	 * Whether a membership has expired.
	 *
	 * @param string $date From expires().
	 * @return bool
	 */
	public static function is_expired( $date ) {
		return '' !== $date && self::NEVER !== $date && $date < current_time( 'Y-m-d' );
	}

	/**
	 * An expiration date in words.
	 *
	 * @param string $date From expires().
	 * @return string Plain text.
	 */
	public static function shown( $date ) {
		if ( '' === $date ) {
			return __( 'Not on file', 'sharing-club' );
		}
		return self::NEVER === $date ? __( 'Never expires', 'sharing-club' ) : mysql2date( TAAS_Loan_Shortcodes::DATE_FORMAT, $date );
	}

	/**
	 * An expiration date for the screen: red if it has passed.
	 *
	 * @param string $date From expires().
	 * @return string HTML.
	 */
	public static function shown_html( $date ) {
		if ( ! self::is_expired( $date ) ) {
			return esc_html( self::shown( $date ) );
		}
		/* translators: %s: date. */
		return '<strong style="color:#b32d2e">' . esc_html( sprintf( __( '%s (expired)', 'sharing-club' ), self::shown( $date ) ) ) . '</strong>';
	}

	/* ------------------------------------------------------------------
	 * Daily check
	 * ------------------------------------------------------------------ */

	/**
	 * Schedule the daily check for 6 in the morning, if it isn't already.
	 */
	public static function schedule() {
		if ( ! wp_next_scheduled( self::EVENT ) ) {
			wp_schedule_event( ( new DateTimeImmutable( 'tomorrow 06:00', wp_timezone() ) )->getTimestamp(), 'daily', self::EVENT );
		}
	}

	/**
	 * Stop the daily check. Runs when the plugin is deactivated.
	 */
	public static function unschedule() {
		wp_clear_scheduled_hook( self::EVENT );
	}

	/**
	 * Members who have a package now, with what they have.
	 *
	 * @return array<string,array> Each with 'user' (WP_User or null), 'name', 'expires' and 'loans' (package title and return date).
	 */
	private static function borrowers() {
		global $wpdb;
		$out = array();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$loans = $wpdb->get_results( $wpdb->prepare( "SELECT l.comment_post_ID AS post_id, l.user_id, l.comment_author AS author, l.comment_date AS lent, l.comment_date_gmt AS due, m.meta_value AS state FROM {$wpdb->comments} l INNER JOIN {$wpdb->posts} p ON p.ID = l.comment_post_ID AND p.post_type = 'shared_item' LEFT JOIN {$wpdb->commentmeta} m ON m.comment_id = l.comment_ID AND m.meta_key = %s WHERE l.comment_type = 'lending' ORDER BY l.comment_date", TAAS_Loan_Shortcodes::STATE_META ) );
		foreach ( $loans as $loan ) {
			if ( 'out' !== TAAS_Loan_Shortcodes::lending_state( $loan->lent, $loan->due, (string) $loan->state ) ) {
				continue;
			}
			$user = get_userdata( (int) $loan->user_id );
			$key  = $user ? 'user ' . $user->ID : 'name ' . $loan->author;
			if ( ! isset( $out[ $key ] ) ) {
				$out[ $key ] = array(
					'user'    => $user ? $user : null,
					'name'    => $user ? $user->display_name : $loan->author,
					'expires' => $user ? self::expires( $user->ID ) : '',
					'loans'   => array(),
				);
			}
			$out[ $key ]['loans'][] = array(
				'title' => html_entity_decode( get_the_title( (int) $loan->post_id ), ENT_QUOTES, 'UTF-8' ),
				'due'   => mysql2date( TAAS_Loan_Shortcodes::DATE_FORMAT, $loan->due ),
			);
		}
		return $out;
	}

	/**
	 * Check the membership of everyone who has a package, and email the manager about those
	 * that have expired. Each expiration is emailed once; if they renew and expire again,
	 * that's a new one. An email that couldn't be sent is tried again the next day.
	 */
	public static function check() {
		self::$found = array();
		$expired     = array();
		$unknown     = array();
		$sent        = null;
		$ready       = '' !== self::source();
		if ( $ready ) {
			foreach ( self::borrowers() as $borrower ) {
				if ( self::is_expired( $borrower['expires'] ) ) {
					$expired[] = $borrower;
				} elseif ( '' === $borrower['expires'] ) {
					$unknown[] = $borrower;
				}
			}
			$new = array_filter(
				$expired,
				static function ( $borrower ) {
					return get_user_meta( $borrower['user']->ID, self::ALERTED_META, true ) !== $borrower['expires'];
				}
			);
			if ( $new ) {
				$sent = TAAS_Loan_Notify::send_expired( $new, $unknown );
			}
			foreach ( $sent ? $new : array() as $borrower ) {
				update_user_meta( $borrower['user']->ID, self::ALERTED_META, $borrower['expires'] );
			}
		}
		update_option(
			self::LAST_OPTION,
			array(
				'time'    => time(),
				'ready'   => $ready,
				'expired' => count( $expired ),
				'unknown' => count( $unknown ),
				'sent'    => $sent,
			),
			false
		);
	}

	/* ------------------------------------------------------------------
	 * Package Status page
	 * ------------------------------------------------------------------ */

	/**
	 * Load the script for the Contact buttons.
	 */
	public static function enqueue() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only chooses what to load.
		if ( isset( $_GET['page'] ) && 'display_lending_table' === $_GET['page'] ) {
			wp_enqueue_script( 'taas-contact', plugin_dir_url( __FILE__ ) . 'js/contact.js', array(), (string) filemtime( __DIR__ . '/js/contact.js' ), true );
		}
	}

	/**
	 * Say how the last daily check went.
	 */
	public static function render_status() {
		if ( '' === self::source() ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Membership expiration dates can\'t be shown or checked, because the plugin doesn\'t know where to find them.', 'sharing-club' ) . ' <a href="' . esc_url( admin_url( 'options-general.php?page=theme-settings#scwp-expiry-source' ) ) . '">' . esc_html__( 'Choose where in Settings', 'sharing-club' ) . '</a></p></div>';
			return;
		}
		$last = get_option( self::LAST_OPTION );
		if ( ! is_array( $last ) || empty( $last['ready'] ) ) {
			echo '<p>' . esc_html__( 'The memberships of members who have a package are checked every morning.', 'sharing-club' ) . '</p>';
			return;
		}
		/* translators: %s: date and time. */
		$text = sprintf( __( 'Memberships last checked: %s.', 'sharing-club' ), wp_date( TAAS_Loan_Shortcodes::DATE_FORMAT . ' ' . get_option( 'time_format' ), $last['time'] ) ) . ' ';
		/* translators: %d: number of members. */
		$text .= $last['expired'] ? sprintf( _n( '%d member with a package had expired.', '%d members with a package had expired.', $last['expired'], 'sharing-club' ), $last['expired'] ) : __( 'No member with a package had expired.', 'sharing-club' );
		if ( $last['unknown'] ) {
			/* translators: %d: number of members. */
			$text .= ' ' . sprintf( _n( '%d has no expiration date on file.', '%d have no expiration date on file.', $last['unknown'], 'sharing-club' ), $last['unknown'] );
		}
		echo '<p>' . esc_html( $text ) . '</p>';
		if ( false === $last['sent'] ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html__( 'The email about expired memberships could not be sent. It will be tried again tomorrow.', 'sharing-club' ) . '</p></div>';
		}
	}

	/**
	 * The Contact button of a loan.
	 *
	 * @param object $loan Row of the Package Status list.
	 * @return string HTML.
	 */
	public static function button( $loan ) {
		$user = get_userdata( (int) $loan->user_id );
		$name = $user ? $user->display_name : $loan->comment_author;
		/* translators: %s: borrower. Read out by screen readers after "Contact". */
		return '<button type="button" class="button" aria-haspopup="dialog" data-taas-contact="' . (int) $loan->ID . '">' . esc_html__( 'Contact', 'sharing-club' ) . '<span class="screen-reader-text"> ' . esc_html( sprintf( __( 'information for %s', 'sharing-club' ), $name ) ) . '</span></button>';
	}

	/**
	 * The contact information that the buttons open, one for each loan on the page.
	 *
	 * @param object[] $loans Rows of the Package Status list.
	 */
	public static function render_contacts( array $loans ) {
		?>
<style>
	.taas-contact { width: 480px; max-width: calc(100vw - 32px); box-sizing: border-box; padding: 20px 24px; border: 1px solid #c3c4c7; border-radius: 4px; }
	.taas-contact::backdrop { background: rgba(0, 0, 0, .5); }
	.taas-contact h2 { margin: 0 0 12px; }
	.taas-contact table { width: 100%; border-collapse: collapse; }
	.taas-contact th, .taas-contact td { padding: 6px 0; text-align: left; vertical-align: top; }
	.taas-contact th { width: 150px; font-weight: 600; }
	.taas-contact td { overflow-wrap: anywhere; }
	@media print {
		body.taas-contact-open { background: #fff; }
		body.taas-contact-open > *:not(.taas-contact[open]), .taas-contact .buttons { display: none !important; }
		.taas-contact { position: static; width: auto; max-width: none; max-height: none; margin: 0; padding: 0; border: 0; border-radius: 0; overflow: visible; }
		.taas-contact::backdrop { display: none; }
		.taas-contact a { color: inherit; text-decoration: none; outline: 0; box-shadow: none; }
	}
</style>
		<?php
		foreach ( $loans as $loan ) {
			$user = get_userdata( (int) $loan->user_id );
			if ( $user ) {
				$member = TAAS_Loan_Notify::member_contact( $user );
			} else {
				$member = array(
					'name'    => (string) $loan->comment_author,
					'email'   => (string) $loan->comment_author_email,
					'mobile'  => '',
					'home'    => '',
					'address' => array(),
				);
			}
			$none = '<em>' . esc_html__( 'Not on file', 'sharing-club' ) . '</em>';
			$rows = array(
				__( 'Email', 'sharing-club' )              => '' !== $member['email'] ? '<a href="' . esc_url( 'mailto:' . $member['email'] ) . '">' . esc_html( $member['email'] ) . '</a>' : $none,
				__( 'Mobile', 'sharing-club' )             => self::phone( $member['mobile'], $none ),
				__( 'Home', 'sharing-club' )               => self::phone( $member['home'], $none ),
				__( 'Address', 'sharing-club' )            => $member['address'] ? implode( '<br>', array_map( 'esc_html', $member['address'] ) ) : $none,
				__( 'Membership expires', 'sharing-club' ) => self::shown_html( $user ? self::expires( $user->ID ) : '' ),
				__( 'Package', 'sharing-club' )            => esc_html( $loan->name ),
			);
			if ( 'requested' !== $loan->availability ) {
				$rows[ __( 'Lending date', 'sharing-club' ) ] = esc_html( mysql2date( TAAS_Loan_Shortcodes::DATE_FORMAT, $loan->comment_date ) );
				$rows[ __( 'Return date', 'sharing-club' ) ]  = esc_html( mysql2date( TAAS_Loan_Shortcodes::DATE_FORMAT, $loan->comment_date_gmt ) );
			}
			$id = 'taas-contact-' . (int) $loan->ID;
			echo '<dialog class="taas-contact" id="' . esc_attr( $id ) . '" aria-labelledby="' . esc_attr( $id ) . '-name"><h2 id="' . esc_attr( $id ) . '-name">' . esc_html( '' !== $member['name'] ? $member['name'] : '—' ) . '</h2><table>';
			foreach ( $rows as $label => $value ) {
				echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . $value . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
			}
			echo '</table>';
			if ( ! $user ) {
				echo '<p>' . esc_html__( 'This borrower has no account on the website.', 'sharing-club' ) . '</p>';
			} elseif ( ! $member['found'] && TAAS_Loan_Notify::pdb_available() ) {
				echo '<p>' . esc_html__( 'No Participants Database record has this member\'s email address, so phone numbers and address are missing.', 'sharing-club' ) . '</p>';
			}
			echo '<p class="buttons"><button type="button" class="button button-primary" data-taas-print autofocus>' . esc_html__( 'Print', 'sharing-club' ) . '</button> <button type="button" class="button" data-taas-close>' . esc_html__( 'Close', 'sharing-club' ) . '</button></p></dialog>';
		}
	}

	/**
	 * A phone number as a link.
	 *
	 * @param string $number Number.
	 * @param string $none   HTML to use if there is none.
	 * @return string HTML.
	 */
	private static function phone( $number, $none ) {
		return '' !== $number ? '<a href="' . esc_url( 'tel:' . preg_replace( '/[^\d+]/', '', $number ), array( 'tel' ) ) . '">' . esc_html( $number ) . '</a>' : $none;
	}

	/* ------------------------------------------------------------------
	 * Settings
	 * ------------------------------------------------------------------ */

	/**
	 * Setting for where expiration dates come from.
	 */
	public static function render_settings_row() {
		$automatic = self::source( true );
		$choices   = array();
		foreach ( TAAS_Loan_Notify::pdb_fields() as $name => $title ) {
			$choices[ 'pdb:' . $name ] = self::source_label( 'pdb:' . $name ) . ' (' . $name . ')';
		}
		if ( function_exists( 'rcp_get_customer_by_user_id' ) ) {
			$choices = array( 'rcp' => self::source_label( 'rcp' ) ) + $choices;
		}
		echo '<tr><th scope="row"><label for="scwp-expiry-source">' . esc_html__( 'Membership expiration date', 'sharing-club' ) . '</label></th><td>';
		if ( $choices ) {
			echo '<select id="scwp-expiry-source" name="scwp_options[' . esc_attr( self::SETTING ) . ']"><option value="">';
			/* translators: %s: where the plugin found it. */
			echo esc_html( '' !== $automatic ? sprintf( __( 'Automatic (%s)', 'sharing-club' ), self::source_label( $automatic ) ) : __( 'None', 'sharing-club' ) ) . '</option>';
			foreach ( $choices as $value => $label ) {
				echo '<option value="' . esc_attr( $value ) . '"' . selected( (string) scwp_get_option( self::SETTING ), $value, false ) . '>' . esc_html( $label ) . '</option>';
			}
			echo '</select><p class="description">' . esc_html__( 'Where to find when a TAAS membership expires. It\'s shown on Package Status and checked every morning; the Telescope Loan Program Manager gets an email if someone who has a package has expired.', 'sharing-club' ) . '</p>';
		} else {
			echo '<p class="description" id="scwp-expiry-source">' . esc_html__( 'Neither Participants Database nor Restrict Content Pro is active, so memberships can\'t be checked.', 'sharing-club' ) . '</p>';
		}
		echo '</td></tr>';
	}

	/**
	 * Clean the setting.
	 *
	 * @param array $options Submitted settings.
	 * @return array
	 */
	public static function sanitize( array $options ) {
		$value  = isset( $options[ self::SETTING ] ) && is_string( $options[ self::SETTING ] ) ? $options[ self::SETTING ] : '';
		$fields = TAAS_Loan_Notify::pdb_fields();
		if ( 'rcp' !== $value && ( 0 !== strpos( $value, 'pdb:' ) || ! isset( $fields[ substr( $value, 4 ) ] ) ) ) {
			unset( $options[ self::SETTING ] );
		}
		return $options;
	}
}

TAAS_Loan_Membership::init();
