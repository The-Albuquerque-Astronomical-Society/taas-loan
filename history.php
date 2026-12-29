<?php
/**
 * Package history: who had each package, and when.
 *
 * Filled two ways: past loans come from the Package Loans tab of the Loan Program
 * Master spreadsheet, and every checkout and return on the website is added as it happens.
 *
 * Rows with a lending_id follow that loan on the Lendings page. Rows without one
 * belong to the spreadsheet, and importing it again updates them.
 *
 * Admin page: TAAS Loan Program > Package History
 * WP-CLI:     wp taas-loan import-history <file> [--dry-run] [--remove-missing]
 *
 * @package TAAS_Loan_Program
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores, imports and shows package history.
 */
class TAAS_Loan_History {

	/** Admin page slug. */
	const PAGE = 'taas-package-history';

	/** Form action and nonce names. */
	const UPLOAD = 'taas_history_upload';
	const IMPORT = 'taas_history_import';

	/** Option with the version of the table on this site. */
	const DB_OPTION  = 'taas_loan_history_db';
	const DB_VERSION = '1';

	/** Dates before this are typing mistakes: the loan program is newer. */
	const FIRST_DATE = '2000-01-01';

	/**
	 * Register hooks.
	 */
	public static function init() {
		// Runs after an update too, not only on activation.
		add_action( 'init', array( __CLASS__, 'create_table' ), 20 );
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ) );
		add_action( 'admin_post_' . self::UPLOAD, array( __CLASS__, 'handle_upload' ) );
		add_action( 'admin_post_' . self::IMPORT, array( __CLASS__, 'handle_import' ) );
		// WordPress deletes a package's loans this way when the package is deleted for good.
		add_action( 'delete_comment', array( __CLASS__, 'loan_deleted' ) );

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			WP_CLI::add_command( 'taas-loan import-history', array( __CLASS__, 'cli' ) );
		}
	}

	/* ------------------------------------------------------------------
	 * Database
	 * ------------------------------------------------------------------ */

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'taas_package_history';
	}

	/**
	 * Create the table if this site doesn't have it yet, and add the loans already on the website.
	 */
	public static function create_table() {
		if ( self::DB_VERSION === get_option( self::DB_OPTION ) ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table = self::table();
		dbDelta(
			"CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			package varchar(100) NOT NULL DEFAULT '',
			title varchar(255) NOT NULL DEFAULT '',
			from_date date DEFAULT NULL,
			to_date date DEFAULT NULL,
			name varchar(255) NOT NULL DEFAULT '',
			lending_id bigint(20) unsigned DEFAULT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY lending_id (lending_id),
			KEY package (package)
			) " . $wpdb->get_charset_collate() . ';'
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) !== $table ) {
			return;
		}
		update_option( self::DB_OPTION, self::DB_VERSION );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		foreach ( $wpdb->get_col( "SELECT comment_ID FROM {$wpdb->comments} WHERE comment_type = 'lending' ORDER BY comment_ID" ) as $id ) {
			self::sync( (int) $id );
		}
	}

	/**
	 * All history, in the order it was added.
	 *
	 * @return array<int,array> Row ID => row.
	 */
	public static function all() {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is built from $wpdb->prefix.
		$rows = (array) $wpdb->get_results( "SELECT * FROM `{$table}` ORDER BY id", ARRAY_A );
		return array_column( $rows, null, 'id' );
	}

	/**
	 * Delete all history. Used by "Delete all data".
	 *
	 * @return int Rows deleted.
	 */
	public static function delete_all() {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is built from $wpdb->prefix.
		return (int) $wpdb->query( "DELETE FROM `{$table}`" );
	}

	/* ------------------------------------------------------------------
	 * Following loans on the website
	 * ------------------------------------------------------------------ */

	/**
	 * Copy a loan into the history. Called whenever a loan's status is saved.
	 *
	 * @param int $lending_id Loan record.
	 */
	public static function sync( $lending_id ) {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$loan = $wpdb->get_row( $wpdb->prepare( "SELECT comment_post_ID AS post_id, user_id, comment_author AS author, comment_date AS lent, comment_date_gmt AS due FROM {$wpdb->comments} WHERE comment_ID = %d AND comment_type = 'lending'", $lending_id ) );
		if ( ! $loan ) {
			return;
		}
		$state = TAAS_Loan_Shortcodes::lending_state( $loan->lent, $loan->due, (string) get_comment_meta( $lending_id, TAAS_Loan_Shortcodes::STATE_META, true ) );
		if ( 'requested' === $state ) {
			return;
		}

		$user = get_userdata( (int) $loan->user_id );
		$from = substr( $loan->lent, 0, 10 );
		$due  = substr( $loan->due, 0, 10 );
		$row  = array(
			'package'    => trim( TAAS_Loan_Package::get( (int) $loan->post_id ) ),
			'title'      => (string) get_post_field( 'post_title', (int) $loan->post_id, 'raw' ),
			'from_date'  => $from,
			'to_date'    => null,
			'name'       => $user ? $user->display_name : $loan->author,
			'lending_id' => (int) $lending_id,
		);
		$old  = null;
		$open = null;
		foreach ( self::all() as $entry ) {
			if ( (int) $entry['lending_id'] === (int) $lending_id ) {
				$old = $entry;
			} elseif ( ! $entry['lending_id'] && ! $entry['to_date'] && '' !== $row['package'] && $entry['package'] === $row['package'] && self::same_name( $entry['name'], $row['name'] ) ) {
				// The spreadsheet already says this member has it.
				$open = $entry;
			}
		}

		if ( 'out' !== $state ) {
			$today = current_time( 'Y-m-d' );
			if ( $old ) {
				// Keep the day it came back when a returned loan is edited.
				$row['to_date'] = $old['to_date'] ? $old['to_date'] : $today;
			} elseif ( $from === $due ) {
				// Not a loan: marking a package damaged that was never lent makes one of these.
				return;
			} else {
				// First seen when already back. The day isn't recorded, so the due date is the best guess.
				$row['to_date'] = max( $from, min( $due, $today ) );
			}
		}

		$old = $old ? $old : $open;
		if ( $old ) {
			$row['name'] = '' !== $row['name'] ? $row['name'] : $old['name'];
			$wpdb->update( self::table(), $row, array( 'id' => (int) $old['id'] ) );
		} else {
			$wpdb->insert( self::table(), $row );
		}
		// phpcs:enable
	}

	/**
	 * A loan record was deleted. Finished loans stay in the history. One that was still
	 * out is taken as a mistake and removed.
	 *
	 * @param int $lending_id Loan record.
	 */
	public static function loan_deleted( $lending_id ) {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is built from $wpdb->prefix.
		$wpdb->query( $wpdb->prepare( "DELETE FROM `{$table}` WHERE lending_id = %d AND to_date IS NULL", $lending_id ) );
	}

	/**
	 * Whether two names are the same, apart from capitals, accents, spaces and punctuation.
	 *
	 * @param string $a Name.
	 * @param string $b Name.
	 * @return bool
	 */
	private static function same_name( $a, $b ) {
		return self::name_key( $a ) === self::name_key( $b );
	}

	/**
	 * A name with only its letters and digits.
	 *
	 * @param string $name Name.
	 * @return string
	 */
	private static function name_key( $name ) {
		return preg_replace( '/[\s\p{P}]+/u', '', strtolower( remove_accents( $name ) ) );
	}

	/* ------------------------------------------------------------------
	 * Reading the spreadsheet
	 * ------------------------------------------------------------------ */

	/**
	 * A date cell as YYYY-MM-DD.
	 *
	 * @param string $text Cell: a day number, or typed text like 7/16/2026.
	 * @return string|null Null if it isn't a usable date.
	 */
	private static function parse_date( $text ) {
		if ( is_numeric( $text ) ) {
			// Excel counts days from 1899-12-30.
			$date = $text > 0 && $text < 100000 ? new DateTimeImmutable( '1899-12-30 +' . (int) $text . ' days' ) : false;
		} else {
			$date = false;
			foreach ( array( '!n/j/Y', '!n/j/y', '!Y-m-d' ) as $format ) {
				$try = DateTimeImmutable::createFromFormat( $format, $text );
				if ( $try && $try->format( substr( $format, 1 ) ) === $text ) {
					$date = $try;
				}
			}
		}
		$date = $date ? $date->format( 'Y-m-d' ) : '';
		return $date >= self::FIRST_DATE ? $date : null;
	}

	/**
	 * Loans on the Package Loans tab.
	 *
	 * Each package starts with a "Package 1 - Name" line, then one line per loan:
	 * From, To (empty while it's out) and Name.
	 *
	 * @param string $path Path of the .xlsx file.
	 * @return array|WP_Error 'rows' and 'warnings'.
	 */
	public static function read( $path ) {
		$tabs = TAAS_Loan_Equipment::read_tabs( $path, array( 'loans' => 'Package Loans' ) );
		if ( is_wp_error( $tabs ) ) {
			return $tabs;
		}
		$out     = array(
			'rows'     => array(),
			'warnings' => array(),
		);
		$package = null;
		foreach ( $tabs['loans'] as $cells ) {
			$cells += array(
				'A' => '',
				'B' => '',
				'C' => '',
			);
			if ( preg_match( '/^Package\s+(\S+)\s*-\s*(.*)$/i', $cells['A'], $match ) ) {
				$package = array( $match[1], sanitize_text_field( $match[2] ) );
				continue;
			}
			$name = sanitize_text_field( $cells['C'] );
			if ( ! $package || '' === $cells['A'] . $cells['B'] . $name ) {
				continue;
			}
			/* translators: 1: package number, 2: borrower's name. */
			$label = sprintf( __( 'Package %1$s, %2$s', 'sharing-club' ), $package[0], '' !== $name ? $name : __( 'no name', 'sharing-club' ) );
			if ( '' === $name ) {
				/* translators: %s: package and borrower. */
				$out['warnings'][] = sprintf( __( '%s: left out, because there is no name.', 'sharing-club' ), $label );
				continue;
			}
			$from = self::parse_date( $cells['A'] );
			$to   = self::parse_date( $cells['B'] );
			if ( '' !== $cells['B'] && ! $to ) {
				// Without this it would look as if the package is still out.
				/* translators: %s: package and borrower. */
				$out['warnings'][] = sprintf( __( '%s: left out, because the To date is not a real date.', 'sharing-club' ), $label );
				continue;
			}
			if ( ! $from ) {
				/* translators: %s: package and borrower. */
				$out['warnings'][] = sprintf( __( '%s: the From date is missing or not a real date, so it is left empty.', 'sharing-club' ), $label );
			} elseif ( $to && $to < $from ) {
				/* translators: 1: package and borrower, 2: from date, 3: to date. */
				$out['warnings'][] = sprintf( __( '%1$s: the To date (%3$s) is before the From date (%2$s). Imported as it is.', 'sharing-club' ), $label, self::shown_date( $from ), self::shown_date( $to ) );
			}
			$out['rows'][] = array(
				'package'   => $package[0],
				'title'     => $package[1],
				'from_date' => $from,
				'to_date'   => $to,
				'name'      => $name,
			);
		}
		if ( ! $out['rows'] ) {
			return new WP_Error( 'taas_history_empty', __( 'No loans were found on the Package Loans tab.', 'sharing-club' ) );
		}
		return $out;
	}

	/* ------------------------------------------------------------------
	 * Importing
	 * ------------------------------------------------------------------ */

	/**
	 * Match spreadsheet lines to history rows.
	 *
	 * @param array $rows    Rows from read().
	 * @param array $current Rows from all().
	 * @return array<int,int> Spreadsheet line => history row ID.
	 */
	private static function match( array $rows, array $current ) {
		$rules = array(
			// The very same loan.
			static function ( $new, $old ) {
				return $new['from_date'] === $old['from_date'] && self::same_name( $new['name'], $old['name'] );
			},
			// Same start, but the name was corrected or the member's account spells it differently.
			static function ( $new, $old ) {
				return $new['from_date'] && $new['from_date'] === $old['from_date'];
			},
			// Still out to the same member, but the website has another start date.
			static function ( $new, $old ) {
				return ! $new['to_date'] && ! $old['to_date'] && self::same_name( $new['name'], $old['name'] );
			},
		);
		$found = array();
		foreach ( $rules as $rule ) {
			foreach ( $rows as $i => $new ) {
				if ( isset( $found[ $i ] ) ) {
					continue;
				}
				foreach ( $current as $id => $old ) {
					if ( $new['package'] === $old['package'] && $rule( $new, $old ) ) {
						$found[ $i ] = (int) $id;
						unset( $current[ $id ] );
						break;
					}
				}
			}
		}
		return $found;
	}

	/**
	 * Members by name. Names that more than one member has are left out.
	 *
	 * @return array<string,WP_User>
	 */
	private static function members() {
		$found = array();
		foreach ( get_users() as $user ) {
			$keys = array( self::name_key( $user->display_name ), self::name_key( $user->first_name . $user->last_name ) );
			foreach ( array_unique( array_filter( $keys ) ) as $key ) {
				$found[ $key ] = isset( $found[ $key ] ) ? false : $user;
			}
		}
		return array_filter( $found );
	}

	/**
	 * Add the spreadsheet's loans to the history, and check out the ones that are still out.
	 *
	 * Loans the website already follows are never changed. No emails are sent.
	 *
	 * @param array $rows           Rows from read().
	 * @param bool  $dry_run        Only report what would happen.
	 * @param bool  $remove_missing Delete spreadsheet history that is no longer in $rows.
	 * @return array<string,string[]> Report.
	 */
	public static function import( array $rows, $dry_run = false, $remove_missing = false ) {
		global $wpdb;
		$report  = array(
			'created'   => array(),
			'updated'   => array(),
			'unchanged' => array(),
			'out'       => array(),
			'notes'     => array(),
			'missing'   => array(),
			'removed'   => array(),
			'errors'    => array(),
		);
		$current = self::all();
		$found   = self::match( $rows, $current );
		$members = self::members();
		$loans   = TAAS_Loan_Shortcodes::loans();
		$units   = array();
		foreach ( TAAS_Loan_Waitlist::packages() as $package ) {
			$units[ trim( $package['number'] ) ] = $package['units'];
		}

		foreach ( $rows as $i => $row ) {
			/* translators: 1: package number, 2: borrower's name, 3: from date, 4: to date. */
			$line = sprintf( __( 'Package %1$s: %2$s, %3$s to %4$s', 'sharing-club' ), $row['package'], $row['name'], self::shown_date( $row['from_date'] ), $row['to_date'] ? self::shown_date( $row['to_date'] ) : __( 'now', 'sharing-club' ) );
			$old  = isset( $found[ $i ] ) ? $current[ $found[ $i ] ] : null;

			if ( $old && $old['lending_id'] ) {
				$report['unchanged'][] = $line;
				if ( $row['to_date'] && ! $old['to_date'] ) {
					/* translators: %s: the loan. */
					$report['notes'][] = sprintf( __( '%s: the website still has it as Checked Out. If it is back, mark it Returned on All packages.', 'sharing-club' ), $line );
				}
				continue;
			}

			// Still out: find a unit to check out.
			$unit = 0;
			if ( ! $row['to_date'] ) {
				$busy = '';
				foreach ( isset( $units[ $row['package'] ] ) ? $units[ $row['package'] ] : array() as $post_id ) {
					$busy = isset( $loans[ $post_id ] ) ? $loans[ $post_id ]['status'] : 'in';
					if ( 'in' === $busy ) {
						$unit = $post_id;
						break;
					}
				}
				if ( ! $unit && 'out' === $busy ) {
					/* translators: %s: the loan. */
					$report['notes'][] = sprintf( __( '%s: left out, because the website has this package checked out to someone else, or to the same member under another name.', 'sharing-club' ), $line );
					if ( $old ) {
						$report['unchanged'][] = $line;
					}
					continue;
				}
				if ( ! $unit && '' === $busy ) {
					/* translators: %s: the loan. */
					$report['notes'][] = sprintf( __( '%s: added to the history only, because no package on the website has this number.', 'sharing-club' ), $line );
				} elseif ( ! $unit ) {
					/* translators: 1: the loan, 2: status, e.g. Requested. */
					$report['notes'][] = sprintf( __( '%1$s: added to the history only, because the website shows this package as %2$s.', 'sharing-club' ), $line, TAAS_Loan_Shortcodes::status_label( $busy ) );
				} elseif ( ! $row['from_date'] ) {
					$unit = 0;
					/* translators: %s: the loan. */
					$report['notes'][] = sprintf( __( '%s: added to the history only, because it has no From date.', 'sharing-club' ), $line );
				}
			}

			// phpcs:disable WordPress.DB.DirectDatabaseQuery
			$id = $old ? (int) $old['id'] : 0;
			if ( ! $old ) {
				$ok = $dry_run || $wpdb->insert( self::table(), $row );
				$id = $dry_run ? 0 : (int) $wpdb->insert_id;

				$report[ $ok ? 'created' : 'errors' ][] = $line;
			} elseif ( array_intersect_key( $old, $row ) != $row ) { // phpcs:ignore Universal.Operators.StrictComparisons -- ignores the order of the columns.
				$ok = $dry_run || false !== $wpdb->update( self::table(), $row, array( 'id' => $id ) );

				$report[ $ok ? 'updated' : 'errors' ][] = $line;
			} else {
				$ok                    = true;
				$report['unchanged'][] = $line;
			}
			// phpcs:enable

			if ( $unit && $ok ) {
				$key  = self::name_key( $row['name'] );
				$user = isset( $members[ $key ] ) ? $members[ $key ] : null;
				if ( ! $dry_run && ! self::check_out( $unit, $row, $user, $id ) ) {
					$report['errors'][] = $line;
					continue;
				}
				$loans[ $unit ]  = array( 'status' => 'out' );
				$report['out'][] = $line . ' – ' . ( $user
					/* translators: %s: username. */
					? sprintf( __( 'member account "%s"', 'sharing-club' ), $user->user_login )
					: __( 'no member account with this name, so only the name is saved', 'sharing-club' ) );
			}
		}

		foreach ( array_diff_key( $current, array_flip( $found ) ) as $id => $row ) {
			if ( $row['lending_id'] ) {
				continue;
			}
			/* translators: 1: package number, 2: borrower's name, 3: from date. */
			$line = sprintf( __( 'Package %1$s: %2$s, from %3$s', 'sharing-club' ), $row['package'], $row['name'], self::shown_date( $row['from_date'] ) );
			if ( ! $remove_missing ) {
				$report['missing'][] = $line;
				continue;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$ok = $dry_run || $wpdb->delete( self::table(), array( 'id' => (int) $id ) );

			$report[ $ok ? 'removed' : 'errors' ][] = $line;
		}
		return $report;
	}

	/**
	 * Add a checked-out loan for a history row, without emails.
	 *
	 * @param int          $post_id Unit.
	 * @param array        $row     Spreadsheet row.
	 * @param WP_User|null $user    Member, if one has this name.
	 * @param int          $id      History row.
	 * @return bool
	 */
	private static function check_out( $post_id, array $row, $user, $id ) {
		global $wpdb;
		$due = new DateTimeImmutable( $row['from_date'] . ' +' . TAAS_Loan_Checkout::DEFAULT_DAYS . ' days' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$saved = $wpdb->insert(
			$wpdb->comments,
			array(
				'comment_post_ID'      => (int) $post_id,
				'user_id'              => $user ? $user->ID : 0,
				'comment_type'         => 'lending',
				'comment_author'       => $row['name'],
				'comment_author_email' => $user ? $user->user_email : '',
				'comment_content'      => '',
				'comment_date'         => $row['from_date'] . ' 00:00:00',
				'comment_date_gmt'     => $due->format( 'Y-m-d 23:59:59' ),
				'comment_agent'        => __( 'Imported from the spreadsheet', 'sharing-club' ),
			)
		);
		if ( ! $saved ) {
			return false;
		}
		$lending_id = (int) $wpdb->insert_id;
		$wpdb->update( self::table(), array( 'lending_id' => $lending_id ), array( 'id' => $id ) );
		// phpcs:enable
		TAAS_Loan_Shortcodes::set_state( $lending_id, 'out' );
		return true;
	}

	/* ------------------------------------------------------------------
	 * Admin page
	 * ------------------------------------------------------------------ */

	/**
	 * Add TAAS Loan Program > Package History.
	 */
	public static function add_menu() {
		add_submenu_page(
			'edit.php?post_type=shared_item',
			__( 'Package History', 'sharing-club' ),
			__( 'Package History', 'sharing-club' ),
			TAAS_Loan_Access::CAP,
			self::PAGE,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Address of the Package History page.
	 *
	 * @param array $args Extra query arguments.
	 * @return string
	 */
	public static function url( array $args = array() ) {
		return add_query_arg( array_map( 'rawurlencode', $args ), admin_url( 'edit.php?post_type=shared_item&page=' . self::PAGE ) );
	}

	/**
	 * A date the way this site shows dates.
	 *
	 * @param string|null $date YYYY-MM-DD.
	 * @return string
	 */
	private static function shown_date( $date ) {
		return $date ? mysql2date( get_option( 'date_format' ), $date ) : '—';
	}

	/**
	 * Where a user's preview or result is kept between pages.
	 *
	 * @param string $what 'preview' or 'result'.
	 * @return string
	 */
	private static function key( $what ) {
		return 'taas_history_' . $what . '_' . get_current_user_id();
	}

	/**
	 * Read an uploaded spreadsheet and show the preview. The file itself is not kept.
	 */
	public static function handle_upload() {
		TAAS_Loan_Equipment::check( self::UPLOAD );
		$path = TAAS_Loan_Equipment::uploaded_file();
		$data = is_wp_error( $path ) ? $path : self::read( $path );
		if ( is_wp_error( $data ) ) {
			$data = array( 'error' => $data->get_error_message() );
		}
		set_transient( self::key( 'preview' ), $data, HOUR_IN_SECONDS );
		wp_safe_redirect( self::url( array( 'view' => 'import' ) ) );
		exit;
	}

	/**
	 * Import what the preview showed.
	 */
	public static function handle_import() {
		TAAS_Loan_Equipment::check( self::IMPORT );
		$data = get_transient( self::key( 'preview' ) );
		if ( empty( $data['rows'] ) ) {
			$data = array( 'error' => __( 'This preview was already imported or is more than an hour old. Choose the spreadsheet again to import it.', 'sharing-club' ) );
			set_transient( self::key( 'preview' ), $data, HOUR_IN_SECONDS );
			wp_safe_redirect( self::url( array( 'view' => 'import' ) ) );
			exit;
		}
		// First, so a second click can't import it twice.
		delete_transient( self::key( 'preview' ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above.
		$report = self::import( $data['rows'], false, ! empty( $_POST['remove_missing'] ) );
		set_transient( self::key( 'result' ), $report, HOUR_IN_SECONDS );
		wp_safe_redirect( self::url() );
		exit;
	}

	/**
	 * Show the Package History page.
	 */
	public static function render_page() {
		if ( ! current_user_can( TAAS_Loan_Access::CAP ) ) {
			return;
		}
		echo '<div class="wrap">';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only chooses what to show.
		if ( isset( $_GET['view'] ) && 'import' === $_GET['view'] ) {
			self::render_import();
		} else {
			self::render_list();
		}
		echo '</div>';
	}

	/**
	 * Upload form and preview.
	 */
	private static function render_import() {
		echo '<h1>' . esc_html__( 'Import package history', 'sharing-club' ) . '</h1>';
		echo '<p><a href="' . esc_url( self::url() ) . '">&larr; ' . esc_html__( 'Back to Package History', 'sharing-club' ) . '</a></p>';

		$data = get_transient( self::key( 'preview' ) );
		if ( ! empty( $data['error'] ) ) {
			delete_transient( self::key( 'preview' ) );
			echo '<div class="notice notice-error"><p>' . esc_html( $data['error'] ) . '</p></div>';
		}

		echo '<p>' . esc_html__( 'Choose the Loan Program Master spreadsheet (.xlsx). Only the Package Loans tab is used, and the file is not kept on the website. A loan with an empty To date is checked out on the website too. No emails are sent. You see a preview before anything changes.', 'sharing-club' ) . '</p>';
		TAAS_Loan_Equipment::render_upload( self::UPLOAD );

		if ( empty( $data['rows'] ) ) {
			return;
		}

		$report = self::import( $data['rows'], true );
		echo '<h2>' . esc_html__( 'Preview', 'sharing-club' ) . '</h2>';
		TAAS_Loan_Equipment::render_lists(
			array( 'check' => array_merge( $data['warnings'], $report['notes'] ) ) + $report,
			array(
				'check'     => __( 'Please check', 'sharing-club' ),
				'out'       => __( 'Will be checked out on the website', 'sharing-club' ),
				'created'   => __( 'Will be added to the history', 'sharing-club' ),
				'updated'   => __( 'Will be updated', 'sharing-club' ),
				'missing'   => __( 'Imported before, but no longer in the spreadsheet', 'sharing-club' ),
				'unchanged' => __( 'Already up to date', 'sharing-club' ),
			)
		);

		if ( ! $report['created'] && ! $report['updated'] && ! $report['missing'] && ! $report['out'] ) {
			echo '<p><strong>' . esc_html__( 'Nothing to import: the history already has everything in the spreadsheet.', 'sharing-club' ) . '</strong></p>';
			return;
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::IMPORT ) . '">';
		wp_nonce_field( self::IMPORT );
		if ( $report['missing'] ) {
			echo '<p><label><input type="checkbox" name="remove_missing" value="1"> ';
			echo esc_html__( 'Also delete the history that is no longer in the spreadsheet', 'sharing-club' ) . '</label></p>';
		}
		submit_button( __( 'Import', 'sharing-club' ) );
		echo '</form>';
	}

	/**
	 * The history, grouped by package, newest loan first.
	 */
	private static function render_list() {
		echo '<h1 class="wp-heading-inline">' . esc_html__( 'Package History', 'sharing-club' ) . '</h1> ';
		echo '<a class="page-title-action" href="' . esc_url( self::url( array( 'view' => 'import' ) ) ) . '">' . esc_html__( 'Import spreadsheet', 'sharing-club' ) . '</a><hr class="wp-header-end">';

		$result = get_transient( self::key( 'result' ) );
		if ( $result ) {
			delete_transient( self::key( 'result' ) );
			/* translators: 1: number added, 2: number updated, 3: number deleted, 4: number checked out. */
			$message = sprintf( __( 'Import finished: %1$d added, %2$d updated, %3$d deleted, %4$d checked out.', 'sharing-club' ), count( $result['created'] ), count( $result['updated'] ), count( $result['removed'] ), count( $result['out'] ) );
			echo '<div class="notice notice-' . ( $result['errors'] ? 'error' : 'success' ) . '"><p>' . esc_html( $message ) . '</p>';
			TAAS_Loan_Equipment::render_lists( $result, array( 'errors' => __( 'Could not be saved', 'sharing-club' ) ) );
			echo '</div>';
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- only chooses what to show.
		$chosen = isset( $_GET['package'] ) ? sanitize_text_field( wp_unslash( $_GET['package'] ) ) : '';
		$search = isset( $_GET['borrower'] ) ? sanitize_text_field( wp_unslash( $_GET['borrower'] ) ) : '';
		// phpcs:enable

		// The website's name for each package wins over the one in the spreadsheet.
		$titles = array();
		$links  = array();
		foreach ( TAAS_Loan_Waitlist::packages() as $package ) {
			if ( '' !== $package['number'] ) {
				$titles[ $package['number'] ] = get_the_title( $package['units'][0] );
				$links[ $package['number'] ]  = (string) get_edit_post_link( $package['units'][0] );
			}
		}
		$groups = array();
		foreach ( self::all() as $row ) {
			$key = '' !== $row['package'] ? $row['package'] : $row['title'];
			if ( ! isset( $groups[ $key ] ) ) {
				$title          = isset( $titles[ $row['package'] ] ) ? $titles[ $row['package'] ] : $row['title'];
				$groups[ $key ] = array(
					'label' => '' !== $row['package'] ? $row['package'] . ' – ' . $title : $title,
					'link'  => isset( $links[ $row['package'] ] ) ? $links[ $row['package'] ] : '',
					'rows'  => array(),
				);
			}
			$groups[ $key ]['rows'][] = $row;
		}
		uksort( $groups, 'strnatcasecmp' );

		if ( ! $groups ) {
			echo '<p>' . esc_html__( 'Nothing here yet. Loans are added as packages are checked out. Click Import spreadsheet to add past ones.', 'sharing-club' ) . '</p>';
			return;
		}

		echo '<form method="get"><input type="hidden" name="post_type" value="shared_item"><input type="hidden" name="page" value="' . esc_attr( self::PAGE ) . '"><p>';
		echo '<select name="package" aria-label="' . esc_attr__( 'Package', 'sharing-club' ) . '"><option value="">' . esc_html__( 'All packages', 'sharing-club' ) . '</option>';
		foreach ( $groups as $key => $group ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( (string) $key, $chosen, false ) . '>' . esc_html( $group['label'] ) . '</option>';
		}
		echo '</select> <input type="search" name="borrower" value="' . esc_attr( $search ) . '" placeholder="' . esc_attr__( 'Borrower', 'sharing-club' ) . '" aria-label="' . esc_attr__( 'Borrower', 'sharing-club' ) . '"> ';
		submit_button( __( 'Show', 'sharing-club' ), 'secondary', '', false );
		echo '</p></form>';

		$shown = 0;
		foreach ( $groups as $key => $group ) {
			if ( '' !== $chosen && (string) $key !== $chosen ) {
				continue;
			}
			$rows = array_filter(
				$group['rows'],
				static function ( $row ) use ( $search ) {
					return '' === $search || false !== strpos( self::name_key( $row['name'] ), self::name_key( $search ) );
				}
			);
			if ( ! $rows ) {
				continue;
			}
			$shown += count( $rows );
			usort(
				$rows,
				static function ( $a, $b ) {
					// Still out first, then the latest.
					return array( ! $b['to_date'], (string) $b['from_date'], (int) $b['id'] ) <=> array( ! $a['to_date'], (string) $a['from_date'], (int) $a['id'] );
				}
			);
			echo '<h2>' . ( $group['link'] ? '<a href="' . esc_url( $group['link'] ) . '">' . esc_html( $group['label'] ) . '</a>' : esc_html( $group['label'] ) ) . '</h2>';
			echo '<table class="widefat striped" style="max-width:800px;table-layout:fixed"><thead><tr>';
			foreach ( array( __( 'Borrower', 'sharing-club' ), __( 'From', 'sharing-club' ), __( 'To', 'sharing-club' ), __( 'Days', 'sharing-club' ) ) as $label ) {
				echo '<th scope="col">' . esc_html( $label ) . '</th>';
			}
			echo '</tr></thead><tbody>';
			foreach ( $rows as $row ) {
				$days = '—';
				$end  = $row['to_date'] ? $row['to_date'] : current_time( 'Y-m-d' );
				if ( $row['from_date'] && $end >= $row['from_date'] ) {
					$days = number_format_i18n( ( new DateTimeImmutable( $row['from_date'] ) )->diff( new DateTimeImmutable( $end ) )->days );
				}
				echo '<tr><td>' . esc_html( '' !== $row['name'] ? $row['name'] : '—' ) . '</td><td>' . esc_html( self::shown_date( $row['from_date'] ) ) . '</td><td>';
				if ( $row['to_date'] ) {
					echo esc_html( self::shown_date( $row['to_date'] ) );
				} else {
					echo '<strong>' . esc_html__( 'Checked Out', 'sharing-club' ) . '</strong>';
				}
				echo '</td><td>' . esc_html( $days ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}
		if ( ! $shown ) {
			echo '<p>' . esc_html__( 'No loans match.', 'sharing-club' ) . '</p>';
		}
	}

	/* ------------------------------------------------------------------
	 * WP-CLI
	 * ------------------------------------------------------------------ */

	/**
	 * Import package history from the Loan Program Master spreadsheet.
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : Path of the .xlsx file.
	 *
	 * [--dry-run]
	 * : Show what would happen without changing anything.
	 *
	 * [--remove-missing]
	 * : Delete imported history that is no longer in the spreadsheet.
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public static function cli( $args, $assoc_args ) {
		$data = self::read( $args[0] );
		if ( is_wp_error( $data ) ) {
			WP_CLI::error( $data->get_error_message() );
		}
		$dry_run = ! empty( $assoc_args['dry-run'] );
		$report  = self::import( $data['rows'], $dry_run, ! empty( $assoc_args['remove-missing'] ) );
		foreach ( array( 'created', 'updated', 'out', 'missing', 'removed' ) as $key ) {
			foreach ( $report[ $key ] as $line ) {
				WP_CLI::log( sprintf( '[%s] %s', $key, $line ) );
			}
		}
		foreach ( array_merge( $data['warnings'], $report['notes'], $report['errors'] ) as $line ) {
			WP_CLI::warning( $line );
		}
		$summary = sprintf(
			'%d added, %d updated, %d unchanged, %d deleted, %d checked out.',
			count( $report['created'] ),
			count( $report['updated'] ),
			count( $report['unchanged'] ),
			count( $report['removed'] ),
			count( $report['out'] )
		);
		if ( $report['errors'] ) {
			WP_CLI::error( $summary );
		}
		WP_CLI::success( ( $dry_run ? 'Dry run: ' : '' ) . $summary );
	}
}

TAAS_Loan_History::init();
