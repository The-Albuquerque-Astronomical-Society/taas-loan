<?php
/**
 * Telescope details: the Type, Size and Tracking of each telescope package.
 *
 * Filled from the Package tab of the Loan Program Master spreadsheet, or by hand on
 * the edit screen. Units with the same Package Number share their details.
 *
 * Admin page: TAAS Loan Program > Telescope Numbers
 * WP-CLI:     wp taas-loan import-telescopes <file> [--dry-run]
 *
 * @package TAAS_Loan_Program
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores, imports and counts telescope details.
 */
class TAAS_Loan_Telescopes {

	/** Admin page slug. */
	const PAGE = 'taas-telescope-numbers';

	/** Form action and nonce names. */
	const UPLOAD = 'taas_telescopes_upload';
	const IMPORT = 'taas_telescopes_import';

	/** Form field and nonce name on the edit screen. */
	const FIELD = 'taas_telescope';

	/** Detail => post meta key. */
	const META = array(
		'type'     => '_taas_telescope_type',
		'size'     => '_taas_telescope_size',
		'tracking' => '_taas_telescope_tracking',
	);

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ) );
		add_action( 'add_meta_boxes_shared_item', array( __CLASS__, 'add_box' ) );
		// After the Package Number (10), which decides the units that share these details.
		add_action( 'save_post_shared_item', array( __CLASS__, 'save' ), 20 );
		add_action( 'admin_post_' . self::UPLOAD, array( __CLASS__, 'handle_upload' ) );
		add_action( 'admin_post_' . self::IMPORT, array( __CLASS__, 'handle_import' ) );

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			WP_CLI::add_command( 'taas-loan import-telescopes', array( __CLASS__, 'cli' ) );
		}
	}

	/* ------------------------------------------------------------------
	 * Details
	 * ------------------------------------------------------------------ */

	/**
	 * Telescope types, in the order of the spreadsheet's Numbers tab.
	 *
	 * @return array<string,string> Code in the spreadsheet => name.
	 */
	public static function types() {
		return array(
			'D'  => __( 'Dobsonian', 'sharing-club' ),
			'R'  => __( 'Refractor', 'sharing-club' ),
			'S'  => __( 'SCT', 'sharing-club' ),
			'B'  => __( 'Binoculars', 'sharing-club' ),
			'M'  => __( 'Cat/Mak', 'sharing-club' ),
			'N'  => __( 'Newtonian', 'sharing-club' ),
			'SS' => __( 'Smart Scope', 'sharing-club' ),
			'SP' => __( 'Special', 'sharing-club' ),
		);
	}

	/**
	 * Kinds of tracking.
	 *
	 * @return array<string,string> Name in the spreadsheet => name.
	 */
	public static function trackings() {
		return array(
			'Manual'  => __( 'Manual', 'sharing-club' ),
			'Push-To' => __( 'Push-To', 'sharing-club' ),
			'Go-To'   => __( 'Go-To', 'sharing-club' ),
		);
	}

	/**
	 * A package's details.
	 *
	 * @param int $post_id Unit.
	 * @return array{type:string,size:string,tracking:string} Empty strings when not set.
	 */
	public static function get( $post_id ) {
		$out = array();
		foreach ( self::META as $detail => $key ) {
			$out[ $detail ] = (string) get_post_meta( $post_id, $key, true );
		}
		return $out;
	}

	/**
	 * Details of a package with several units: those of the first unit that has a type.
	 *
	 * @param int[] $units Units.
	 * @return array{type:string,size:string,tracking:string}
	 */
	private static function of_units( array $units ) {
		foreach ( $units as $unit ) {
			$details = self::get( $unit );
			if ( '' !== $details['type'] ) {
				return $details;
			}
		}
		return array_fill_keys( array_keys( self::META ), '' );
	}

	/**
	 * Save a package's details.
	 *
	 * @param int   $post_id Unit.
	 * @param array $details Type, size and tracking.
	 */
	private static function set( $post_id, array $details ) {
		foreach ( self::META as $detail => $key ) {
			if ( '' === $details[ $detail ] ) {
				delete_post_meta( $post_id, $key );
			} else {
				update_post_meta( $post_id, $key, $details[ $detail ] );
			}
		}
	}

	/**
	 * A size with its unit. The spreadsheet has only the number: apertures up to
	 * 25 are inches, and bigger ones are millimeters.
	 *
	 * @param string $size Size.
	 * @return string
	 */
	public static function shown_size( $size ) {
		if ( '' === $size ) {
			return '';
		}
		return (float) $size <= 25 ? $size . '"' : $size . 'mm';
	}

	/**
	 * Details in one line, e.g. "Dobsonian, 8", Manual".
	 *
	 * @param array $details Type, size and tracking.
	 * @return string
	 */
	private static function summary( array $details ) {
		$types     = self::types();
		$trackings = self::trackings();
		$parts     = array(
			isset( $types[ $details['type'] ] ) ? $types[ $details['type'] ] : '',
			self::shown_size( $details['size'] ),
			isset( $trackings[ $details['tracking'] ] ) ? $trackings[ $details['tracking'] ] : '',
		);
		$parts     = array_filter( $parts, 'strlen' );
		return $parts ? implode( ', ', $parts ) : '—';
	}

	/**
	 * A typed or imported size as a plain number.
	 *
	 * @param string $text Text, e.g. '8', '8"' or '102 mm'.
	 * @return string|null '' if empty, null if it isn't a size.
	 */
	private static function clean_size( $text ) {
		$text = trim( $text );
		if ( '' === $text ) {
			return '';
		}
		if ( ! preg_match( '/^(\d{1,4}(?:\.\d{1,2})?)\s*(?:"|”|″|in|mm)?$/iu', $text, $match ) || (float) $match[1] <= 0 ) {
			return null;
		}
		return (string) (float) $match[1];
	}

	/**
	 * Print the details on a package's website page.
	 *
	 * @param int $post_id Unit.
	 */
	public static function render_item( $post_id ) {
		$details = self::get( $post_id );
		if ( '' === $details['type'] ) {
			return;
		}
		$types     = self::types();
		$trackings = self::trackings();
		$lines     = array(
			__( 'Type', 'sharing-club' )     => isset( $types[ $details['type'] ] ) ? $types[ $details['type'] ] : '',
			__( 'Size', 'sharing-club' )     => self::shown_size( $details['size'] ),
			__( 'Tracking', 'sharing-club' ) => isset( $trackings[ $details['tracking'] ] ) ? $trackings[ $details['tracking'] ] : '',
		);
		echo '<ul class="taas-loan-telescope">';
		foreach ( array_filter( $lines, 'strlen' ) as $label => $value ) {
			echo '<li><strong>' . esc_html( $label ) . ':</strong> ' . esc_html( $value ) . '</li>';
		}
		echo '</ul>';
	}

	/* ------------------------------------------------------------------
	 * Edit screen
	 * ------------------------------------------------------------------ */

	/**
	 * Add the box to the edit screen.
	 */
	public static function add_box() {
		add_meta_box( 'taas-telescope', __( 'Telescope', 'sharing-club' ), array( __CLASS__, 'render_box' ), 'shared_item', 'side', 'high' );
	}

	/**
	 * Print the box.
	 *
	 * @param WP_Post $post Package.
	 */
	public static function render_box( $post ) {
		$details = self::get( $post->ID );
		wp_nonce_field( self::FIELD, self::FIELD . '_nonce' );
		self::render_select( 'type', __( 'Type', 'sharing-club' ), self::types(), $details['type'] );
		printf(
			'<p><label>%1$s<br><input type="text" class="widefat" name="%2$s[size]" value="%3$s"></label></p>',
			esc_html__( 'Size', 'sharing-club' ),
			esc_attr( self::FIELD ),
			esc_attr( self::shown_size( $details['size'] ) )
		);
		self::render_select( 'tracking', __( 'Tracking', 'sharing-club' ), self::trackings(), $details['tracking'] );
		echo '<p class="description">' . esc_html__( 'Size is the aperture: up to 25 is inches, more is mm. Leave Type empty if this is not a telescope. Units with the same Package Number share these. Importing the spreadsheet replaces them.', 'sharing-club' ) . '</p>';
	}

	/**
	 * Print a dropdown of the box.
	 *
	 * @param string               $detail  Detail.
	 * @param string               $label   Label.
	 * @param array<string,string> $options Value => name.
	 * @param string               $current Chosen value.
	 */
	private static function render_select( $detail, $label, array $options, $current ) {
		echo '<p><label>' . esc_html( $label ) . '<br><select class="widefat" name="' . esc_attr( self::FIELD . '[' . $detail . ']' ) . '"><option value="">—</option>';
		foreach ( $options as $value => $name ) {
			echo '<option value="' . esc_attr( $value ) . '"' . selected( $current, $value, false ) . '>' . esc_html( $name ) . '</option>';
		}
		echo '</select></label></p>';
	}

	/**
	 * Save the box, for every unit of the package.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function save( $post_id ) {
		if (
			! isset( $_POST[ self::FIELD ], $_POST[ self::FIELD . '_nonce' ] )
			|| ! is_array( $_POST[ self::FIELD ] )
			|| ! wp_verify_nonce( sanitize_key( $_POST[ self::FIELD . '_nonce' ] ), self::FIELD )
			|| ! current_user_can( 'edit_shared_item', $post_id )
			|| wp_is_post_autosave( $post_id )
			|| wp_is_post_revision( $post_id )
		) {
			return;
		}
		$posted  = array_map( 'sanitize_text_field', wp_unslash( $_POST[ self::FIELD ] ) );
		$posted += array_fill_keys( array_keys( self::META ), '' );
		$old     = self::get( $post_id );
		$size    = self::clean_size( $posted['size'] );
		$new     = array(
			'type'     => isset( self::types()[ $posted['type'] ] ) ? $posted['type'] : '',
			// Something that isn't a size leaves it as it was.
			'size'     => null === $size ? $old['size'] : $size,
			'tracking' => isset( self::trackings()[ $posted['tracking'] ] ) ? $posted['tracking'] : '',
		);
		$number  = trim( TAAS_Loan_Package::get( $post_id ) );
		$all     = self::units();
		$units   = '' !== $number && isset( $all[ $number ] ) ? $all[ $number ] : array( $post_id );
		if ( $new === $old ) {
			// A unit just added to a package gets the package's details.
			if ( '' === implode( '', $new ) ) {
				self::set( $post_id, self::of_units( $units ) );
			}
			return;
		}
		foreach ( array_unique( array_merge( array( $post_id ), $units ) ) as $unit ) {
			self::set( $unit, $new );
		}
	}

	/* ------------------------------------------------------------------
	 * Importing
	 * ------------------------------------------------------------------ */

	/**
	 * Units of every numbered package.
	 *
	 * @return array<string,int[]> Package Number => post IDs.
	 */
	private static function units() {
		$out = array();
		foreach ( TAAS_Loan_Waitlist::packages() as $package ) {
			$number = trim( $package['number'] );
			if ( '' !== $number ) {
				$out[ $number ] = array_merge( isset( $out[ $number ] ) ? $out[ $number ] : array(), $package['units'] );
			}
		}
		return $out;
	}

	/**
	 * Telescopes on the Package tab. Borrowers and the other columns are ignored.
	 *
	 * @param string $path Path of the .xlsx file.
	 * @return array|WP_Error 'rows' and 'warnings'.
	 */
	public static function read( $path ) {
		$tabs = TAAS_Loan_Equipment::read_tabs( $path, array( 'packages' => 'Package' ) );
		if ( is_wp_error( $tabs ) ) {
			return $tabs;
		}
		$rows    = $tabs['packages'];
		$found   = array_change_key_case( array_flip( array_filter( (array) array_shift( $rows ), 'strlen' ) ) );
		$letters = array();
		foreach ( array( 'Package', 'Name', 'Type', 'Size', 'Tracking' ) as $heading ) {
			if ( ! isset( $found[ strtolower( $heading ) ] ) ) {
				/* translators: 1: spreadsheet tab name, 2: column heading. */
				return new WP_Error( 'taas_telescopes_column', sprintf( __( 'The "%1$s" tab has no "%2$s" column. The headings must be in the first row.', 'sharing-club' ), 'Package', $heading ) );
			}
			$letters[ strtolower( $heading ) ] = $found[ strtolower( $heading ) ];
		}

		$out = array(
			'rows'     => array(),
			'warnings' => array(),
		);
		foreach ( $rows as $cells ) {
			$row = array();
			foreach ( $letters as $column => $letter ) {
				$row[ $column ] = isset( $cells[ $letter ] ) ? sanitize_text_field( $cells[ $letter ] ) : '';
			}
			// Eyepieces, accessories, totals and empty packages have none of these.
			if ( '' === $row['package'] || '' === $row['type'] . $row['size'] . $row['tracking'] ) {
				continue;
			}
			/* translators: 1: package number, 2: package name. */
			$label = sprintf( __( 'Package %1$s, %2$s', 'sharing-club' ), $row['package'], $row['name'] );
			$type  = strtoupper( $row['type'] );
			if ( ! isset( self::types()[ $type ] ) ) {
				/* translators: 1: package, 2: the text found, 3: the codes allowed. */
				$out['warnings'][] = sprintf( __( '%1$s: left out, because the Type "%2$s" is not one of %3$s.', 'sharing-club' ), $label, $row['type'], implode( ', ', array_keys( self::types() ) ) );
				continue;
			}
			if ( isset( $out['rows'][ $row['package'] ] ) ) {
				/* translators: %s: package. */
				$out['warnings'][] = sprintf( __( '%s: this package number is in the spreadsheet more than once. Only the first one is used.', 'sharing-club' ), $label );
				continue;
			}
			$size = self::clean_size( $row['size'] );
			if ( null === $size ) {
				/* translators: 1: package, 2: the text found. */
				$out['warnings'][] = sprintf( __( '%1$s: the Size "%2$s" is not a number, so it is left empty.', 'sharing-club' ), $label, $row['size'] );
			}
			$tracking = '';
			foreach ( array_keys( self::trackings() ) as $name ) {
				if ( preg_replace( '/[^a-z]/', '', strtolower( $row['tracking'] ) ) === preg_replace( '/[^a-z]/', '', strtolower( $name ) ) ) {
					$tracking = $name;
				}
			}
			if ( '' === $tracking && '' !== $row['tracking'] ) {
				/* translators: 1: package, 2: the text found, 3: the names allowed. */
				$out['warnings'][] = sprintf( __( '%1$s: the Tracking "%2$s" is not one of %3$s, so it is left empty.', 'sharing-club' ), $label, $row['tracking'], implode( ', ', array_keys( self::trackings() ) ) );
			}
			$out['rows'][ $row['package'] ] = array(
				'label'    => $label,
				'type'     => $type,
				'size'     => (string) $size,
				'tracking' => $tracking,
			);
		}
		if ( ! $out['rows'] ) {
			return new WP_Error( 'taas_telescopes_empty', __( 'No telescopes were found on the Package tab.', 'sharing-club' ) );
		}
		return $out;
	}

	/**
	 * Save the spreadsheet's details on the packages with the same number.
	 *
	 * @param array $rows    Rows from read().
	 * @param bool  $dry_run Only report what would happen.
	 * @return array<string,string[]> Report.
	 */
	public static function import( array $rows, $dry_run = false ) {
		$report = array(
			'updated'   => array(),
			'unchanged' => array(),
			'notfound'  => array(),
			'missing'   => array(),
		);
		$units  = self::units();
		foreach ( $rows as $number => $row ) {
			$new  = array_intersect_key( $row, self::META );
			$line = $row['label'] . ': ' . self::summary( $new );
			if ( ! isset( $units[ $number ] ) ) {
				$report['notfound'][] = $line;
				continue;
			}
			$before = array();
			foreach ( $units[ $number ] as $unit ) {
				$old = self::get( $unit );
				if ( $old === $new ) {
					continue;
				}
				$before[] = self::summary( $old );
				if ( ! $dry_run ) {
					self::set( $unit, $new );
				}
			}
			if ( ! $before ) {
				$report['unchanged'][] = $line;
				continue;
			}
			$before = array_diff( array_unique( $before ), array( '—' ) );
			/* translators: %s: the details before the import. */
			$report['updated'][] = $line . ( $before ? ' ' . sprintf( __( '(was: %s)', 'sharing-club' ), implode( ' / ', $before ) ) : '' );
		}
		foreach ( array_diff_key( $units, $rows ) as $number => $ids ) {
			$old = self::of_units( $ids );
			if ( '' !== $old['type'] ) {
				/* translators: 1: package number, 2: package name. */
				$report['missing'][] = sprintf( __( 'Package %1$s, %2$s', 'sharing-club' ), $number, get_post_field( 'post_title', $ids[0], 'raw' ) ) . ': ' . self::summary( $old );
			}
		}
		return $report;
	}

	/* ------------------------------------------------------------------
	 * Numbers
	 * ------------------------------------------------------------------ */

	/**
	 * Count telescope packages. Several units with one Package Number are one package.
	 *
	 * @return array{total:array,types:array,trackings:array} Each count has 'all', 'in', 'out' and 'other'.
	 */
	public static function numbers() {
		$none     = array(
			'all'   => 0,
			'in'    => 0,
			'out'   => 0,
			'other' => 0,
		);
		$out      = array(
			'total'     => $none,
			'types'     => array(),
			'trackings' => array(),
		);
		$statuses = TAAS_Loan_Shortcodes::statuses();
		foreach ( TAAS_Loan_Waitlist::packages() as $package ) {
			// Drafts and private packages aren't on the website, so they aren't counted.
			$units = array_filter(
				$package['units'],
				static function ( $id ) {
					return 'publish' === get_post_status( $id );
				}
			);
			if ( ! $units ) {
				continue;
			}
			$first   = reset( $units );
			$details = self::of_units( $units );
			if ( ! isset( self::types()[ $details['type'] ] ) ) {
				continue;
			}
			// Available if any unit is; otherwise on loan if any unit is.
			$found = array();
			foreach ( $units as $unit ) {
				$found[] = isset( $statuses[ $unit ] ) ? $statuses[ $unit ] : 'in';
			}
			$status = 'other';
			foreach ( array( 'out', 'in' ) as $try ) {
				$status = in_array( $try, $found, true ) ? $try : $status;
			}

			$size = self::shown_size( $details['size'] );
			// The Numbers tab lists solar telescopes apart from the other refractors.
			if ( 'R' === $details['type'] && false !== stripos( get_post_field( 'post_title', $first, 'raw' ), 'solar' ) ) {
				/* translators: %s: size, e.g. 60mm. */
				$size = trim( sprintf( __( 'Solar %s', 'sharing-club' ), $size ) );
			}
			if ( ! isset( $out['types'][ $details['type'] ][ $size ] ) ) {
				$out['types'][ $details['type'] ][ $size ] = $none;
			}
			if ( ! isset( $out['trackings'][ $details['tracking'] ] ) ) {
				$out['trackings'][ $details['tracking'] ] = $none;
			}
			foreach ( array( 'all', $status ) as $key ) {
				++$out['total'][ $key ];
				++$out['types'][ $details['type'] ][ $size ][ $key ];
				++$out['trackings'][ $details['tracking'] ][ $key ];
			}
		}

		$out['types'] = array_merge( array_intersect_key( self::types(), $out['types'] ), $out['types'] );
		foreach ( $out['types'] as &$sizes ) {
			uksort( $sizes, 'strnatcasecmp' );
		}
		unset( $sizes );
		$out['trackings'] = array_merge( array_intersect_key( self::trackings(), $out['trackings'] ), $out['trackings'] );
		return $out;
	}

	/* ------------------------------------------------------------------
	 * Admin page
	 * ------------------------------------------------------------------ */

	/**
	 * Add TAAS Loan Program > Telescope Numbers.
	 */
	public static function add_menu() {
		add_submenu_page(
			'edit.php?post_type=shared_item',
			__( 'Telescope Numbers', 'sharing-club' ),
			__( 'Telescope Numbers', 'sharing-club' ),
			TAAS_Loan_Access::CAP,
			self::PAGE,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Address of the Telescope Numbers page.
	 *
	 * @param array $args Extra query arguments.
	 * @return string
	 */
	private static function url( array $args = array() ) {
		return add_query_arg( array_map( 'rawurlencode', $args ), admin_url( 'edit.php?post_type=shared_item&page=' . self::PAGE ) );
	}

	/**
	 * Where a user's preview or result is kept between pages.
	 *
	 * @param string $what 'preview' or 'result'.
	 * @return string
	 */
	private static function key( $what ) {
		return 'taas_telescopes_' . $what . '_' . get_current_user_id();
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
		delete_transient( self::key( 'preview' ) );
		set_transient( self::key( 'result' ), self::import( $data['rows'] ), HOUR_IN_SECONDS );
		wp_safe_redirect( self::url() );
		exit;
	}

	/**
	 * Show the Telescope Numbers page.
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
			self::render_numbers();
		}
		echo '</div>';
	}

	/**
	 * Upload form and preview.
	 */
	private static function render_import() {
		echo '<h1>' . esc_html__( 'Import telescope details', 'sharing-club' ) . '</h1>';
		echo '<p><a href="' . esc_url( self::url() ) . '">&larr; ' . esc_html__( 'Back to Telescope Numbers', 'sharing-club' ) . '</a></p>';

		$data = get_transient( self::key( 'preview' ) );
		if ( ! empty( $data['error'] ) ) {
			delete_transient( self::key( 'preview' ) );
			echo '<div class="notice notice-error"><p>' . esc_html( $data['error'] ) . '</p></div>';
		}

		echo '<p>' . esc_html__( 'Choose the Loan Program Master spreadsheet (.xlsx). Only the Type, Size and Tracking columns of the Package tab are used, and the file is not kept on the website. They are added to the packages with the same Package Number. You see a preview before anything changes.', 'sharing-club' ) . '</p>';
		TAAS_Loan_Equipment::render_upload( self::UPLOAD );

		if ( empty( $data['rows'] ) ) {
			return;
		}

		$report = self::import( $data['rows'], true );
		echo '<h2>' . esc_html__( 'Preview', 'sharing-club' ) . '</h2>';
		TAAS_Loan_Equipment::render_lists(
			array( 'check' => $data['warnings'] ) + $report,
			array(
				'check'     => __( 'Please check', 'sharing-club' ),
				'updated'   => __( 'Will be updated', 'sharing-club' ),
				'notfound'  => __( 'Skipped, because no package on the website has this number', 'sharing-club' ),
				'missing'   => __( 'Not in the spreadsheet, so left as they are', 'sharing-club' ),
				'unchanged' => __( 'Already up to date', 'sharing-club' ),
			)
		);
		if ( ! $report['updated'] ) {
			echo '<p><strong>' . esc_html__( 'Nothing to import.', 'sharing-club' ) . '</strong></p>';
			return;
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::IMPORT ) . '">';
		wp_nonce_field( self::IMPORT );
		submit_button( __( 'Import', 'sharing-club' ) );
		echo '</form>';
	}

	/**
	 * The numbers.
	 */
	private static function render_numbers() {
		echo '<h1 class="wp-heading-inline">' . esc_html__( 'Telescope Numbers', 'sharing-club' ) . '</h1> ';
		echo '<a class="page-title-action" href="' . esc_url( self::url( array( 'view' => 'import' ) ) ) . '">' . esc_html__( 'Import spreadsheet', 'sharing-club' ) . '</a><hr class="wp-header-end">';

		$result = get_transient( self::key( 'result' ) );
		if ( $result ) {
			delete_transient( self::key( 'result' ) );
			/* translators: %d: number of packages updated. */
			echo '<div class="notice notice-success"><p>' . esc_html( sprintf( _n( 'Import finished: %d package updated.', 'Import finished: %d packages updated.', count( $result['updated'] ), 'sharing-club' ), count( $result['updated'] ) ) ) . '</p></div>';
		}

		$numbers = self::numbers();
		$total   = $numbers['total'];
		if ( ! $total['all'] ) {
			echo '<p>' . esc_html__( 'No package has a telescope type yet. Click Import spreadsheet, or pick a Type on a package\'s edit screen.', 'sharing-club' ) . '</p>';
			return;
		}

		echo '<p>' . esc_html__( 'Counts each package once, however many units it has. Available and on loan are as of now.', 'sharing-club' ) . '</p>';

		echo '<h2>' . esc_html__( 'By type and size', 'sharing-club' ) . '</h2>';
		self::render_head( array( __( 'Type', 'sharing-club' ), __( 'Size', 'sharing-club' ) ) );
		foreach ( $numbers['types'] as $type => $sizes ) {
			$first = true;
			foreach ( $sizes as $size => $count ) {
				echo '<tr>';
				if ( $first ) {
					echo '<th scope="rowgroup" rowspan="' . count( $sizes ) . '">' . esc_html( self::types()[ $type ] ) . '</th>';
				}
				echo '<td>' . esc_html( '' !== (string) $size ? $size : '—' ) . '</td>';
				self::render_counts( $count, $total['all'] );
				echo '</tr>';
				$first = false;
			}
		}
		echo '</tbody><tfoot><tr><th scope="row" colspan="2">' . esc_html__( 'Total', 'sharing-club' ) . '</th>';
		self::render_counts( $total, $total['all'] );
		echo '</tr></tfoot></table>';

		echo '<h2>' . esc_html__( 'By tracking', 'sharing-club' ) . '</h2>';
		self::render_head( array( __( 'Tracking', 'sharing-club' ) ) );
		foreach ( $numbers['trackings'] as $tracking => $count ) {
			$names = self::trackings();
			echo '<tr><th scope="row">' . esc_html( isset( $names[ $tracking ] ) ? $names[ $tracking ] : __( 'Not set', 'sharing-club' ) ) . '</th>';
			self::render_counts( $count, $total['all'] );
			echo '</tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * Start a table of counts.
	 *
	 * @param string[] $labels First column headings.
	 */
	private static function render_head( array $labels ) {
		$labels = array_merge(
			$labels,
			array(
				__( 'Packages', 'sharing-club' ),
				__( 'Share', 'sharing-club' ),
				__( 'Available', 'sharing-club' ),
				__( 'On loan', 'sharing-club' ),
				__( 'Requested, on hold or in repair', 'sharing-club' ),
			)
		);
		echo '<table class="widefat" style="max-width:800px"><thead><tr>';
		foreach ( $labels as $label ) {
			echo '<th scope="col">' . esc_html( $label ) . '</th>';
		}
		echo '</tr></thead><tbody>';
	}

	/**
	 * Print the count cells of a row.
	 *
	 * @param array $count Counts.
	 * @param int   $total All telescope packages.
	 */
	private static function render_counts( array $count, $total ) {
		$cells = array(
			number_format_i18n( $count['all'] ),
			number_format_i18n( 100 * $count['all'] / $total ) . '%',
			number_format_i18n( $count['in'] ),
			number_format_i18n( $count['out'] ),
			number_format_i18n( $count['other'] ),
		);
		foreach ( $cells as $cell ) {
			echo '<td>' . esc_html( $cell ) . '</td>';
		}
	}

	/* ------------------------------------------------------------------
	 * WP-CLI
	 * ------------------------------------------------------------------ */

	/**
	 * Add Type, Size and Tracking from the Loan Program Master spreadsheet to the packages.
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : Path of the .xlsx file.
	 *
	 * [--dry-run]
	 * : Show what would happen without changing anything.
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
		$report  = self::import( $data['rows'], $dry_run );
		foreach ( array( 'updated', 'missing' ) as $key ) {
			foreach ( $report[ $key ] as $line ) {
				WP_CLI::log( sprintf( '[%s] %s', $key, $line ) );
			}
		}
		foreach ( $data['warnings'] as $line ) {
			WP_CLI::warning( $line );
		}
		foreach ( $report['notfound'] as $line ) {
			WP_CLI::warning( 'No package on the website has this number. ' . $line );
		}
		WP_CLI::success(
			sprintf(
				'%s%d packages updated, %d unchanged, %d not on the website.',
				$dry_run ? 'Dry run: ' : '',
				count( $report['updated'] ),
				count( $report['unchanged'] ),
				count( $report['notfound'] )
			)
		);
	}
}

TAAS_Loan_Telescopes::init();
