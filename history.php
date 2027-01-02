<?php
/**
 * Package history: who had each package, and when.
 *
 * Every checkout and return on the website is added as it happens. Lines can be
 * edited and deleted, which doesn't change the loan itself.
 *
 * Rows with a lending_id follow that loan on the Package Status page. Rows without one are
 * older loans, from before the website kept track.
 *
 * Admin page: TAAS Loan Program > Package History
 *
 * @package TAAS_Loan_Program
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores, shows and edits package history.
 */
class TAAS_Loan_History {

	/** Admin page slug. */
	const PAGE = 'taas-package-history';

	/** Form actions and nonce names. */
	const SAVE   = 'taas_history_save';
	const DELETE = 'taas_history_delete';

	/**
	 * Comment meta on a loan whose line was changed by hand: 'edited' or 'deleted'.
	 * Without it, the next change to the loan would undo that.
	 */
	const CHANGED_META = 'taas_loan_history';

	/** Option with the version of the table on this site. */
	const DB_OPTION  = 'taas_loan_history_db';
	const DB_VERSION = '1';

	/**
	 * Register hooks.
	 */
	public static function init() {
		// Runs after an update too, not only on activation.
		add_action( 'init', array( __CLASS__, 'create_table' ), 20 );
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ) );
		add_action( 'admin_post_' . self::SAVE, array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_' . self::DELETE, array( __CLASS__, 'handle_delete' ) );
		// WordPress deletes a package's loans this way when the package is deleted for good.
		add_action( 'delete_comment', array( __CLASS__, 'loan_deleted' ) );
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
		$changed = (string) get_comment_meta( $lending_id, self::CHANGED_META, true );
		if ( 'deleted' === $changed ) {
			return;
		}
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
				// A line without a loan already says this member has it.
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

		if ( $old && 'edited' === $changed ) {
			// Keep what was typed. Only the return still comes from the loan.
			$row = array( 'to_date' => $row['to_date'] );
			$wpdb->update( self::table(), $row, array( 'id' => (int) $old['id'] ) );
			return;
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
	 * A date the way the loan program shows dates.
	 *
	 * @param string|null $date YYYY-MM-DD.
	 * @return string
	 */
	private static function shown_date( $date ) {
		return $date ? mysql2date( TAAS_Loan_Shortcodes::DATE_FORMAT, $date ) : '—';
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
		if ( isset( $_GET['view'] ) && 'edit' === $_GET['view'] ) {
			self::render_edit();
		} else {
			self::render_list();
		}
		echo '</div>';
	}

	/* ------------------------------------------------------------------
	 * Editing and deleting
	 * ------------------------------------------------------------------ */

	/**
	 * The package and borrower the list is narrowed down to, to go back to the same list.
	 *
	 * @return array<string,string> Without empty ones.
	 */
	private static function filters() {
		$out = array();
		foreach ( array( 'package', 'borrower' ) as $key ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only chooses what to show.
			$out[ $key ] = isset( $_REQUEST[ $key ] ) && is_string( $_REQUEST[ $key ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ $key ] ) ) : '';
		}
		return array_filter( $out, 'strlen' );
	}

	/**
	 * Hidden fields that carry the filters through a form.
	 */
	private static function filter_fields() {
		foreach ( self::filters() as $key => $value ) {
			echo '<input type="hidden" name="' . esc_attr( $key ) . '" value="' . esc_attr( $value ) . '">';
		}
	}

	/**
	 * Go to another view of this page.
	 *
	 * @param array $args Query arguments, besides the filters.
	 */
	private static function go( array $args ) {
		wp_safe_redirect( self::url( $args + self::filters() ) );
		exit;
	}

	/**
	 * Where a form that couldn't be saved is kept for this user.
	 *
	 * @return string
	 */
	private static function form_key() {
		return 'taas_history_form_' . get_current_user_id();
	}

	/**
	 * Packages on the website that have a number.
	 *
	 * @return array<string,string> Number => title.
	 */
	private static function package_titles() {
		$out = array();
		foreach ( TAAS_Loan_Waitlist::packages() as $package ) {
			if ( '' !== $package['number'] ) {
				$out[ $package['number'] ] = (string) get_post_field( 'post_title', $package['units'][0], 'raw' );
			}
		}
		uksort( $out, 'strnatcasecmp' );
		return $out;
	}

	/**
	 * Check a typed date.
	 *
	 * @param string $date Typed date.
	 * @return bool Whether it's a real YYYY-MM-DD date.
	 */
	private static function is_date( $date ) {
		return preg_match( '/^(\d{4})-(\d\d)-(\d\d)$/', $date, $m ) && (int) $m[1] >= 1900 && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
	}

	/**
	 * Remember on the loan that its line was changed by hand.
	 *
	 * @param array  $entry History line.
	 * @param string $what  'edited' or 'deleted'.
	 */
	private static function mark( array $entry, $what ) {
		if ( $entry['lending_id'] && get_comment( (int) $entry['lending_id'] ) ) {
			update_comment_meta( (int) $entry['lending_id'], self::CHANGED_META, $what );
		}
	}

	/**
	 * Save an edited line.
	 */
	public static function handle_save() {
		TAAS_Loan_Equipment::check( self::SAVE );
		global $wpdb;
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked above.
		$id    = isset( $_POST['entry'] ) ? absint( $_POST['entry'] ) : 0;
		$typed = isset( $_POST['history'] ) ? array_map( 'sanitize_text_field', wp_unslash( (array) $_POST['history'] ) ) : array();
		// phpcs:enable
		$typed += array(
			'package' => '',
			'name'    => '',
			'from'    => '',
		);
		$all    = self::all();
		if ( ! isset( $all[ $id ] ) ) {
			self::go( array( 'done' => 'gone' ) );
		}
		$old    = $all[ $id ];
		$errors = array();
		$row    = array(
			'package'   => $old['package'],
			'title'     => $old['title'],
			'from_date' => '' !== $typed['from'] ? $typed['from'] : null,
			'to_date'   => $old['to_date'],
			'name'      => $typed['name'],
		);
		// Empty means the package it already had.
		$titles = self::package_titles();
		if ( '' !== $typed['package'] && isset( $titles[ $typed['package'] ] ) ) {
			$row['package'] = $typed['package'];
			$row['title']   = $titles[ $typed['package'] ];
		} elseif ( '' !== $typed['package'] ) {
			$errors[] = __( 'That package is no longer on the website.', 'sharing-club' );
		}
		// While a loan is out, only the loan says when it comes back.
		if ( isset( $typed['to'] ) && ( $old['to_date'] || ! $old['lending_id'] ) ) {
			$row['to_date'] = '' !== $typed['to'] ? $typed['to'] : null;
		}

		if ( '' === $row['name'] ) {
			$errors[] = __( 'Type the borrower\'s name.', 'sharing-club' );
		} elseif ( mb_strlen( $row['name'] ) > 255 ) {
			$errors[] = __( 'The borrower\'s name is too long.', 'sharing-club' );
		}
		$dates = array(
			'from_date' => __( 'From', 'sharing-club' ),
			'to_date'   => __( 'To', 'sharing-club' ),
		);
		$valid = true;
		foreach ( $dates as $column => $label ) {
			if ( $row[ $column ] === $old[ $column ] ) {
				continue;
			}
			if ( null === $row[ $column ] ) {
				if ( $old['lending_id'] ) {
					/* translators: %s: From or To. */
					$errors[] = sprintf( __( '%s needs a date.', 'sharing-club' ), $label );
				}
			} elseif ( ! self::is_date( $row[ $column ] ) ) {
				$valid = false;
				/* translators: %s: From or To. */
				$errors[] = sprintf( __( '%s is not a date.', 'sharing-club' ), $label );
			} elseif ( $row[ $column ] > current_time( 'Y-m-d' ) ) {
				/* translators: %s: From or To. */
				$errors[] = sprintf( __( '%s can\'t be in the future.', 'sharing-club' ), $label );
			}
		}
		if ( $valid && $row['from_date'] && $row['to_date'] && $row['to_date'] < $row['from_date'] ) {
			$errors[] = __( 'To can\'t be before From.', 'sharing-club' );
		}

		if ( ! $errors && array_intersect_key( $old, $row ) != $row ) { // phpcs:ignore Universal.Operators.StrictComparisons -- the order of the columns doesn't matter.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			if ( false === $wpdb->update( self::table(), $row, array( 'id' => $id ) ) ) {
				$errors[] = __( 'Could not save. Please try again.', 'sharing-club' );
			} else {
				self::mark( $old, 'edited' );
			}
		}
		if ( $errors ) {
			// Show the form again with what was typed.
			set_transient( self::form_key(), compact( 'id', 'typed', 'errors' ), 5 * MINUTE_IN_SECONDS );
			self::go(
				array(
					'view'  => 'edit',
					'entry' => (string) $id,
				)
			);
		}
		self::go( array( 'done' => 'saved' ) );
	}

	/**
	 * Delete a line.
	 */
	public static function handle_delete() {
		TAAS_Loan_Equipment::check( self::DELETE );
		global $wpdb;
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above.
		$id  = isset( $_POST['entry'] ) ? absint( $_POST['entry'] ) : 0;
		$all = self::all();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( ! isset( $all[ $id ] ) || ! $wpdb->delete( self::table(), array( 'id' => $id ) ) ) {
			self::go( array( 'done' => 'gone' ) );
		}
		self::mark( $all[ $id ], 'deleted' );
		self::go( array( 'done' => 'deleted' ) );
	}

	/**
	 * Print a Delete button. It belongs to the form from render_delete_form().
	 *
	 * @param array  $row   History line.
	 * @param string $css   Button classes.
	 */
	private static function delete_button( array $row, $css ) {
		$name = '' !== $row['name'] ? $row['name'] : '—';
		/* translators: 1: borrower, 2: package name. */
		$confirm = sprintf( __( 'Delete this line (%1$s, %2$s) from the history? This can\'t be undone.', 'sharing-club' ), $name, $row['title'] );
		if ( $row['lending_id'] ) {
			$confirm .= ' ' . __( 'The loan on the Package Status page is not changed.', 'sharing-club' );
		}
		echo '<button type="submit" form="taas-history-delete" name="entry" value="' . (int) $row['id'] . '" class="' . esc_attr( $css ) . '" onclick="return confirm(' . esc_attr( wp_json_encode( $confirm ) ) . ')">' . esc_html__( 'Delete', 'sharing-club' );
		/* translators: %s: borrower. Read out by screen readers after "Delete" or "Edit". */
		echo '<span class="screen-reader-text"> ' . esc_html( sprintf( __( 'line for %s', 'sharing-club' ), $name ) ) . '</span></button>';
	}

	/**
	 * Print the form the Delete buttons belong to.
	 */
	private static function render_delete_form() {
		echo '<form method="post" id="taas-history-delete" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( self::DELETE ) . '">';
		wp_nonce_field( self::DELETE );
		self::filter_fields();
		echo '</form>';
	}

	/**
	 * Form to edit a line.
	 */
	private static function render_edit() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only chooses what to show.
		$id   = isset( $_GET['entry'] ) ? absint( $_GET['entry'] ) : 0;
		$all  = self::all();
		$back = '<p><a href="' . esc_url( self::url( self::filters() ) ) . '">&larr; ' . esc_html__( 'Back to Package History', 'sharing-club' ) . '</a></p>';
		echo '<h1>' . esc_html__( 'Edit package history', 'sharing-club' ) . '</h1>';
		if ( ! isset( $all[ $id ] ) ) {
			echo '<p>' . esc_html__( 'This line is no longer in the history.', 'sharing-club' ) . '</p>' . $back; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
			return;
		}
		$row    = $all[ $id ];
		$values = array(
			'package' => '',
			'name'    => $row['name'],
			'from'    => (string) $row['from_date'],
			'to'      => (string) $row['to_date'],
		);
		$form   = get_transient( self::form_key() );
		if ( $form ) {
			delete_transient( self::form_key() );
			if ( $form['id'] === $id ) {
				$values = $form['typed'] + $values;
				echo '<div class="notice notice-error"><p>' . implode( '<br>', array_map( 'esc_html', $form['errors'] ) ) . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped with esc_html.
			}
		}
		echo $back; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
		if ( $row['lending_id'] ) {
			echo '<p>' . esc_html__( 'This only changes the history. The loan on the Package Status page stays as it is, and later changes to it no longer change this line, except for its return.', 'sharing-club' ) . '</p>';
		}

		$titles = self::package_titles();
		$same   = isset( $titles[ $row['package'] ] ) ? $titles[ $row['package'] ] : $row['title'];
		unset( $titles[ $row['package'] ] );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( self::SAVE ) . '"><input type="hidden" name="entry" value="' . (int) $id . '">';
		wp_nonce_field( self::SAVE );
		self::filter_fields();
		echo '<table class="form-table" role="presentation">';
		echo '<tr><th scope="row"><label for="taas-history-package">' . esc_html__( 'Package', 'sharing-club' ) . '</label></th><td><select id="taas-history-package" name="history[package]">';
		echo '<option value="">' . esc_html( '' !== $row['package'] ? $row['package'] . ' – ' . $same : $same ) . '</option>';
		foreach ( $titles as $number => $title ) {
			echo '<option value="' . esc_attr( $number ) . '"' . selected( (string) $number, $values['package'], false ) . '>' . esc_html( $number . ' – ' . $title ) . '</option>';
		}
		echo '</select></td></tr>';
		echo '<tr><th scope="row"><label for="taas-history-name">' . esc_html__( 'Borrower', 'sharing-club' ) . '</label></th><td><input type="text" id="taas-history-name" name="history[name]" value="' . esc_attr( $values['name'] ) . '" class="regular-text" maxlength="255" required></td></tr>';
		echo '<tr><th scope="row"><label for="taas-history-from">' . esc_html__( 'From', 'sharing-club' ) . '</label></th><td><input type="date" id="taas-history-from" name="history[from]" value="' . esc_attr( $values['from'] ) . '"' . ( $row['lending_id'] ? ' required' : '' ) . '></td></tr>';
		echo '<tr><th scope="row"><label for="taas-history-to">' . esc_html__( 'To', 'sharing-club' ) . '</label></th><td>';
		if ( $row['lending_id'] && ! $row['to_date'] ) {
			echo '<strong>' . esc_html__( 'Checked Out', 'sharing-club' ) . '</strong><p class="description">' . esc_html__( 'Filled in when the loan is marked returned on the Package Status page.', 'sharing-club' ) . '</p>';
		} else {
			echo '<input type="date" id="taas-history-to" name="history[to]" value="' . esc_attr( $values['to'] ) . '"' . ( $row['lending_id'] ? ' required' : ' aria-describedby="taas-history-to-note"' ) . '>';
			if ( ! $row['lending_id'] ) {
				echo '<p class="description" id="taas-history-to-note">' . esc_html__( 'Empty means it\'s still checked out.', 'sharing-club' ) . '</p>';
			}
		}
		echo '</td></tr></table><p class="submit">';
		submit_button( __( 'Save', 'sharing-club' ), 'primary', 'submit', false );
		echo ' ';
		self::delete_button( $row, 'button delete' );
		echo '</p></form>';
		self::render_delete_form();
	}

	/**
	 * Say what a form did.
	 */
	private static function render_done() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only shows a message.
		$done     = isset( $_GET['done'] ) ? sanitize_key( $_GET['done'] ) : '';
		$messages = array(
			'saved'   => __( 'History saved.', 'sharing-club' ),
			'deleted' => __( 'Line deleted from the history.', 'sharing-club' ),
			'gone'    => __( 'That line is no longer in the history, so nothing was changed.', 'sharing-club' ),
		);
		if ( isset( $messages[ $done ] ) ) {
			echo '<div class="notice notice-' . ( 'gone' === $done ? 'error' : 'success' ) . ' is-dismissible"><p>' . esc_html( $messages[ $done ] ) . '</p></div>';
		}
	}

	/**
	 * The history, grouped by package, newest loan first.
	 */
	private static function render_list() {
		echo '<h1>' . esc_html__( 'Package History', 'sharing-club' ) . '</h1>';
		self::render_done();

		$filters = self::filters();
		$chosen  = isset( $filters['package'] ) ? $filters['package'] : '';
		$search  = isset( $filters['borrower'] ) ? $filters['borrower'] : '';

		// The website's name for each package wins over the one saved with the loan.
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
			echo '<p>' . esc_html__( 'Nothing here yet. Loans are added as packages are checked out.', 'sharing-club' ) . '</p>';
			return;
		}
		if ( ! isset( $groups[ $chosen ] ) ) {
			// Its last line was just deleted or moved to another package.
			$chosen = '';
		}

		self::render_delete_form();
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
			foreach ( array( __( 'Borrower', 'sharing-club' ), __( 'From', 'sharing-club' ), __( 'To', 'sharing-club' ), __( 'Days', 'sharing-club' ), __( 'Actions', 'sharing-club' ) ) as $label ) {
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
				echo '</td><td>' . esc_html( $days ) . '</td><td>';
				$edit = array(
					'view'  => 'edit',
					'entry' => (string) $row['id'],
				);
				echo '<a href="' . esc_url( self::url( $edit + $filters ) ) . '">' . esc_html__( 'Edit', 'sharing-club' );
				/* translators: %s: borrower. Read out by screen readers after "Delete" or "Edit". */
				echo '<span class="screen-reader-text"> ' . esc_html( sprintf( __( 'line for %s', 'sharing-club' ), '' !== $row['name'] ? $row['name'] : '—' ) ) . '</span></a> | ';
				self::delete_button( $row, 'button-link button-link-delete' );
				echo '</td></tr>';
			}
			echo '</tbody></table>';
		}
		if ( ! $shown ) {
			echo '<p>' . esc_html__( 'No loans match.', 'sharing-club' ) . '</p>';
		}
	}
}

TAAS_Loan_History::init();
