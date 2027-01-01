<?php
/**
 * Equipment database.
 *
 * One row for each telescope, eyepiece and accessory TAAS owns. Packages (what members
 * borrow) are separate; a Package Number says which one a piece of equipment is in.
 *
 * Admin page: TAAS Loan Program > Equipment
 *
 * @package TAAS_Loan_Program
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores, lists and edits equipment.
 */
class TAAS_Loan_Equipment {

	/** Admin page slug. */
	const PAGE = 'taas-equipment';

	/** Form action and nonce names. */
	const SAVE   = 'taas_equipment_save';
	const DELETE = 'taas_equipment_delete';

	/** Option with the version of the table on this site. */
	const DB_OPTION  = 'taas_loan_equipment_db';
	const DB_VERSION = '1';

	/**
	 * Register hooks.
	 */
	public static function init() {
		// Runs after an update too, not only on activation.
		add_action( 'init', array( __CLASS__, 'create_table' ) );
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ) );
		add_action( 'add_meta_boxes_shared_item', array( __CLASS__, 'add_box' ) );
		add_action( 'admin_post_' . self::SAVE, array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_' . self::DELETE, array( __CLASS__, 'handle_delete' ) );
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
	 * Names of everything in a package: the items on its inventory sheet, in the
	 * same order, or its equipment if it has no sheet.
	 *
	 * @param string $number Package Number.
	 * @return string[]
	 */
	private static function contents( $number ) {
		$items = TAAS_Loan_Inventory::get( trim( $number ) );
		if ( ! $items ) {
			return array_column( self::for_package( $number ), 'description' );
		}
		$equipment = self::all();
		$out       = array();
		foreach ( $items as $item ) {
			$name = $item['description'];
			if ( '' === $name && isset( $equipment[ $item['id'] ] ) ) {
				$name = $equipment[ $item['id'] ]['description'];
			}
			// Focal length or magnification, unless the description already says it.
			$detail = $item['detail'];
			if ( '' !== $name && '' !== $detail && false === stripos( str_replace( ' ', '', $name ), str_replace( ' ', '', $detail ) ) ) {
				$name .= ' (' . $detail . ')';
			}
			$out[] = $name;
		}
		return array_filter( $out, 'strlen' );
	}

	/**
	 * Print what's in a package on its website page. IDs, values and comments are left out.
	 *
	 * @param string $number Package Number.
	 */
	public static function render_item( $number ) {
		$names = self::contents( $number );
		if ( ! $names ) {
			return;
		}
		echo '<div class="taas-loan-equipment"><h2>' . esc_html__( 'In this package', 'sharing-club' ) . '</h2><ul>';
		foreach ( array_count_values( $names ) as $description => $count ) {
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
					echo '<td>';
					self::render_cell( $row, $column );
					echo '</td>';
				}
				echo '</tr>';
			}
			echo '</tbody></table>';
		}
		echo '<p class="description">' . esc_html__( 'Click an ID to edit it. To add equipment, or see all of it, go to', 'sharing-club' ) . ' <a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Equipment', 'sharing-club' ) . '</a></p>';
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
	 * Columns of a type, with the names shown on the Equipment page.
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
		if ( 'telescope' !== $type ) {
			unset( $labels['aperture_in'], $labels['aperture_mm'], $labels['focal_length'], $labels['focal_ratio'], $labels['focuser'] );
		}
		return $labels;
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
	 * Stop unless this form was sent by someone who can run the loan program.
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
	 * Show the Equipment page.
	 */
	public static function render_page() {
		if ( ! current_user_can( TAAS_Loan_Access::CAP ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only chooses what to show.
		$view = isset( $_GET['view'] ) ? sanitize_key( $_GET['view'] ) : '';
		echo '<div class="wrap">';
		if ( 'edit' === $view ) {
			self::render_edit();
		} else {
			self::render_list();
		}
		echo '</div>';
	}

	/**
	 * Names of the equipment types.
	 *
	 * @return array<string,string>
	 */
	private static function type_names() {
		return array(
			'telescope' => __( 'Telescopes', 'sharing-club' ),
			'eyepiece'  => __( 'Eyepieces', 'sharing-club' ),
			'accessory' => __( 'Accessories', 'sharing-club' ),
		);
	}

	/**
	 * Print one value of a list. The ID links to the edit form.
	 *
	 * @param array  $row    Equipment.
	 * @param string $column Column.
	 */
	private static function render_cell( array $row, $column ) {
		if ( 'equipment_id' === $column ) {
			echo '<a href="' . esc_url( self::edit_url( $row['equipment_id'] ) ) . '"><strong>' . esc_html( $row['equipment_id'] ) . '</strong></a>';
			return;
		}
		echo esc_html( 'value' === $column ? self::money( $row['value'] ) : self::shown( $row[ $column ] ) );
	}

	/* ------------------------------------------------------------------
	 * Editing
	 * ------------------------------------------------------------------ */

	/**
	 * Address of the edit form.
	 *
	 * @param string $id Equipment ID.
	 * @return string
	 */
	private static function edit_url( $id ) {
		return self::url(
			array(
				'view' => 'edit',
				'id'   => (string) $id,
			)
		);
	}

	/**
	 * Longest text each column can hold.
	 *
	 * @return array<string,int>
	 */
	private static function lengths() {
		return array(
			'equipment_id' => 20,
			'description'  => 255,
			'package'      => 100,
			'focuser'      => 50,
			'comment'      => 1000,
		);
	}

	/**
	 * The ID after the highest one of a type, e.g. TLS43 after TLS42.
	 *
	 * @param string $type Equipment type.
	 * @return string '' if there is nothing to go by.
	 */
	private static function next_id( $type ) {
		$ids = array_keys( wp_list_filter( self::all(), array( 'type' => $type ) ) );
		natcasesort( $ids );
		return preg_match( '/^(.*?)(\d+)$/', (string) end( $ids ), $parts ) ? $parts[1] . ( (int) $parts[2] + 1 ) : '';
	}

	/**
	 * Check what was typed in the form.
	 *
	 * @param string               $type  Equipment type.
	 * @param array<string,string> $typed Column => text.
	 * @return array{0:array,1:string[]} Row for the database, and what's wrong with it.
	 */
	private static function validate( $type, array $typed ) {
		$row      = array( 'type' => $type );
		$errors   = array();
		$labels   = self::labels( $type );
		$lengths  = self::lengths();
		$decimals = self::decimals();
		foreach ( $labels as $column => $label ) {
			$text = isset( $typed[ $column ] ) ? $typed[ $column ] : '';
			if ( isset( $decimals[ $column ] ) ) {
				$number         = str_replace( array( '$', ',', ' ' ), '', $text );
				$row[ $column ] = null;
				if ( '' === $number ) {
					continue;
				}
				if ( ! is_numeric( $number ) || (float) $number < 0 || (float) $number >= 1000000 ) {
					/* translators: %s: column name. */
					$errors[] = sprintf( __( '%s must be a number, or empty.', 'sharing-club' ), $label );
					continue;
				}
				$row[ $column ] = number_format( (float) $number, $decimals[ $column ], '.', '' );
				continue;
			}
			if ( mb_strlen( $text ) > $lengths[ $column ] ) {
				/* translators: 1: column name, 2: number of characters. */
				$errors[] = sprintf( __( '%1$s can be at most %2$d characters.', 'sharing-club' ), $label, $lengths[ $column ] );
			}
			$row[ $column ] = $text;
		}
		$row['equipment_id'] = strtoupper( $row['equipment_id'] );
		if ( ! preg_match( '/^[A-Z0-9][A-Z0-9._-]*$/', $row['equipment_id'] ) ) {
			$errors[] = __( 'Enter an ID made of letters and numbers, for example TLS1.', 'sharing-club' );
		}
		if ( '' === $row['description'] ) {
			$errors[] = __( 'Enter a description.', 'sharing-club' );
		}
		return array( $row, $errors );
	}

	/**
	 * Go to a page of this screen.
	 *
	 * @param string $url Address.
	 */
	private static function go( $url ) {
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Save the edit form.
	 */
	public static function handle_save() {
		self::check( self::SAVE );
		global $wpdb;
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked above.
		$original = isset( $_POST['original'] ) ? sanitize_text_field( wp_unslash( $_POST['original'] ) ) : '';
		$type     = isset( $_POST['type'] ) ? sanitize_key( $_POST['type'] ) : '';
		$typed    = isset( $_POST['equipment'] ) ? array_map( 'sanitize_text_field', wp_unslash( (array) $_POST['equipment'] ) ) : array();
		// phpcs:enable
		$all = self::all();
		if ( '' !== $original ? ! isset( $all[ $original ] ) : ! isset( self::type_names()[ $type ] ) ) {
			self::go( self::url( array( 'done' => 'gone' ) ) );
		}
		if ( '' !== $original ) {
			// Inventory sheets go by the ID, so it stays the same.
			$type                  = $all[ $original ]['type'];
			$typed['equipment_id'] = $original;
		}

		list( $row, $errors ) = self::validate( $type, $typed );
		$id                   = $row['equipment_id'];
		if ( '' === $original && isset( $all[ $id ] ) ) {
			/* translators: 1: equipment ID, 2: its description. */
			$errors[] = sprintf( __( '%1$s is already used for "%2$s".', 'sharing-club' ), $id, $all[ $id ]['description'] );
		}
		if ( ! $errors ) {
			$saved = true;
			if ( '' === $original ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$saved = $wpdb->insert( self::table(), $row );
			} elseif ( array_diff_assoc( array_map( 'strval', $row ), array_map( 'strval', $all[ $id ] ) ) ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$saved = false !== $wpdb->update( self::table(), $row, array( 'equipment_id' => $id ) );
			}
			if ( ! $saved ) {
				$errors[] = __( 'Could not save. Please try again.', 'sharing-club' );
			}
		}
		if ( $errors ) {
			// Show the form again with what was typed.
			set_transient( self::key( 'form' ), compact( 'original', 'typed', 'errors' ), 5 * MINUTE_IN_SECONDS );
			self::go(
				'' !== $original ? self::edit_url( $original ) : self::url(
					array(
						'view' => 'edit',
						'type' => $type,
					)
				)
			);
		}
		self::go(
			self::url(
				array(
					'type' => $type,
					'done' => 'saved',
					'id'   => $id,
				)
			)
		);
	}

	/**
	 * Delete one piece of equipment.
	 */
	public static function handle_delete() {
		self::check( self::DELETE );
		global $wpdb;
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above.
		$id  = isset( $_POST['original'] ) ? sanitize_text_field( wp_unslash( $_POST['original'] ) ) : '';
		$all = self::all();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( ! isset( $all[ $id ] ) || ! $wpdb->delete( self::table(), array( 'equipment_id' => $id ) ) ) {
			self::go( self::url( array( 'done' => 'gone' ) ) );
		}
		self::go(
			self::url(
				array(
					'type' => $all[ $id ]['type'],
					'done' => 'deleted',
					'id'   => $id,
				)
			)
		);
	}

	/**
	 * Form to add or change one piece of equipment.
	 */
	private static function render_edit() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- only chooses what to show.
		$id   = isset( $_GET['id'] ) ? sanitize_text_field( wp_unslash( $_GET['id'] ) ) : '';
		$type = isset( $_GET['type'] ) ? sanitize_key( $_GET['type'] ) : '';
		// phpcs:enable
		$names = self::type_names();
		$all   = self::all();
		if ( '' !== $id && ! isset( $all[ $id ] ) ) {
			echo '<h1>' . esc_html__( 'Equipment', 'sharing-club' ) . '</h1><p>' . esc_html__( 'This equipment is no longer in the list.', 'sharing-club' ) . '</p>';
			echo '<p><a href="' . esc_url( self::url() ) . '">&larr; ' . esc_html__( 'Back to Equipment', 'sharing-club' ) . '</a></p>';
			return;
		}
		$type = '' !== $id ? $all[ $id ]['type'] : $type;
		$type = isset( $names[ $type ] ) ? $type : 'telescope';
		if ( '' !== $id ) {
			$values = array_map(
				static function ( $value ) {
					return null === $value || '' === $value ? '' : self::shown( $value );
				},
				array_diff_key( $all[ $id ], self::lengths() )
			) + $all[ $id ];
			/* translators: %s: equipment ID. */
			$title = sprintf( __( 'Edit %s', 'sharing-club' ), $id );
		} else {
			$values = array( 'equipment_id' => self::next_id( $type ) );
			$titles = array(
				'telescope' => __( 'Add telescope', 'sharing-club' ),
				'eyepiece'  => __( 'Add eyepiece', 'sharing-club' ),
				'accessory' => __( 'Add accessory', 'sharing-club' ),
			);
			$title  = $titles[ $type ];
		}

		echo '<h1>' . esc_html( $title ) . '</h1>';
		$form = get_transient( self::key( 'form' ) );
		if ( $form ) {
			delete_transient( self::key( 'form' ) );
			if ( $form['original'] === $id ) {
				$values = $form['typed'] + $values;
				echo '<div class="notice notice-error"><p>' . implode( '<br>', array_map( 'esc_html', $form['errors'] ) ) . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped with esc_html.
			}
		}
		echo '<p><a href="' . esc_url( self::url( array( 'type' => $type ) ) ) . '">&larr; ' . esc_html__( 'Back to Equipment', 'sharing-club' ) . '</a></p>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::SAVE ) . '"><input type="hidden" name="original" value="' . esc_attr( $id ) . '"><input type="hidden" name="type" value="' . esc_attr( $type ) . '">';
		wp_nonce_field( self::SAVE );
		echo '<table class="form-table" role="presentation">';
		$lengths = self::lengths();
		$notes   = array(
			'equipment_id' => '' !== $id ? __( 'The ID can\'t be changed. To use another one, add the equipment again and delete this one.', 'sharing-club' ) : '',
			'package'      => __( 'A Package Number puts it in that package. Anything else is where it\'s kept.', 'sharing-club' ),
		);
		foreach ( self::labels( $type ) as $column => $label ) {
			$value = isset( $values[ $column ] ) ? (string) $values[ $column ] : '';
			$field = 'taas-equipment-' . $column;
			echo '<tr><th scope="row"><label for="' . esc_attr( $field ) . '">' . esc_html( $label ) . '</label></th><td>';
			printf(
				'<input type="text" id="%1$s" name="equipment[%2$s]" value="%3$s" class="%4$s"%5$s%6$s%7$s%8$s>',
				esc_attr( $field ),
				esc_attr( $column ),
				esc_attr( $value ),
				in_array( $column, array( 'description', 'comment' ), true ) ? 'large-text' : 'regular-text',
				isset( $lengths[ $column ] ) ? ' maxlength="' . (int) $lengths[ $column ] . '"' : ' inputmode="decimal"',
				in_array( $column, array( 'equipment_id', 'description' ), true ) ? ' required' : '',
				'equipment_id' === $column && '' !== $id ? ' readonly' : '',
				empty( $notes[ $column ] ) ? '' : ' aria-describedby="' . esc_attr( $field ) . '-note"'
			);
			if ( ! empty( $notes[ $column ] ) ) {
				echo '<p class="description" id="' . esc_attr( $field ) . '-note">' . esc_html( $notes[ $column ] ) . '</p>';
			}
			echo '</td></tr>';
		}
		echo '</table>';
		submit_button( __( 'Save', 'sharing-club' ) );
		echo '</form>';

		if ( '' !== $id ) {
			/* translators: %s: equipment ID. */
			$confirm = sprintf( __( 'Delete %s? This can\'t be undone.', 'sharing-club' ), $id );
			echo '<hr><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" onsubmit="return confirm(' . esc_attr( wp_json_encode( $confirm ) ) . ')">';
			echo '<input type="hidden" name="action" value="' . esc_attr( self::DELETE ) . '"><input type="hidden" name="original" value="' . esc_attr( $id ) . '">';
			wp_nonce_field( self::DELETE );
			echo '<p>' . esc_html__( 'Inventory sheets that list it are not changed.', 'sharing-club' ) . '</p>';
			submit_button( __( 'Delete', 'sharing-club' ), 'delete', 'submit', false );
			echo '</form>';
		}
	}

	/**
	 * Say what happened after saving or deleting.
	 */
	private static function render_done() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- only shows a message.
		$done = isset( $_GET['done'] ) ? sanitize_key( $_GET['done'] ) : '';
		$id   = isset( $_GET['id'] ) ? sanitize_text_field( wp_unslash( $_GET['id'] ) ) : '';
		// phpcs:enable
		$messages = array(
			/* translators: %s: equipment ID. */
			'saved'   => sprintf( __( '%s saved.', 'sharing-club' ), $id ),
			/* translators: %s: equipment ID. */
			'deleted' => sprintf( __( '%s deleted.', 'sharing-club' ), $id ),
			'gone'    => __( 'That equipment is no longer in the list, so nothing was changed.', 'sharing-club' ),
		);
		if ( isset( $messages[ $done ] ) ) {
			echo '<div class="notice notice-' . ( 'gone' === $done ? 'error' : 'success' ) . ' is-dismissible"><p>' . esc_html( $messages[ $done ] ) . '</p></div>';
		}
	}

	/**
	 * Equipment list, one tab per type.
	 */
	private static function render_list() {
		$names = self::type_names();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only chooses what to show.
		$type = isset( $_GET['type'] ) ? sanitize_key( $_GET['type'] ) : '';
		$type = isset( $names[ $type ] ) ? $type : 'telescope';
		$add  = self::url(
			array(
				'view' => 'edit',
				'type' => $type,
			)
		);
		echo '<h1 class="wp-heading-inline">' . esc_html__( 'Equipment', 'sharing-club' ) . '</h1> ';
		echo '<a class="page-title-action" href="' . esc_url( $add ) . '">' . esc_html__( 'Add equipment', 'sharing-club' ) . '</a> ';
		echo '<hr class="wp-header-end">';
		self::render_done();

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- only chooses what to show.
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
			echo '<p>' . esc_html__( 'Nothing here yet. Click Add equipment to add some.', 'sharing-club' ) . '</p>';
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
				echo '<td>';
				self::render_cell( $row, $column );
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
}

TAAS_Loan_Equipment::init();
