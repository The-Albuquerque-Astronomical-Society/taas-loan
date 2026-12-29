<?php
/**
 * Inventory sheets: everything that belongs in each telescope package.
 *
 * Filled from the P-1, P-2, ... tabs of the Loan Program Master spreadsheet, then
 * edited and printed here. An item is a piece of equipment with an ID, or any text.
 *
 * Admin page: TAAS Loan Program > Inventory Sheets
 * WP-CLI:     wp taas-loan import-inventory <file> [--dry-run] [--replace]
 *
 * @package TAAS_Loan_Program
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores, imports, edits and prints inventory sheets.
 */
class TAAS_Loan_Inventory {

	/** Admin page slug. */
	const PAGE = 'taas-inventory';

	/** Form action and nonce names. */
	const UPLOAD  = 'taas_inventory_upload';
	const IMPORT  = 'taas_inventory_import';
	const SAVE    = 'taas_inventory_save';
	const HEADING = 'taas_inventory_heading';
	const PRINT   = 'taas_inventory_print';

	/** Option with the version of the table on this site. */
	const DB_OPTION  = 'taas_loan_inventory_db';
	const DB_VERSION = '1';

	/** Option with the text at the top of every sheet. */
	const HEADING_OPTION = 'taas_loan_inventory_heading';

	/** Parts of an item. */
	const COLUMNS = array( 'id', 'description', 'detail' );

	/**
	 * Register hooks.
	 */
	public static function init() {
		// Runs after an update too, not only on activation.
		add_action( 'init', array( __CLASS__, 'create_table' ) );
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'add_meta_boxes_shared_item', array( __CLASS__, 'add_box' ) );
		add_action( 'admin_post_' . self::UPLOAD, array( __CLASS__, 'handle_upload' ) );
		add_action( 'admin_post_' . self::IMPORT, array( __CLASS__, 'handle_import' ) );
		add_action( 'admin_post_' . self::SAVE, array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_' . self::HEADING, array( __CLASS__, 'handle_heading' ) );
		add_action( 'admin_post_' . self::PRINT, array( __CLASS__, 'render_print' ) );

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			WP_CLI::add_command( 'taas-loan import-inventory', array( __CLASS__, 'cli' ) );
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
		return $wpdb->prefix . 'taas_inventory';
	}

	/**
	 * Create the table if this site doesn't have it yet.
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
			package varchar(100) NOT NULL,
			items longtext NOT NULL,
			PRIMARY KEY  (package)
			) " . $wpdb->get_charset_collate() . ';'
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) === $table ) {
			update_option( self::DB_OPTION, self::DB_VERSION );
		}
	}

	/**
	 * All sheets, in package order.
	 *
	 * @return array<string,array[]> Package Number => items, each with an 'id', 'description' and 'detail'.
	 */
	public static function all() {
		global $wpdb;
		$table = self::table();
		$out   = array();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is built from $wpdb->prefix.
		foreach ( (array) $wpdb->get_results( "SELECT package, items FROM `{$table}`" ) as $row ) {
			$out[ $row->package ] = (array) json_decode( $row->items, true );
		}
		uksort( $out, 'strnatcasecmp' );
		return $out;
	}

	/**
	 * One sheet.
	 *
	 * @param string $package Package Number.
	 * @return array[] Items.
	 */
	public static function get( $package ) {
		$all = self::all();
		return isset( $all[ $package ] ) ? $all[ $package ] : array();
	}

	/**
	 * Save a sheet. A sheet without items is deleted.
	 *
	 * @param string  $package Package Number.
	 * @param array[] $items   Items.
	 * @return bool
	 */
	private static function set( $package, array $items ) {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		if ( ! $items ) {
			return false !== $wpdb->delete( self::table(), array( 'package' => (string) $package ) );
		}
		return false !== $wpdb->replace(
			self::table(),
			array(
				'package' => (string) $package,
				'items'   => wp_json_encode( array_values( $items ) ),
			)
		);
		// phpcs:enable
	}

	/**
	 * Delete all sheets. Used by "Delete all data".
	 *
	 * @return int Sheets deleted.
	 */
	public static function delete_all() {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is built from $wpdb->prefix.
		return (int) $wpdb->query( "DELETE FROM `{$table}`" );
	}

	/**
	 * The text at the top of every sheet. The first line is printed bold.
	 *
	 * @return string
	 */
	private static function heading() {
		return (string) get_option( self::HEADING_OPTION, "Telescope Loan Program\nEmail: telescope_loans@taas.org" );
	}

	/**
	 * Names of the packages on the website.
	 *
	 * @return array<string,string> Package Number => title.
	 */
	private static function titles() {
		$out = array();
		foreach ( TAAS_Loan_Waitlist::packages() as $package ) {
			$number = trim( $package['number'] );
			if ( '' !== $number && ! isset( $out[ $number ] ) ) {
				$out[ $number ] = html_entity_decode( get_the_title( $package['units'][0] ), ENT_QUOTES, 'UTF-8' );
			}
		}
		return $out;
	}

