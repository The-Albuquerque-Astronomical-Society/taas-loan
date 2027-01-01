<?php
/**
 * Telescope details: the Type, Aperture, Tracking, Size and Weight of each telescope package.
 *
 * Set on a package's edit screen. Units with the same Package Number share their details.
 *
 * Admin page: TAAS Loan Program > Telescope Numbers
 *
 * @package TAAS_Loan_Program
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores and counts telescope details.
 */
class TAAS_Loan_Telescopes {

	/** Admin page slug. */
	const PAGE = 'taas-telescope-numbers';

	/** Form field and nonce name on the edit screen. */
	const FIELD = 'taas_telescope';

	/** Detail => post meta key. */
	const META = array(
		'type'       => '_taas_telescope_type',
		// The aperture, which used to be called Size. What's called Size now is 'dimensions'.
		'size'       => '_taas_telescope_size',
		'tracking'   => '_taas_telescope_tracking',
		'dimensions' => '_taas_telescope_dimensions',
		'weight'     => '_taas_telescope_weight',
	);

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ) );
		add_action( 'add_meta_boxes_shared_item', array( __CLASS__, 'add_box' ) );
		// After the Package Number (10), which decides the units that share these details.
		add_action( 'save_post_shared_item', array( __CLASS__, 'save' ), 20 );
	}

	/* ------------------------------------------------------------------
	 * Details
	 * ------------------------------------------------------------------ */

	/**
	 * Telescope types, in the order they're listed.
	 *
	 * @return array<string,string> Saved code => name.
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
	 * @return array<string,string> Saved name => name.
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
	 * @return array{type:string,size:string,tracking:string,dimensions:string,weight:string} Empty strings when not set.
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
	 * @return array{type:string,size:string,tracking:string,dimensions:string,weight:string}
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
	 * @param array $details All details.
	 */
	private static function set( $post_id, array $details ) {
		foreach ( self::META as $detail => $key ) {
			if ( '' === $details[ $detail ] ) {
				delete_post_meta( $post_id, $key );
			} else {
				update_post_meta( $post_id, $key, wp_slash( $details[ $detail ] ) );
			}
		}
	}

	/**
	 * A size with its unit. Only the number is saved: apertures up to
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
	 * A typed size as a plain number.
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
			__( 'Type', 'sharing-club' )         => isset( $types[ $details['type'] ] ) ? $types[ $details['type'] ] : '',
			__( 'Aperture', 'sharing-club' )     => self::shown_size( $details['size'] ),
			__( 'Tracking', 'sharing-club' )     => isset( $trackings[ $details['tracking'] ] ) ? $trackings[ $details['tracking'] ] : '',
			__( 'Size', 'sharing-club' )         => $details['dimensions'],
			__( 'Weight', 'sharing-club' )       => $details['weight'],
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
		self::render_text( 'size', __( 'Aperture', 'sharing-club' ), self::shown_size( $details['size'] ) );
		self::render_select( 'tracking', __( 'Tracking', 'sharing-club' ), self::trackings(), $details['tracking'] );
		self::render_text( 'dimensions', __( 'Size', 'sharing-club' ), $details['dimensions'], __( 'e.g. 50 x 16 x 16 in', 'sharing-club' ) );
		self::render_text( 'weight', __( 'Weight', 'sharing-club' ), $details['weight'], __( 'e.g. 60 lb', 'sharing-club' ) );
		echo '<p class="description">' . esc_html__( 'Aperture up to 25 is inches, more is mm. Size and Weight are of the whole package, and are shown as typed. Leave Type empty if this is not a telescope. Units with the same Package Number share these.', 'sharing-club' ) . '</p>';
	}

	/**
	 * Print a text field of the box.
	 *
	 * @param string $detail  Detail.
	 * @param string $label   Label.
	 * @param string $value   Value.
	 * @param string $example Shown while the field is empty.
	 */
	private static function render_text( $detail, $label, $value, $example = '' ) {
		printf(
			'<p><label>%1$s<br><input type="text" class="widefat" name="%2$s" value="%3$s" placeholder="%4$s"></label></p>',
			esc_html( $label ),
			esc_attr( self::FIELD . '[' . $detail . ']' ),
			esc_attr( $value ),
			esc_attr( $example )
		);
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
			'type'       => isset( self::types()[ $posted['type'] ] ) ? $posted['type'] : '',
			// Something that isn't a size leaves it as it was.
			'size'       => null === $size ? $old['size'] : $size,
			'tracking'   => isset( self::trackings()[ $posted['tracking'] ] ) ? $posted['tracking'] : '',
			'dimensions' => $posted['dimensions'],
			'weight'     => $posted['weight'],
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
	 * Numbers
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
	 * How many telescopes are in and out now. Unlike numbers(), this counts every unit.
	 *
	 * @return array{in:int,out:int,repair:int,other:int} 'other' is requested or on hold.
	 */
	public static function right_now() {
		$out      = array(
			'in'     => 0,
			'out'    => 0,
			'repair' => 0,
			'other'  => 0,
		);
		$statuses = TAAS_Loan_Shortcodes::statuses();
		foreach ( TAAS_Loan_Waitlist::packages() as $package ) {
			if ( ! isset( self::types()[ self::of_units( $package['units'] )['type'] ] ) ) {
				continue;
			}
			foreach ( $package['units'] as $unit ) {
				if ( 'publish' === get_post_status( $unit ) ) {
					$status = isset( $statuses[ $unit ] ) ? $statuses[ $unit ] : 'in';
					++$out[ isset( $out[ $status ] ) ? $status : 'other' ];
				}
			}
		}
		return $out;
	}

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
			// Solar telescopes are listed apart from the other refractors.
			if ( 'R' === $details['type'] && false !== stripos( get_post_field( 'post_title', $first, 'raw' ), 'solar' ) ) {
				/* translators: %s: aperture, e.g. 60mm. */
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
	 * Show the Telescope Numbers page.
	 */
	public static function render_page() {
		if ( ! current_user_can( TAAS_Loan_Access::CAP ) ) {
			return;
		}
		echo '<div class="wrap">';
		self::render_numbers();

		echo '</div>';
	}

	/**
	 * The numbers.
	 */
	private static function render_numbers() {
		echo '<h1>' . esc_html__( 'Telescope Numbers', 'sharing-club' ) . '</h1>';

		$numbers = self::numbers();
		$total   = $numbers['total'];
		if ( ! $total['all'] ) {
			echo '<p>' . esc_html__( 'No package has a telescope type yet. Pick a Type on a package\'s edit screen.', 'sharing-club' ) . '</p>';
			return;
		}

		echo '<p>' . esc_html__( 'Counts each package once, however many units it has. Available and on loan are as of now.', 'sharing-club' ) . '</p>';

		echo '<h2>' . esc_html__( 'By type and aperture', 'sharing-club' ) . '</h2>';
		self::render_head( array( __( 'Type', 'sharing-club' ), __( 'Aperture', 'sharing-club' ) ) );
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
}

TAAS_Loan_Telescopes::init();
