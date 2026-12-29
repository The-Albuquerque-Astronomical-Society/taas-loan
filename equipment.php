<?php
/**
 * Equipment database.
 *
 * One row for each telescope, eyepiece and accessory TAAS owns, filled from the
 * Telescopes, Eyepieces and Accessories tabs of the Loan Program Master spreadsheet.
 * Packages (what members borrow) are separate and are not changed by the import.
 *
 * Admin page: TAAS Loan Program > Equipment
 * WP-CLI:     wp taas-loan import-equipment <file> [--dry-run] [--remove-missing]
 *
 * @package TAAS_Loan_Program
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores, imports and lists equipment.
 */
class TAAS_Loan_Equipment {

	/** Admin page slug. */
	const PAGE = 'taas-equipment';

	/** Form action and nonce names. */
	const UPLOAD = 'taas_equipment_upload';
	const IMPORT = 'taas_equipment_import';

	/** Option with the version of the table on this site. */
	const DB_OPTION  = 'taas_loan_equipment_db';
	const DB_VERSION = '1';

	/** Largest file read out of the spreadsheet, unpacked. */
	const MAX_BYTES = 52428800;

	/**
	 * Register hooks.
	 */
	public static function init() {
		// Runs after an update too, not only on activation.
		add_action( 'init', array( __CLASS__, 'create_table' ) );
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ) );
		add_action( 'add_meta_boxes_shared_item', array( __CLASS__, 'add_box' ) );
		add_action( 'admin_post_' . self::UPLOAD, array( __CLASS__, 'handle_upload' ) );
		add_action( 'admin_post_' . self::IMPORT, array( __CLASS__, 'handle_import' ) );

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			WP_CLI::add_command( 'taas-loan import-equipment', array( __CLASS__, 'cli' ) );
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
		return $wpdb->prefix . 'taas_equipment';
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
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			equipment_id varchar(20) NOT NULL,
			type varchar(20) NOT NULL,
			description varchar(255) NOT NULL,
			package varchar(100) NOT NULL DEFAULT '',
			value decimal(10,2) DEFAULT NULL,
			aperture_in decimal(8,2) DEFAULT NULL,
			aperture_mm decimal(8,1) DEFAULT NULL,
			focal_length decimal(8,1) DEFAULT NULL,
			focal_ratio decimal(8,1) DEFAULT NULL,
			focuser varchar(50) NOT NULL DEFAULT '',
			comment text NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY equipment_id (equipment_id)
			) " . $wpdb->get_charset_collate() . ';'
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) === $table ) {
			update_option( self::DB_OPTION, self::DB_VERSION );
		}
	}

	/**
	 * All equipment.
	 *
	 * @return array<string,array> Equipment ID => row.
	 */
	public static function all() {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is built from $wpdb->prefix.
		$rows = (array) $wpdb->get_results( "SELECT * FROM `{$table}`", ARRAY_A );
		return array_column( $rows, null, 'equipment_id' );
	}

	/**
	 * Equipment in a package: telescopes first, then eyepieces, then accessories.
	 *
	 * @param string $number Package Number.
	 * @return array[] Rows.
	 */
	public static function for_package( $number ) {
		global $wpdb;
		$number = trim( $number );
		if ( '' === $number ) {
			return array();
		}
		$table = self::table();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is built from $wpdb->prefix.
		return (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM `{$table}` WHERE package = %s
				ORDER BY FIELD( type, 'telescope', 'eyepiece', 'accessory' ), LENGTH( equipment_id ), equipment_id",
				$number
			),
			ARRAY_A
		);
		// phpcs:enable
	}

	/**
	 * Print what's in a package on its website page. IDs, values and comments are left out.
	 *
	 * @param string $number Package Number.
	 */
	public static function render_item( $number ) {
		$rows = self::for_package( $number );
		if ( ! $rows ) {
			return;
		}
		echo '<div class="taas-loan-equipment"><h2>' . esc_html__( 'In this package', 'sharing-club' ) . '</h2><ul>';
		foreach ( array_count_values( array_column( $rows, 'description' ) ) as $description => $count ) {
			echo '<li>' . esc_html( $description . ( $count > 1 ? ' × ' . $count : '' ) ) . '</li>';
		}
		echo '</ul></div>';
	}

	/**
	 * Add the Equipment box to the package edit screen.
	 */
	public static function add_box() {
		if ( current_user_can( TAAS_Loan_Access::CAP ) ) {
			add_meta_box( 'taas-package-equipment', __( 'Equipment in this package', 'sharing-club' ), array( __CLASS__, 'render_box' ), 'shared_item', 'normal', 'high' );
		}
	}

	/**
	 * Print the Equipment box.
	 *
	 * @param WP_Post $post Package.
	 */
	public static function render_box( $post ) {
		$rows = self::for_package( TAAS_Loan_Package::get( $post->ID ) );
		if ( ! $rows ) {
			echo '<p>' . esc_html__( 'No equipment has this Package Number.', 'sharing-club' ) . '</p>';
		} else {
			$labels = array_intersect_key( self::labels( 'accessory' ), array_flip( array( 'equipment_id', 'description', 'value', 'comment' ) ) );
			echo '<table class="widefat striped"><thead><tr>';
			foreach ( $labels as $label ) {
				echo '<th scope="col">' . esc_html( $label ) . '</th>';
			}
			echo '</tr></thead><tbody>';
			foreach ( $rows as $row ) {
				echo '<tr>';
				foreach ( array_keys( $labels ) as $column ) {
					echo '<td>' . esc_html( 'value' === $column ? self::money( $row['value'] ) : self::shown( $row[ $column ] ) ) . '</td>';
				}
				echo '</tr>';
			}
			echo '</tbody></table>';
		}
		echo '<p class="description">' . esc_html__( 'Comes from the spreadsheet. To change it, edit the spreadsheet and import it again.', 'sharing-club' ) . ' <a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Equipment', 'sharing-club' ) . '</a></p>';
	}

	/**
	 * Delete all equipment. Used by "Delete all data".
	 *
	 * @return int Rows deleted.
	 */
	public static function delete_all() {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is built from $wpdb->prefix.
		return (int) $wpdb->query( "DELETE FROM `{$table}`" );
	}

	/**
	 * The spreadsheet tabs: type => tab name.
	 *
	 * @return array<string,string>
	 */
	private static function tabs() {
		return array(
			'telescope' => 'Telescopes',
			'eyepiece'  => 'Eyepieces',
			'accessory' => 'Accessories',
		);
	}

	/**
	 * Columns of a tab: database column => spreadsheet headings it can have.
	 *
	 * @param string $type Equipment type.
	 * @return array<string,string[]>
	 */
	private static function headings( $type ) {
		$columns = array(
			'equipment_id' => array( 'ID' ),
			'description'  => array( 'Description' ),
			'package'      => array( 'Package', 'Package or Location' ),
			'value'        => array( 'Value' ),
		);
		if ( 'telescope' === $type ) {
			$columns += array(
				'aperture_in'  => array( 'Aperture (In)' ),
				'aperture_mm'  => array( 'Aperture (mm)' ),
				'focal_length' => array( 'F. L. (mm)' ),
				'focal_ratio'  => array( 'f' ),
				'focuser'      => array( 'Focuser' ),
			);
		}
		$columns['comment'] = array( 'Comment' );
		return $columns;
	}

	/**
	 * Decimal places of the number columns.
	 *
	 * @return array<string,int>
	 */
	private static function decimals() {
		return array(
			'value'        => 2,
			'aperture_in'  => 2,
			'aperture_mm'  => 1,
			'focal_length' => 1,
			'focal_ratio'  => 1,
		);
	}

	/**
	 * Column names shown on the Equipment page.
	 *
	 * @param string $type Equipment type.
	 * @return array<string,string>
	 */
	private static function labels( $type ) {
		$labels = array(
			'equipment_id' => __( 'ID', 'sharing-club' ),
			'description'  => __( 'Description', 'sharing-club' ),
			'package'      => __( 'Package or location', 'sharing-club' ),
			'value'        => __( 'Value', 'sharing-club' ),
			'aperture_in'  => __( 'Aperture (in)', 'sharing-club' ),
			'aperture_mm'  => __( 'Aperture (mm)', 'sharing-club' ),
			'focal_length' => __( 'Focal length (mm)', 'sharing-club' ),
			'focal_ratio'  => __( 'Focal ratio', 'sharing-club' ),
			'focuser'      => __( 'Focuser', 'sharing-club' ),
			'comment'      => __( 'Comment', 'sharing-club' ),
		);
		return array_intersect_key( $labels, self::headings( $type ) );
	}

	/* ------------------------------------------------------------------
	 * Reading the spreadsheet
	 * ------------------------------------------------------------------ */

	/**
	 * Read one XML file out of the spreadsheet.
	 *
	 * @param ZipArchive $zip  Open spreadsheet.
	 * @param string     $name File inside it.
	 * @return SimpleXMLElement|null
	 */
	private static function xml( ZipArchive $zip, $name ) {
		$stat = $zip->statName( $name );
		if ( ! $stat || $stat['size'] > self::MAX_BYTES ) {
			return null;
		}
		$text = $zip->getFromName( $name );
		// Real spreadsheets never declare a document type.
		if ( ! $text || false !== stripos( $text, '<!DOCTYPE' ) ) {
			return null;
		}
		$before = libxml_use_internal_errors( true );
		$xml    = simplexml_load_string( $text, 'SimpleXMLElement', LIBXML_NONET );
		libxml_clear_errors();
		libxml_use_internal_errors( $before );
		return $xml ? $xml : null;
	}

	/**
	 * Text of a shared or inline string, which can be split into formatted runs.
	 *
	 * @param SimpleXMLElement $node String element.
	 * @return string
	 */
	private static function text( SimpleXMLElement $node ) {
		$text = (string) $node->t;
		foreach ( $node->r as $run ) {
			$text .= (string) $run->t;
		}
		return $text;
	}

	/**
	 * Names of all tabs.
	 *
	 * @param string $path Path of the .xlsx file.
	 * @return string[]|WP_Error
	 */
	public static function tab_names( $path ) {
		$checked = self::read_tabs( $path, array() );
		if ( is_wp_error( $checked ) ) {
			return $checked;
		}
		$zip = new ZipArchive();
		$zip->open( $path );
		$book = self::xml( $zip, 'xl/workbook.xml' );
		$zip->close();
		$out = array();
		foreach ( $book->sheets->sheet as $sheet ) {
			$out[] = trim( (string) $sheet['name'] );
		}
		return $out;
	}

	/**
	 * Cells of some tabs. The other tabs are not read.
	 *
	 * @param string               $path Path of the .xlsx file.
	 * @param array<string,string> $tabs Key => tab name.
	 * @return array|WP_Error Key => rows, each column letter => text.
	 */
	public static function read_tabs( $path, array $tabs ) {
		$unreadable = new WP_Error( 'taas_equipment_file', __( 'This file could not be read. Save it as an Excel workbook (.xlsx) and try again.', 'sharing-club' ) );
		if ( ! class_exists( 'ZipArchive' ) || ! function_exists( 'simplexml_load_string' ) ) {
			return new WP_Error( 'taas_equipment_zip', __( 'This server cannot read spreadsheets. Ask your web host to turn on the PHP "zip" and "simplexml" extensions.', 'sharing-club' ) );
		}
		$zip = new ZipArchive();
		if ( true !== $zip->open( $path ) ) {
			return $unreadable;
		}
		$book  = self::xml( $zip, 'xl/workbook.xml' );
		$links = self::xml( $zip, 'xl/_rels/workbook.xml.rels' );
		if ( ! $book || ! $links ) {
			$zip->close();
			return $unreadable;
		}

		$targets = array();
		foreach ( $links->Relationship as $link ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			$target                         = (string) $link['Target'];
			$targets[ (string) $link['Id'] ] = '/' === substr( $target, 0, 1 ) ? substr( $target, 1 ) : 'xl/' . $target;
		}
		$files = array();
		foreach ( $book->sheets->sheet as $sheet ) {
			$id = (string) $sheet->attributes( 'r', true )->id;
			if ( isset( $targets[ $id ] ) ) {
				$files[ strtolower( trim( (string) $sheet['name'] ) ) ] = $targets[ $id ];
			}
		}

		$strings = array();
		$shared  = self::xml( $zip, 'xl/sharedStrings.xml' );
		if ( $shared ) {
			foreach ( $shared->si as $string ) {
				$strings[] = self::text( $string );
			}
		}

		$out = array();
		foreach ( $tabs as $type => $tab ) {
			$file  = strtolower( $tab );
			$sheet = isset( $files[ $file ] ) ? self::xml( $zip, $files[ $file ] ) : null;
			if ( ! $sheet ) {
				$zip->close();
				/* translators: %s: spreadsheet tab name. */
				return new WP_Error( 'taas_equipment_tab', sprintf( __( 'The spreadsheet has no readable "%s" tab.', 'sharing-club' ), $tab ) );
			}
			$out[ $type ] = array();
			foreach ( $sheet->sheetData->row as $row ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
				$cells = array();
				foreach ( $row->c as $cell ) {
					$kind = (string) $cell['t'];
					$text = (string) $cell->v;
					if ( 's' === $kind ) {
						$text = isset( $strings[ (int) $text ] ) ? $strings[ (int) $text ] : '';
					} elseif ( 'inlineStr' === $kind ) {
						$text = self::text( $cell->is );
					} elseif ( ( '' === $kind || 'n' === $kind ) && is_numeric( $text ) ) {
						$text = (string) round( (float) $text, 6 );
					}
					$cells[ preg_replace( '/\d+/', '', (string) $cell['r'] ) ] = trim( $text );
				}
				$out[ $type ][] = $cells;
			}
		}
		$zip->close();
		return $out;
	}

	/**
	 * Equipment in a spreadsheet, ready for the database.
	 *
	 * @param string $path Path of the .xlsx file.
	 * @return array|WP_Error 'rows' (equipment ID => row), 'blank' (IDs without a
	 *                        description) and 'warnings'.
	 */
	public static function read( $path ) {
		$tabs = self::read_tabs( $path, self::tabs() );
		if ( is_wp_error( $tabs ) ) {
			return $tabs;
		}
		$out   = array(
			'rows'     => array(),
			'blank'    => array(),
			'warnings' => array(),
		);
		$names = self::tabs();

		foreach ( $tabs as $type => $rows ) {
			// Find columns by heading, so they can be moved around in the spreadsheet.
			$found = array();
			foreach ( (array) array_shift( $rows ) as $letter => $heading ) {
				$found[ strtolower( preg_replace( '/[^a-z0-9]/i', '', $heading ) ) ] = $letter;
			}
			$letters = array();
			foreach ( self::headings( $type ) as $column => $headings ) {
				foreach ( $headings as $heading ) {
					$key = strtolower( preg_replace( '/[^a-z0-9]/i', '', $heading ) );
					if ( isset( $found[ $key ] ) ) {
						$letters[ $column ] = $found[ $key ];
					}
				}
				// Importing without a column would empty it in the database.
				if ( ! isset( $letters[ $column ] ) ) {
					/* translators: 1: spreadsheet tab name, 2: column heading. */
					return new WP_Error( 'taas_equipment_column', sprintf( __( 'The "%1$s" tab has no "%2$s" column. The headings must be in the first row.', 'sharing-club' ), $names[ $type ], $headings[0] ) );
				}
			}

			foreach ( $rows as $cells ) {
				$row = array( 'type' => $type );
				foreach ( $letters as $column => $letter ) {
					$row[ $column ] = isset( $cells[ $letter ] ) ? sanitize_text_field( $cells[ $letter ] ) : '';
				}
				$id = strtoupper( $row['equipment_id'] );
				if ( '' === $id ) {
					if ( '' !== $row['description'] ) {
						/* translators: 1: equipment description, 2: spreadsheet tab name. */
						$out['warnings'][] = sprintf( __( '"%1$s" on the %2$s tab has no ID, so it was left out.', 'sharing-club' ), $row['description'], $names[ $type ] );
					}
					continue;
				}
				if ( '' === $row['description'] ) {
					$out['blank'][] = $id;
					continue;
				}
				if ( isset( $out['rows'][ $id ] ) ) {
					/* translators: %s: equipment ID. */
					$out['warnings'][] = sprintf( __( '%s is in the spreadsheet more than once. Only the first one is used.', 'sharing-club' ), $id );
					continue;
				}
				$row['equipment_id'] = $id;
				foreach ( self::decimals() as $column => $places ) {
					$text           = isset( $row[ $column ] ) ? $row[ $column ] : '';
					$row[ $column ] = is_numeric( $text ) ? number_format( (float) $text, $places, '.', '' ) : null;
					if ( null === $row[ $column ] && ! in_array( strtoupper( $text ), array( '', '-', 'N/A' ), true ) ) {
						/* translators: 1: equipment ID, 2: column heading, 3: the text found. */
						$out['warnings'][] = sprintf( __( '%1$s: "%3$s" in the %2$s column is not a number, so it was left empty.', 'sharing-club' ), $id, self::labels( $type )[ $column ], $text );
					}
				}
				$row                += array( 'focuser' => '' );
				$out['rows'][ $id ] = $row;
			}
		}
		if ( ! $out['rows'] ) {
			return new WP_Error( 'taas_equipment_empty', __( 'No equipment was found in the spreadsheet.', 'sharing-club' ) );
		}
		return $out;
	}

	/* ------------------------------------------------------------------
	 * Importing
	 * ------------------------------------------------------------------ */

	/**
	 * Add new equipment and update what changed. Matches on equipment ID.
	 *
	 * @param array $rows           Rows from read().
	 * @param bool  $dry_run        Only report what would happen.
	 * @param bool  $remove_missing Delete equipment that is not in $rows.
	 * @return array<string,string[]> Report.
	 */
	public static function import( array $rows, $dry_run = false, $remove_missing = false ) {
		global $wpdb;
		$report  = array(
			'created'   => array(),
			'updated'   => array(),
			'unchanged' => array(),
			'missing'   => array(),
			'removed'   => array(),
			'errors'    => array(),
		);
		$current = self::all();

		foreach ( $rows as $id => $row ) {
			$name = $id . ': ' . $row['description'];
			if ( ! isset( $current[ $id ] ) ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$ok   = $dry_run || $wpdb->insert( self::table(), $row );
				$list = 'created';
			} else {
				$changes = array();
				$labels  = self::labels( $row['type'] );
				foreach ( $row as $column => $value ) {
					$old = $current[ $id ][ $column ];
					if ( $old !== $value ) {
						$changes[] = sprintf( '%s: %s → %s', isset( $labels[ $column ] ) ? $labels[ $column ] : $column, self::shown( $old ), self::shown( $value ) );
					}
				}
				if ( ! $changes ) {
					$report['unchanged'][] = $name;
					continue;
				}
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$ok    = $dry_run || false !== $wpdb->update( self::table(), $row, array( 'equipment_id' => $id ) );
				$list  = 'updated';
				$name .= ' (' . implode( '; ', $changes ) . ')';
			}
			$report[ $ok ? $list : 'errors' ][] = $name;
		}

		foreach ( array_diff_key( $current, $rows ) as $id => $row ) {
			$name = $id . ': ' . $row['description'];
			if ( ! $remove_missing ) {
				$report['missing'][] = $name;
				continue;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$ok = $dry_run || $wpdb->delete( self::table(), array( 'equipment_id' => $id ) );

			$report[ $ok ? 'removed' : 'errors' ][] = $name;
		}
		return $report;
	}

	/**
	 * A stored value as people write it: "50" instead of "50.0", "—" for nothing.
	 *
	 * @param string|null $value Value.
	 * @return string
	 */
	private static function shown( $value ) {
		if ( null === $value || '' === $value ) {
			return '—';
		}
		return preg_match( '/^-?\d+\.\d+$/', $value ) ? rtrim( rtrim( $value, '0' ), '.' ) : $value;
	}

	/**
	 * A dollar value, without cents when there are none.
	 *
	 * @param string|null $value Value.
	 * @return string
	 */
	private static function money( $value ) {
		if ( null === $value ) {
			return '—';
		}
		$value = (float) $value;
		return '$' . number_format_i18n( $value, floor( $value ) === $value ? 0 : 2 );
	}

	/* ------------------------------------------------------------------
	 * Admin page
	 * ------------------------------------------------------------------ */

	/**
	 * Add TAAS Loan Program > Equipment.
	 */
	public static function add_menu() {
		add_submenu_page(
			'edit.php?post_type=shared_item',
			__( 'Equipment', 'sharing-club' ),
			__( 'Equipment', 'sharing-club' ),
			TAAS_Loan_Access::CAP,
			self::PAGE,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Address of the Equipment page.
	 *
	 * @param array $args Extra query arguments.
	 * @return string
	 */
	private static function url( array $args = array() ) {
		return add_query_arg(
			array_map( 'rawurlencode', $args ),
			admin_url( 'edit.php?post_type=shared_item&page=' . self::PAGE )
		);
	}

	/**
	 * Where a user's preview or result is kept between pages.
	 *
	 * @param string $what 'preview' or 'result'.
	 * @return string
	 */
	private static function key( $what ) {
		return 'taas_equipment_' . $what . '_' . get_current_user_id();
	}

	/**
	 * Stop unless this form was sent by someone allowed to import.
	 *
	 * @param string $action Form action.
	 */
	public static function check( $action ) {
		if ( ! current_user_can( TAAS_Loan_Access::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'sharing-club' ), 403 );
		}
		check_admin_referer( $action );
	}

	/**
	 * The spreadsheet that was just uploaded. Call check() first.
	 *
	 * @return string|WP_Error Path.
	 */
	public static function uploaded_file() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput -- checked by the caller; tmp_name is set by PHP.
		$path = isset( $_FILES['spreadsheet']['tmp_name'] ) ? $_FILES['spreadsheet']['tmp_name'] : '';
		// phpcs:enable
		if ( $path && is_uploaded_file( $path ) ) {
			return $path;
		}
		return new WP_Error( 'taas_equipment_upload', __( 'The file did not arrive. Choose the spreadsheet and try again. If it keeps happening, the file may be bigger than this server allows.', 'sharing-club' ) );
	}

	/**
	 * Print the form for choosing a spreadsheet.
	 *
	 * @param string $action Form action.
	 */
	public static function render_upload( $action ) {
		echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( $action ) . '">';
		wp_nonce_field( $action );
		echo '<p><input type="file" name="spreadsheet" accept=".xlsx" required aria-label="' . esc_attr__( 'Spreadsheet', 'sharing-club' ) . '"> ';
		submit_button( __( 'Preview', 'sharing-club' ), 'secondary', 'submit', false );
		echo '</p></form>';
	}

	/**
	 * Read an uploaded spreadsheet and show the preview.
	 *
	 * The file itself is not kept: PHP deletes it when this request ends.
	 */
	public static function handle_upload() {
		self::check( self::UPLOAD );
		$path = self::uploaded_file();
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
		self::check( self::IMPORT );
		$data = get_transient( self::key( 'preview' ) );
		if ( empty( $data['rows'] ) ) {
			$data = array( 'error' => __( 'This preview was already imported or is more than an hour old. Choose the spreadsheet again to import it.', 'sharing-club' ) );
			set_transient( self::key( 'preview' ), $data, HOUR_IN_SECONDS );
			wp_safe_redirect( self::url( array( 'view' => 'import' ) ) );
			exit;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above.
		$report = self::import( $data['rows'], false, ! empty( $_POST['remove_missing'] ) );
		delete_transient( self::key( 'preview' ) );
		set_transient( self::key( 'result' ), $report, HOUR_IN_SECONDS );
		wp_safe_redirect( self::url() );
		exit;
	}

	/**
	 * Show the Equipment page.
	 */
	public static function render_page() {
		if ( ! current_user_can( TAAS_Loan_Access::CAP ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only chooses what to show.
		$importing = isset( $_GET['view'] ) && 'import' === $_GET['view'];
		echo '<div class="wrap">';
		if ( $importing ) {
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
		echo '<h1>' . esc_html__( 'Import equipment', 'sharing-club' ) . '</h1>';
		echo '<p><a href="' . esc_url( self::url() ) . '">&larr; ' . esc_html__( 'Back to Equipment', 'sharing-club' ) . '</a></p>';

		$data = get_transient( self::key( 'preview' ) );
		if ( ! empty( $data['error'] ) ) {
			delete_transient( self::key( 'preview' ) );
			echo '<div class="notice notice-error"><p>' . esc_html( $data['error'] ) . '</p></div>';
		}

		echo '<p>' . esc_html__( 'Choose the Loan Program Master spreadsheet (.xlsx). Only the Telescopes, Eyepieces and Accessories tabs are used, and the file is not kept on the website. You see a preview before anything changes.', 'sharing-club' ) . '</p>';
		self::render_upload( self::UPLOAD );

		if ( empty( $data['rows'] ) ) {
			return;
		}

		$report = self::import( $data['rows'], true );
		echo '<h2>' . esc_html__( 'Preview', 'sharing-club' ) . '</h2>';
		self::render_lists(
			$report,
			array(
				'created'   => __( 'Will be added', 'sharing-club' ),
				'updated'   => __( 'Will be updated', 'sharing-club' ),
				'missing'   => __( 'In the database but not in the spreadsheet', 'sharing-club' ),
				'unchanged' => __( 'Already up to date', 'sharing-club' ),
			)
		);
		self::render_lists( $data, array( 'warnings' => __( 'Please check', 'sharing-club' ) ) );
		if ( $data['blank'] ) {
			/* translators: %d: number of IDs. */
			echo '<p>' . esc_html( sprintf( _n( '%d ID has no description in the spreadsheet and is skipped.', '%d IDs have no description in the spreadsheet and are skipped.', count( $data['blank'] ), 'sharing-club' ), count( $data['blank'] ) ) ) . '</p>';
		}

		if ( ! $report['created'] && ! $report['updated'] && ! $report['missing'] ) {
			echo '<p><strong>' . esc_html__( 'Nothing to import: the database already matches the spreadsheet.', 'sharing-club' ) . '</strong></p>';
			return;
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::IMPORT ) . '">';
		wp_nonce_field( self::IMPORT );
		if ( $report['missing'] ) {
			echo '<p><label><input type="checkbox" name="remove_missing" value="1"> ';
			echo esc_html__( 'Also delete the equipment that is not in the spreadsheet', 'sharing-club' ) . '</label></p>';
		}
		submit_button( __( 'Import', 'sharing-club' ) );
		echo '</form>';
	}

	/**
	 * Print parts of a report as lists.
	 *
	 * @param array                $report Report.
	 * @param array<string,string> $titles Report key => heading.
	 */
	public static function render_lists( array $report, array $titles ) {
		foreach ( $titles as $key => $title ) {
			if ( empty( $report[ $key ] ) ) {
				continue;
			}
			echo '<details' . ( 'unchanged' === $key ? '' : ' open' ) . '><summary><strong>' . esc_html( $title ) . ' (' . count( $report[ $key ] ) . ')</strong></summary>';
			echo '<ul style="list-style:disc;margin-left:2em">';
			foreach ( $report[ $key ] as $line ) {
				echo '<li>' . esc_html( $line ) . '</li>';
			}
			echo '</ul></details>';
		}
	}

	/**
	 * Equipment list, one tab per type.
	 */
	private static function render_list() {
		echo '<h1 class="wp-heading-inline">' . esc_html__( 'Equipment', 'sharing-club' ) . '</h1> ';
		echo '<a class="page-title-action" href="' . esc_url( self::url( array( 'view' => 'import' ) ) ) . '">' . esc_html__( 'Import spreadsheet', 'sharing-club' ) . '</a><hr class="wp-header-end">';

		$result = get_transient( self::key( 'result' ) );
		if ( $result ) {
			delete_transient( self::key( 'result' ) );
			/* translators: 1: number added, 2: number updated, 3: number deleted. */
			$message = sprintf( __( 'Import finished: %1$d added, %2$d updated, %3$d deleted.', 'sharing-club' ), count( $result['created'] ), count( $result['updated'] ), count( $result['removed'] ) );
			echo '<div class="notice notice-' . ( $result['errors'] ? 'error' : 'success' ) . '"><p>' . esc_html( $message ) . '</p>';
			self::render_lists( $result, array( 'errors' => __( 'Could not be saved', 'sharing-club' ) ) );
			echo '</div>';
		}

		$names = array(
			'telescope' => __( 'Telescopes', 'sharing-club' ),
			'eyepiece'  => __( 'Eyepieces', 'sharing-club' ),
			'accessory' => __( 'Accessories', 'sharing-club' ),
		);
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- only chooses what to show.
		$type    = isset( $_GET['type'] ) ? sanitize_key( $_GET['type'] ) : '';
		$type    = isset( $names[ $type ] ) ? $type : 'telescope';
		$labels  = self::labels( $type );
		$orderby = isset( $_GET['orderby'] ) ? sanitize_key( $_GET['orderby'] ) : '';
		$orderby = isset( $labels[ $orderby ] ) ? $orderby : 'equipment_id';
		$desc    = isset( $_GET['order'] ) && 'desc' === $_GET['order'];
		// phpcs:enable

		$rows   = array();
		$counts = array_fill_keys( array_keys( $names ), 0 );
		foreach ( self::all() as $row ) {
			++$counts[ $row['type'] ];
			if ( $type === $row['type'] ) {
				$rows[] = $row;
			}
		}
		usort(
			$rows,
			static function ( $a, $b ) use ( $orderby, $desc ) {
				$x = (string) $a[ $orderby ];
				$y = (string) $b[ $orderby ];
				// Empty ones go last in both directions.
				if ( ( '' === $x ) !== ( '' === $y ) ) {
					return '' === $x ? 1 : -1;
				}
				$order = is_numeric( $x ) && is_numeric( $y ) ? (float) $x <=> (float) $y : strnatcasecmp( $x, $y );
				$order = $desc ? -$order : $order;
				return $order ? $order : strnatcasecmp( $a['equipment_id'], $b['equipment_id'] );
			}
		);

		echo '<nav class="nav-tab-wrapper">';
		foreach ( $names as $key => $name ) {
			printf(
				'<a class="nav-tab%1$s" href="%2$s">%3$s (%4$d)</a>',
				$key === $type ? ' nav-tab-active' : '',
				esc_url( self::url( array( 'type' => $key ) ) ),
				esc_html( $name ),
				(int) $counts[ $key ]
			);
		}
		echo '</nav><br>';

		if ( ! $rows ) {
			echo '<p>' . esc_html__( 'Nothing here yet. Click Import spreadsheet to add equipment.', 'sharing-club' ) . '</p>';
			return;
		}

		// Package Number => its first unit, to link to.
		$packages = array();
		foreach ( TAAS_Loan_Waitlist::packages() as $package ) {
			if ( '' !== $package['number'] ) {
				$packages[ $package['number'] ] = $package['units'][0];
			}
		}

		echo '<div style="overflow-x:auto"><table class="wp-list-table widefat striped"><thead><tr>';
		foreach ( $labels as $column => $label ) {
			$sorted = $column === $orderby;
			$link   = self::url(
				array(
					'type'    => $type,
					'orderby' => $column,
					'order'   => $sorted && ! $desc ? 'desc' : 'asc',
				)
			);
			$now    = $desc ? 'desc' : 'asc';
			printf(
				'<th scope="col" class="manage-column %1$s"%2$s><a href="%3$s"><span>%4$s</span><span class="sorting-indicators"><span class="sorting-indicator asc" aria-hidden="true"></span><span class="sorting-indicator desc" aria-hidden="true"></span></span></a></th>',
				esc_attr( $sorted ? 'sorted ' . $now : 'sortable desc' ),
				$sorted ? ' aria-sort="' . esc_attr( $desc ? 'descending' : 'ascending' ) . '"' : '',
				esc_url( $link ),
				esc_html( $label )
			);
		}
		echo '</tr></thead><tbody>';
		foreach ( $rows as $row ) {
			echo '<tr>';
			foreach ( array_keys( $labels ) as $column ) {
				echo '<td>' . esc_html( 'value' === $column ? self::money( $row['value'] ) : self::shown( $row[ $column ] ) );
				if ( 'package' === $column && isset( $packages[ $row['package'] ] ) ) {
					$unit = $packages[ $row['package'] ];
					echo ' &ndash; <a href="' . esc_url( (string) get_edit_post_link( $unit ) ) . '">' . esc_html( get_the_title( $unit ) ) . '</a>';
				}
				echo '</td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table></div>';
	}

	/* ------------------------------------------------------------------
	 * WP-CLI
	 * ------------------------------------------------------------------ */

	/**
	 * Import equipment from the Loan Program Master spreadsheet.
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
	 * : Delete equipment that is not in the spreadsheet.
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
		foreach ( array( 'created', 'updated', 'missing', 'removed' ) as $key ) {
			foreach ( $report[ $key ] as $line ) {
				WP_CLI::log( sprintf( '[%s] %s', $key, $line ) );
			}
		}
		foreach ( array_merge( $data['warnings'], $report['errors'] ) as $line ) {
			WP_CLI::warning( $line );
		}
		$summary = sprintf(
			'%d added, %d updated, %d unchanged, %d deleted, %d blank IDs skipped.',
			count( $report['created'] ),
			count( $report['updated'] ),
			count( $report['unchanged'] ),
			count( $report['removed'] ),
			count( $data['blank'] )
		);
		if ( $report['errors'] ) {
			WP_CLI::error( $summary );
		}
		WP_CLI::success( ( $dry_run ? 'Dry run: ' : '' ) . $summary );
	}
}

TAAS_Loan_Equipment::init();