	/**
	 * Where a sheet and the equipment list disagree.
	 *
	 * @param string  $package   Package Number.
	 * @param array[] $items     Items on the sheet.
	 * @param array   $equipment Equipment ID => row. Nothing is checked if empty.
	 * @return string[]
	 */
	private static function problems( $package, array $items, array $equipment ) {
		if ( ! $equipment ) {
			return array();
		}
		$out = array();
		foreach ( $items as $item ) {
			if ( '' === $item['id'] ) {
				continue;
			}
			if ( ! isset( $equipment[ $item['id'] ] ) ) {
				/* translators: 1: equipment ID, 2: description on the sheet. */
				$out[] = sprintf( __( '%1$s (%2$s) is not in the equipment list.', 'sharing-club' ), $item['id'], $item['description'] );
				continue;
			}
			$row = $equipment[ $item['id'] ];
			if ( trim( $row['package'] ) !== (string) $package ) {
				/* translators: 1: equipment ID, 2: description on the sheet, 3: description in the equipment list, 4: package or location in the equipment list. */
				$out[] = sprintf( __( '%1$s (%2$s) is "%3$s" in the equipment list, with package or location "%4$s".', 'sharing-club' ), $item['id'], $item['description'], $row['description'], '' !== $row['package'] ? $row['package'] : '—' );
			}
		}
		foreach ( array_diff_key( $equipment, array_flip( array_filter( array_column( $items, 'id' ) ) ) ) as $id => $row ) {
			if ( trim( $row['package'] ) === (string) $package ) {
				/* translators: 1: equipment ID, 2: description. */
				$out[] = sprintf( __( '%1$s (%2$s) is in this package in the equipment list, but not on this sheet.', 'sharing-club' ), $id, $row['description'] );
			}
		}
		return $out;
	}

	/* ------------------------------------------------------------------
	 * Importing
	 * ------------------------------------------------------------------ */

	/**
	 * Sheets on the P-1, P-2, ... tabs.
	 *
	 * Rows above the "Item" and "Description" headings are the logo and standard text.
	 *
	 * @param string $path Path of the .xlsx file.
	 * @return array|WP_Error 'sheets' (Package Number => items) and 'warnings'.
	 */
	public static function read( $path ) {
		$names = TAAS_Loan_Equipment::tab_names( $path );
		if ( is_wp_error( $names ) ) {
			return $names;
		}
		$tabs = array();
		foreach ( $names as $name ) {
			if ( preg_match( '/^P-(\d+)$/i', $name, $match ) ) {
				$tabs[ $match[1] ] = $name;
			}
		}
		if ( ! $tabs ) {
			return new WP_Error( 'taas_inventory_empty', __( 'The spreadsheet has no inventory tabs (P-1, P-2 and so on).', 'sharing-club' ) );
		}
		$data = TAAS_Loan_Equipment::read_tabs( $path, $tabs );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$lists     = TAAS_Loan_Equipment::read( $path );
		$equipment = is_wp_error( $lists ) ? array() : $lists['rows'];

		$out = array(
			'sheets'   => array(),
			'warnings' => array(),
		);
		foreach ( $data as $number => $rows ) {
			$items  = array();
			$titled = '';
			$start  = false;
			foreach ( $rows as $cells ) {
				$item = self::clean(
					array(
						'id'          => isset( $cells['A'] ) ? $cells['A'] : '',
						'description' => isset( $cells['B'] ) ? $cells['B'] : '',
						'detail'      => isset( $cells['C'] ) ? $cells['C'] : '',
					)
				);
				if ( $start ) {
					$items[] = $item;
				} elseif ( 'ITEM' === $item['id'] && 0 === strcasecmp( 'Description', $item['description'] ) ) {
					$start = true;
				} elseif ( preg_match( '/^PACKAGE\s+(\S+)$/', $item['id'], $match ) ) {
					$titled = $match[1];
				}
			}
			if ( ! $start ) {
				/* translators: %s: spreadsheet tab name. */
				$out['warnings'][] = sprintf( __( '%s: left out, because it has no line with the headings Item and Description.', 'sharing-club' ), $tabs[ $number ] );
				continue;
			}
			if ( '' !== $titled && (string) $number !== $titled ) {
				/* translators: 1: spreadsheet tab name, 2: package number typed on the tab. */
				$out['warnings'][] = sprintf( __( '%1$s: the tab says Package %2$s. The number of the tab is used.', 'sharing-club' ), $tabs[ $number ], $titled );
			}
			$items = array_values( array_filter( $items, array( __CLASS__, 'has_text' ) ) );
			if ( ! $items ) {
				/* translators: %s: spreadsheet tab name. */
				$out['warnings'][] = sprintf( __( '%s: left out, because it has no items.', 'sharing-club' ), $tabs[ $number ] );
				continue;
			}
			foreach ( self::problems( $number, $items, $equipment ) as $problem ) {
				$out['warnings'][] = $tabs[ $number ] . ': ' . $problem;
			}
			$out['sheets'][ $number ] = $items;
		}
		if ( ! $out['sheets'] ) {
			return new WP_Error( 'taas_inventory_empty', __( 'No items were found on the inventory tabs.', 'sharing-club' ) );
		}
		return $out;
	}

	/**
	 * An item with clean text and an upper-case ID.
	 *
	 * @param array $item Item.
	 * @return array{id:string,description:string,detail:string}
	 */
	private static function clean( array $item ) {
		$out = array();
		foreach ( self::COLUMNS as $column ) {
			$out[ $column ] = isset( $item[ $column ] ) && is_scalar( $item[ $column ] ) ? sanitize_text_field( (string) $item[ $column ] ) : '';
		}
		$out['id'] = strtoupper( $out['id'] );
		return $out;
	}

	/**
	 * Whether an item has anything in it.
	 *
	 * @param array $item Item.
	 * @return bool
	 */
	private static function has_text( array $item ) {
		return '' !== implode( '', $item );
	}

	/**
	 * Sort the spreadsheet's sheets by what importing them would do.
	 *
	 * @param array $sheets Sheets from read().
	 * @return array{created:array,changed:array,unchanged:array} Package Number => items.
	 */
	private static function compare( array $sheets ) {
		$out     = array(
			'created'   => array(),
			'changed'   => array(),
			'unchanged' => array(),
		);
		$current = self::all();
		foreach ( $sheets as $number => $items ) {
			if ( ! isset( $current[ $number ] ) ) {
				$out['created'][ $number ] = $items;
			} else {
				$out[ $current[ $number ] === $items ? 'unchanged' : 'changed' ][ $number ] = $items;
			}
		}
		return $out;
	}

	/**
	 * An item in one line.
	 *
	 * @param array $item Item.
	 * @return string
	 */
	private static function line( array $item ) {
		return implode( ' | ', array_filter( $item, 'strlen' ) );
	}

	/* ------------------------------------------------------------------
	 * Admin page
	 * ------------------------------------------------------------------ */

	/**
	 * Add TAAS Loan Program > Inventory Sheets.
	 */
	public static function add_menu() {
		add_submenu_page(
			'edit.php?post_type=shared_item',
			__( 'Inventory Sheets', 'sharing-club' ),
			__( 'Inventory Sheets', 'sharing-club' ),
			TAAS_Loan_Access::CAP,
			self::PAGE,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Load the script of the edit view.
	 *
	 * @param string $hook Admin page.
	 */
	public static function enqueue( $hook ) {
		if ( 'shared_item_page_' . self::PAGE === $hook ) {
			$file = plugin_dir_path( __FILE__ ) . 'js/inventory.js';
			wp_enqueue_script( 'taas-inventory', plugin_dir_url( __FILE__ ) . 'js/inventory.js', array(), (string) filemtime( $file ), true );
		}
	}

	/**
	 * Address of the Inventory Sheets page.
	 *
	 * @param array $args Extra query arguments.
	 * @return string
	 */
	private static function url( array $args = array() ) {
		return add_query_arg( array_map( 'rawurlencode', $args ), admin_url( 'edit.php?post_type=shared_item&page=' . self::PAGE ) );
	}

	/**
	 * Address of the edit view.
	 *
	 * @param string $package Package Number.
	 * @return string
	 */
	private static function edit_url( $package ) {
		return self::url( array( 'package' => (string) $package ) );
	}

	/**
	 * Address of the printable page.
	 *
	 * @param string $package Package Number, or '' for every sheet.
	 * @return string
	 */
	private static function print_url( $package = '' ) {
		return add_query_arg(
			array(
				'action'  => self::PRINT,
				'package' => rawurlencode( (string) $package ),
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * Where a user's preview is kept between pages.
	 *
	 * @return string
	 */
	private static function key() {
		return 'taas_inventory_preview_' . get_current_user_id();
	}

	/**
	 * Add the box to the package edit screen.
	 */
	public static function add_box() {
		if ( current_user_can( TAAS_Loan_Access::CAP ) ) {
			add_meta_box( 'taas-inventory', __( 'Inventory sheet', 'sharing-club' ), array( __CLASS__, 'render_box' ), 'shared_item', 'side' );
		}
	}

	/**
	 * Print the box.
	 *
	 * @param WP_Post $post Package.
	 */
	public static function render_box( $post ) {
		$number = trim( TAAS_Loan_Package::get( $post->ID ) );
		if ( '' === $number ) {
			echo '<p>' . esc_html__( 'Give this package a Package Number first.', 'sharing-club' ) . '</p>';
			return;
		}
		$items = self::get( $number );
		if ( ! $items ) {
			echo '<p><a href="' . esc_url( self::edit_url( $number ) ) . '">' . esc_html__( 'Create the inventory sheet', 'sharing-club' ) . '</a></p>';
			return;
		}
		/* translators: %d: number of items. */
		echo '<p>' . esc_html( sprintf( _n( '%d item', '%d items', count( $items ), 'sharing-club' ), count( $items ) ) ) . '</p>';
		echo '<p><a class="button" href="' . esc_url( self::edit_url( $number ) ) . '">' . esc_html__( 'Edit', 'sharing-club' ) . '</a> ';
		echo '<a class="button" target="_blank" href="' . esc_url( self::print_url( $number ) ) . '">' . esc_html__( 'Print', 'sharing-club' ) . '</a></p>';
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
		set_transient( self::key(), $data, HOUR_IN_SECONDS );
		wp_safe_redirect( self::url( array( 'view' => 'import' ) ) );
		exit;
	}

	/**
	 * Import the sheets ticked in the preview.
	 */
	public static function handle_import() {
		TAAS_Loan_Equipment::check( self::IMPORT );
		$data = get_transient( self::key() );
		if ( empty( $data['sheets'] ) ) {
			$data = array( 'error' => __( 'This preview was already imported or is more than an hour old. Choose the spreadsheet again to import it.', 'sharing-club' ) );
			set_transient( self::key(), $data, HOUR_IN_SECONDS );
			wp_safe_redirect( self::url( array( 'view' => 'import' ) ) );
			exit;
		}
		delete_transient( self::key() );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above.
		$chosen = isset( $_POST['sheets'] ) ? array_map( 'sanitize_text_field', wp_unslash( (array) $_POST['sheets'] ) ) : array();
		$saved  = 0;
		$failed = 0;
		foreach ( array_intersect_key( $data['sheets'], array_flip( $chosen ) ) as $number => $items ) {
			if ( self::set( $number, $items ) ) {
				++$saved;
			} else {
				++$failed;
			}
		}
		wp_safe_redirect(
			self::url(
				array(
					'imported' => (string) $saved,
					'failed'   => (string) $failed,
				)
			)
		);
		exit;
	}

	/**
	 * Save a sheet from the edit view.
	 */
	public static function handle_save() {
		TAAS_Loan_Equipment::check( self::SAVE );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked above.
		$package = isset( $_POST['package'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['package'] ) ) ) : '';
		$columns = array();
		foreach ( self::COLUMNS as $column ) {
			$columns[ $column ] = isset( $_POST['items'][ $column ] ) ? array_values( array_map( 'sanitize_text_field', wp_unslash( (array) $_POST['items'][ $column ] ) ) ) : array();
		}
		// phpcs:enable
		if ( '' === $package || strlen( $package ) > 100 ) {
			wp_safe_redirect( self::url() );
			exit;
		}
		$equipment = TAAS_Loan_Equipment::all();
		$items     = array();
		foreach ( array_keys( $columns['description'] ) as $i ) {
			$item = array();
			foreach ( $columns as $column => $values ) {
				$item[ $column ] = isset( $values[ $i ] ) ? $values[ $i ] : '';
			}
			$item = self::clean( $item );
			if ( '' === $item['description'] && isset( $equipment[ $item['id'] ] ) ) {
				$item['description'] = $equipment[ $item['id'] ]['description'];
			}
			if ( self::has_text( $item ) ) {
				$items[] = $item;
			}
		}
		$saved = self::set( $package, $items );
		wp_safe_redirect(
			self::url(
				array(
					'package' => $package,
					'saved'   => $saved ? '1' : '0',
				)
			)
		);
		exit;
	}

	/**
	 * Save the text at the top of every sheet.
	 */
	public static function handle_heading() {
		TAAS_Loan_Equipment::check( self::HEADING );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above.
		$text = isset( $_POST['heading'] ) ? trim( sanitize_textarea_field( wp_unslash( $_POST['heading'] ) ) ) : '';
		if ( '' === $text ) {
			// Back to the original text.
			delete_option( self::HEADING_OPTION );
		} else {
			update_option( self::HEADING_OPTION, $text, false );
		}
		wp_safe_redirect( self::url( array( 'heading' => '1' ) ) );
		exit;
	}

	/**
	 * Show the Inventory Sheets page.
	 */
	public static function render_page() {
		if ( ! current_user_can( TAAS_Loan_Access::CAP ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- only chooses what to show.
		$package = isset( $_GET['package'] ) ? trim( sanitize_text_field( wp_unslash( $_GET['package'] ) ) ) : '';
		$import  = isset( $_GET['view'] ) && 'import' === $_GET['view'];
		// phpcs:enable
		echo '<div class="wrap">';
		if ( $import ) {
			self::render_import();
		} elseif ( '' !== $package ) {
			self::render_edit( $package );
		} else {
			self::render_list();
		}
		echo '</div>';
	}

	/**
	 * Print a notice.
	 *
	 * @param string $text Text.
	 * @param bool   $ok   Whether it's good news.
	 */
	private static function notice( $text, $ok = true ) {
		echo '<div class="notice notice-' . ( $ok ? 'success' : 'error' ) . '"><p>' . esc_html( $text ) . '</p></div>';
	}

	/**
	 * Upload form and preview.
	 */
	private static function render_import() {
		echo '<h1>' . esc_html__( 'Import inventory sheets', 'sharing-club' ) . '</h1>';
		echo '<p><a href="' . esc_url( self::url() ) . '">&larr; ' . esc_html__( 'Back to Inventory Sheets', 'sharing-club' ) . '</a></p>';

		$data = get_transient( self::key() );
		if ( ! empty( $data['error'] ) ) {
			delete_transient( self::key() );
			self::notice( $data['error'], false );
		}
		echo '<p>' . esc_html__( 'Choose the Loan Program Master spreadsheet (.xlsx). The inventory tabs (P-1, P-2 and so on) are imported, and checked against the Telescopes, Eyepieces and Accessories tabs. The file is not kept on the website. You see a preview before anything changes.', 'sharing-club' ) . '</p>';
		TAAS_Loan_Equipment::render_upload( self::UPLOAD );
		if ( empty( $data['sheets'] ) ) {
			return;
		}

		echo '<h2>' . esc_html__( 'Preview', 'sharing-club' ) . '</h2>';
		TAAS_Loan_Equipment::render_lists( $data, array( 'warnings' => __( 'Please check', 'sharing-club' ) ) );
		if ( $data['warnings'] ) {
			echo '<p>' . esc_html__( 'Sheets are imported exactly as they are in the spreadsheet. You can correct them here afterwards.', 'sharing-club' ) . '</p>';
		}
		$sort = self::compare( $data['sheets'] );
		if ( ! $sort['created'] && ! $sort['changed'] ) {
			echo '<p><strong>' . esc_html__( 'Nothing to import: the sheets already match the spreadsheet.', 'sharing-club' ) . '</strong></p>';
			return;
		}

		$current = self::all();
		$titles  = self::titles();
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::IMPORT ) . '">';
		wp_nonce_field( self::IMPORT );
		foreach ( array(
			'created' => __( 'New sheets', 'sharing-club' ),
			'changed' => __( 'Different on the website. Tick a sheet to replace it with the spreadsheet\'s version', 'sharing-club' ),
		) as $key => $title ) {
			if ( ! $sort[ $key ] ) {
				continue;
			}
			echo '<h3>' . esc_html( $title . ' (' . count( $sort[ $key ] ) . ')' ) . '</h3>';
			foreach ( $sort[ $key ] as $number => $items ) {
				$lines = array_map( array( __CLASS__, 'line' ), $items );
				$old   = isset( $current[ $number ] ) ? array_map( array( __CLASS__, 'line' ), $current[ $number ] ) : array();
				$name  = isset( $titles[ $number ] ) ? $titles[ $number ] : $items[0]['description'];
				echo '<div><label><input type="checkbox" name="sheets[]" value="' . esc_attr( $number ) . '"' . checked( 'created', $key, false ) . '> ';
				/* translators: 1: package number, 2: package name. */
				echo esc_html( sprintf( __( 'Package %1$s, %2$s', 'sharing-club' ), $number, $name ) ) . '</label>';
				echo '<details style="margin-left:2em"><summary>' . esc_html( 'created' === $key ? __( 'Items', 'sharing-club' ) : __( 'Changes', 'sharing-club' ) ) . '</summary><ul>';
				if ( 'created' === $key ) {
					foreach ( $lines as $line ) {
						echo '<li>' . esc_html( $line ) . '</li>';
					}
				} else {
					$gone  = array_diff( $old, $lines );
					$added = array_diff( $lines, $old );
					foreach ( $gone as $line ) {
						echo '<li><del>' . esc_html( $line ) . '</del></li>';
					}
					foreach ( $added as $line ) {
						echo '<li><ins>' . esc_html( $line ) . '</ins></li>';
					}
					if ( ! $gone && ! $added ) {
						echo '<li>' . esc_html__( 'Same items in another order', 'sharing-club' ) . '</li>';
					}
				}
				echo '</ul></details></div>';
			}
		}
		submit_button( __( 'Import', 'sharing-club' ) );
		echo '</form>';
	}

	/**
	 * All sheets, and telescope packages that don't have one yet.
	 */
	private static function render_list() {
		$sheets = self::all();
		echo '<h1 class="wp-heading-inline">' . esc_html__( 'Inventory Sheets', 'sharing-club' ) . '</h1> ';
		if ( $sheets ) {
			echo '<a class="page-title-action" target="_blank" href="' . esc_url( self::print_url() ) . '">' . esc_html__( 'Print all', 'sharing-club' ) . '</a> ';
		}
		echo '<a class="page-title-action" href="' . esc_url( self::url( array( 'view' => 'import' ) ) ) . '">' . esc_html__( 'Import spreadsheet', 'sharing-club' ) . '</a><hr class="wp-header-end">';

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- only shows a message.
		if ( isset( $_GET['imported'] ) ) {
			$failed = isset( $_GET['failed'] ) ? absint( $_GET['failed'] ) : 0;
			/* translators: %d: number of sheets. */
			$text = sprintf( _n( 'Import finished: %d sheet saved.', 'Import finished: %d sheets saved.', absint( $_GET['imported'] ), 'sharing-club' ), absint( $_GET['imported'] ) );
			if ( $failed ) {
				/* translators: %d: number of sheets. */
				$text .= ' ' . sprintf( __( '%d could not be saved.', 'sharing-club' ), $failed );
			}
			self::notice( $text, ! $failed );
		}
		if ( isset( $_GET['heading'] ) ) {
			self::notice( __( 'Text saved.', 'sharing-club' ) );
		}
		// phpcs:enable

		$titles = self::titles();
		$rows   = $sheets;
		foreach ( TAAS_Loan_Waitlist::packages() as $package ) {
			$number  = trim( $package['number'] );
			$details = TAAS_Loan_Telescopes::get( $package['units'][0] );
			if ( '' !== $number && '' !== $details['type'] && ! isset( $rows[ $number ] ) ) {
				$rows[ $number ] = array();
			}
		}
		uksort( $rows, 'strnatcasecmp' );

		if ( ! $rows ) {
			echo '<p>' . esc_html__( 'Nothing here yet. Click Import spreadsheet, or type a Package Number below to create a sheet.', 'sharing-club' ) . '</p>';
		} else {
			echo '<table class="widefat striped" style="max-width:800px"><thead><tr>';
			foreach ( array( __( 'Package', 'sharing-club' ), __( 'Name', 'sharing-club' ), __( 'Items', 'sharing-club' ), __( 'Sheet', 'sharing-club' ) ) as $label ) {
				echo '<th scope="col">' . esc_html( $label ) . '</th>';
			}
			echo '</tr></thead><tbody>';
			foreach ( $rows as $number => $items ) {
				$name = isset( $titles[ $number ] ) ? $titles[ $number ] : $items[0]['description'];
				echo '<tr><td>' . esc_html( $number ) . '</td><td>' . esc_html( $name ) . '</td><td>' . ( $items ? count( $items ) : '—' ) . '</td><td>';
				if ( $items ) {
					echo '<a href="' . esc_url( self::edit_url( $number ) ) . '">' . esc_html__( 'Edit', 'sharing-club' ) . '</a> | ';
					echo '<a target="_blank" href="' . esc_url( self::print_url( $number ) ) . '">' . esc_html__( 'Print', 'sharing-club' ) . '</a>';
				} else {
					echo '<a href="' . esc_url( self::edit_url( $number ) ) . '">' . esc_html__( 'Create', 'sharing-club' ) . '</a>';
				}
				echo '</td></tr>';
			}
			echo '</tbody></table>';
		}

		echo '<form method="get" style="margin:1.5em 0"><input type="hidden" name="post_type" value="shared_item"><input type="hidden" name="page" value="' . esc_attr( self::PAGE ) . '">';
		echo '<label>' . esc_html__( 'Sheet for Package Number', 'sharing-club' ) . ' <input type="text" name="package" size="6" maxlength="100" required></label> ';
		submit_button( __( 'Create or edit', 'sharing-club' ), 'secondary', '', false );
		echo '</form>';

		echo '<h2>' . esc_html__( 'Text at the top of every sheet', 'sharing-club' ) . '</h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( self::HEADING ) . '">';
		wp_nonce_field( self::HEADING );
		echo '<p><textarea name="heading" rows="3" class="regular-text" aria-label="' . esc_attr__( 'Text at the top of every sheet', 'sharing-club' ) . '">' . esc_textarea( self::heading() ) . '</textarea></p>';
		echo '<p class="description">' . esc_html__( 'Printed under the TAAS logo, with the first line in bold. Leave it empty to go back to the original text.', 'sharing-club' ) . '</p>';
		submit_button( __( 'Save text', 'sharing-club' ), 'secondary' );
		echo '</form>';
	}

	/**
	 * Print one row of the edit view.
	 *
	 * @param array $item Item.
	 */
	private static function render_row( array $item ) {
		$labels = array(
			'id'          => __( 'Item', 'sharing-club' ),
			'description' => __( 'Description', 'sharing-club' ),
			'detail'      => __( 'F. L./Mag', 'sharing-club' ),
		);
		echo '<tr>';
		foreach ( $labels as $column => $label ) {
			printf(
				'<td><input type="text" name="items[%1$s][]" value="%2$s" aria-label="%3$s" style="width:100%%"%4$s></td>',
				esc_attr( $column ),
				esc_attr( $item[ $column ] ),
				esc_attr( $label ),
				'id' === $column ? ' list="taas-equipment-ids" autocomplete="off"' : ''
			);
		}
		echo '<td style="white-space:nowrap">';
		foreach ( array(
			'up'     => array( '↑', __( 'Move up', 'sharing-club' ) ),
			'down'   => array( '↓', __( 'Move down', 'sharing-club' ) ),
			'remove' => array( '✕', __( 'Remove', 'sharing-club' ) ),
		) as $do => $button ) {
			echo '<button type="button" class="button" data-do="' . esc_attr( $do ) . '" title="' . esc_attr( $button[1] ) . '" aria-label="' . esc_attr( $button[1] ) . '">' . esc_html( $button[0] ) . '</button> ';
		}
		echo '</td></tr>';
	}

	/**
	 * The edit view.
	 *
	 * @param string $package Package Number.
	 */
	private static function render_edit( $package ) {
		$items     = self::get( $package );
		$equipment = TAAS_Loan_Equipment::all();
		$titles    = self::titles();
		uksort( $equipment, 'strnatcasecmp' );

		/* translators: %s: package number. */
		echo '<h1 class="wp-heading-inline">' . esc_html( sprintf( __( 'Inventory sheet: Package %s', 'sharing-club' ), $package ) ) . '</h1> ';
		if ( $items ) {
			echo '<a class="page-title-action" target="_blank" href="' . esc_url( self::print_url( $package ) ) . '">' . esc_html__( 'Print', 'sharing-club' ) . '</a>';
		}
		echo '<hr class="wp-header-end">';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only shows a message.
		$saved = isset( $_GET['saved'] ) ? sanitize_key( $_GET['saved'] ) : '';
		if ( '' !== $saved ) {
			self::notice( '1' === $saved ? __( 'Sheet saved.', 'sharing-club' ) : __( 'Could not save. Please try again.', 'sharing-club' ), '1' === $saved );
		}
		echo '<p><a href="' . esc_url( self::url() ) . '">&larr; ' . esc_html__( 'Back to Inventory Sheets', 'sharing-club' ) . '</a></p>';
		if ( isset( $titles[ $package ] ) ) {
			echo '<p><strong>' . esc_html( $titles[ $package ] ) . '</strong></p>';
		}

		$problems = $items ? self::problems( $package, $items, $equipment ) : array();
		if ( $problems ) {
			echo '<div class="notice notice-warning inline"><p><strong>' . esc_html__( 'This sheet and the equipment list disagree:', 'sharing-club' ) . '</strong></p><ul style="list-style:disc;margin-left:2em">';
			foreach ( $problems as $problem ) {
				echo '<li>' . esc_html( $problem ) . '</li>';
			}
			echo '</ul></div>';
		}

		echo '<p>' . esc_html__( 'For a telescope, eyepiece or accessory, type its ID or pick it from the list, and the description fills in. For anything else, leave Item empty and type a description.', 'sharing-club' ) . '</p>';
		echo '<form id="taas-inventory-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::SAVE ) . '"><input type="hidden" name="package" value="' . esc_attr( $package ) . '">';
		wp_nonce_field( self::SAVE );
		echo '<table class="widefat" style="max-width:900px"><thead><tr><th scope="col" style="width:7em">' . esc_html__( 'Item', 'sharing-club' ) . '</th><th scope="col">' . esc_html__( 'Description', 'sharing-club' ) . '</th><th scope="col" style="width:8em">' . esc_html__( 'F. L./Mag', 'sharing-club' ) . '</th><td></td></tr></thead><tbody>';
		$blank = array_fill_keys( self::COLUMNS, '' );
		if ( ! $items ) {
			// Start a new sheet with what the equipment list has for this package.
			foreach ( TAAS_Loan_Equipment::for_package( $package ) as $row ) {
				$focal   = (float) $row['focal_length'];
				$items[] = array(
					'id'          => $row['equipment_id'],
					'description' => $row['description'],
					'detail'      => $focal ? $focal . ' mm' : '',
				);
			}
		}
		foreach ( $items ? $items : array( $blank ) as $item ) {
			self::render_row( $item );
		}
		echo '</tbody></table>';
		echo '<template id="taas-inventory-row">';
		self::render_row( $blank );
		echo '</template>';
		echo '<p><button type="button" class="button" id="taas-inventory-add">' . esc_html__( 'Add item', 'sharing-club' ) . '</button></p>';
		echo '<datalist id="taas-equipment-ids">';
		foreach ( $equipment as $id => $row ) {
			echo '<option value="' . esc_attr( $id ) . '">' . esc_html( $row['description'] ) . '</option>';
		}
		echo '</datalist>';
		submit_button( __( 'Save sheet', 'sharing-club' ) );
		echo '<p class="description">' . esc_html__( 'Empty lines are left out. Saving with no items deletes the sheet.', 'sharing-club' ) . '</p>';
		echo '</form>';
	}

	/**
	 * The printable page: one sheet, or all of them with a page each.
	 */
	public static function render_print() {
		if ( ! current_user_can( TAAS_Loan_Access::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'sharing-club' ), 403 );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only chooses what to show.
		$package = isset( $_GET['package'] ) ? trim( sanitize_text_field( wp_unslash( $_GET['package'] ) ) ) : '';
		$sheets  = self::all();
		if ( '' !== $package ) {
			$sheets = array_intersect_key( $sheets, array( $package => true ) );
		}
		if ( ! $sheets ) {
			wp_die( esc_html__( 'There is no inventory sheet to print.', 'sharing-club' ), 404 );
		}
		$heading = preg_split( '/\R/', self::heading() );
		$first   = array_shift( $heading );
		/* translators: %s: package number. */
		$title = '' !== $package ? sprintf( __( 'Inventory sheet: Package %s', 'sharing-club' ), $package ) : __( 'Inventory Sheets', 'sharing-club' );
		nocache_headers();
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width">
<title><?php echo esc_html( $title ); ?></title>
<style>
	body { margin: 0; background: #f0f0f1; color: #000; font: 11pt/1.35 Arial, Helvetica, sans-serif; }
	.bar { padding: 12px; text-align: center; }
	.bar button { padding: 6px 18px; font-size: 14px; cursor: pointer; }
	.sheet { box-sizing: border-box; width: 6in; max-width: 100%; margin: 0 auto 24px; padding: .4in; background: #fff; text-align: center; }
	.sheet img { display: block; width: 3.4in; max-width: 100%; height: auto; margin: 0 auto 14px; }
	.sheet p { margin: 0; }
	.sheet .first { font-size: 13pt; font-weight: bold; }
	table { width: 100%; margin-top: 14px; border-collapse: collapse; }
	caption { padding: 5px; border: 1px solid #000; border-bottom: 0; background: #d9e2f3; font-size: 14pt; font-weight: bold; }
	th, td { padding: 4px 8px; border: 1px solid #000; overflow-wrap: anywhere; }
	th { background: #ececec; }
	tr { break-inside: avoid; }
	td:nth-child(2) { text-align: left; }
	.id { width: 5em; }
	.detail { width: 6em; }
	@page { margin: .5in; }
	@media print {
		body { background: none; }
		.bar { display: none; }
		.sheet { margin: 0 auto; padding: 0; }
		.sheet + .sheet { break-before: page; }
		caption, th { print-color-adjust: exact; -webkit-print-color-adjust: exact; }
	}
</style>
</head>
<body>
<div class="bar"><button type="button" onclick="window.print()"><?php esc_html_e( 'Print', 'sharing-club' ); ?></button></div>
		<?php
		foreach ( $sheets as $number => $items ) {
			// Packages without eyepieces don't need the last column.
			$detail = '' !== implode( '', array_column( $items, 'detail' ) );
			echo '<div class="sheet"><img src="' . esc_url( plugin_dir_url( __FILE__ ) . 'images/taas-logo.jpg' ) . '" width="1667" height="632" alt="' . esc_attr__( 'The Albuquerque Astronomical Society', 'sharing-club' ) . '">';
			echo '<p class="first">' . esc_html( $first ) . '</p>';
			foreach ( $heading as $line ) {
				echo '<p>' . esc_html( $line ) . '</p>';
			}
			/* translators: %s: package number. */
			echo '<table><caption>' . esc_html( sprintf( __( 'Package %s', 'sharing-club' ), $number ) ) . '</caption><thead><tr><th class="id">' . esc_html__( 'Item', 'sharing-club' ) . '</th><th>' . esc_html__( 'Description', 'sharing-club' ) . '</th>';
			if ( $detail ) {
				echo '<th class="detail">' . esc_html__( 'F. L./Mag', 'sharing-club' ) . '</th>';
			}
			echo '</tr></thead><tbody>';
			foreach ( $items as $item ) {
				echo '<tr><td>' . esc_html( $item['id'] ) . '</td><td>' . esc_html( $item['description'] ) . '</td>';
				if ( $detail ) {
					echo '<td>' . esc_html( $item['detail'] ) . '</td>';
				}
				echo '</tr>';
			}
			echo '</tbody></table></div>';
		}
		echo "\n</body>\n</html>";
		exit;
	}

	/* ------------------------------------------------------------------
	 * WP-CLI
	 * ------------------------------------------------------------------ */

	/**
	 * Import inventory sheets from the Loan Program Master spreadsheet.
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : Path of the .xlsx file.
	 *
	 * [--dry-run]
	 * : Show what would happen without changing anything.
	 *
	 * [--replace]
	 * : Also replace sheets that are different on the website.
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public static function cli( $args, $assoc_args ) {
		$data = self::read( $args[0] );
		if ( is_wp_error( $data ) ) {
			WP_CLI::error( $data->get_error_message() );
		}
		foreach ( $data['warnings'] as $line ) {
			WP_CLI::warning( $line );
		}
		$sort    = self::compare( $data['sheets'] );
		$replace = ! empty( $assoc_args['replace'] );
		if ( empty( $assoc_args['dry-run'] ) ) {
			foreach ( $sort['created'] + ( $replace ? $sort['changed'] : array() ) as $number => $items ) {
				if ( ! self::set( $number, $items ) ) {
					WP_CLI::error( sprintf( 'Package %s could not be saved.', $number ) );
				}
			}
		}
		WP_CLI::success(
			sprintf(
				'%s%d sheets added, %d %s, %d unchanged.',
				empty( $assoc_args['dry-run'] ) ? '' : 'Dry run: ',
				count( $sort['created'] ),
				count( $sort['changed'] ),
				$replace ? 'replaced' : 'different on the website and kept (use --replace)',
				count( $sort['unchanged'] )
			)
		);
	}
}

TAAS_Loan_Inventory::init();
