<?php
/**
 * Package Number for each object.
 *
 * Objects imported from Vik Rent Items use their Vik Rent Items ID. A number
 * typed on the edit screen replaces it, and gives one to objects added by hand.
 *
 * @package TAAS_Loan_Program
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores and shows package numbers.
 */
class TAAS_Loan_Package {

	/** Post meta with a number typed by hand. Not set when the Vik Rent Items ID is used. */
	const META_KEY = '_taas_package_number';

	/** Nonce action and form field name. */
	const FIELD = 'taas_package_number';

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'add_meta_boxes_shared_item', array( __CLASS__, 'add_box' ) );
		add_action( 'save_post_shared_item', array( __CLASS__, 'save' ) );
		// After the Availability column (20), so this one lands right next to the title.
		add_filter( 'manage_shared_item_posts_columns', array( __CLASS__, 'add_column' ), 30 );
		add_action( 'manage_shared_item_posts_custom_column', array( __CLASS__, 'render_column' ), 10, 2 );
	}

	/**
	 * An object's package number.
	 *
	 * @param int $post_id Object ID.
	 * @return string Number, or '' if it has none.
	 */
	public static function get( $post_id ) {
		$number = (string) get_post_meta( $post_id, self::META_KEY, true );
		return '' !== $number ? $number : (string) get_post_meta( $post_id, TAAS_VRI_Importer::META_KEY, true );
	}

	/**
	 * Add the box to the edit screen.
	 */
	public static function add_box() {
		add_meta_box( 'taas-package-number', __( 'Package Number', 'sharing-club' ), array( __CLASS__, 'render_box' ), 'shared_item', 'side', 'high' );
	}

	/**
	 * Print the box.
	 *
	 * @param WP_Post $post Object.
	 */
	public static function render_box( $post ) {
		wp_nonce_field( self::FIELD, self::FIELD . '_nonce' );
		printf(
			'<input type="text" class="widefat" name="%1$s" value="%2$s" aria-label="%3$s">',
			esc_attr( self::FIELD ),
			esc_attr( self::get( $post->ID ) ),
			esc_attr__( 'Package Number', 'sharing-club' )
		);
		$vri_id = (string) get_post_meta( $post->ID, TAAS_VRI_Importer::META_KEY, true );
		if ( '' !== $vri_id ) {
			/* translators: %s: Vik Rent Items ID. */
			echo '<p class="description">' . esc_html( sprintf( __( 'Vik Rent Items ID: %s. Used when this is left empty.', 'sharing-club' ), $vri_id ) ) . '</p>';
		}
	}

	/**
	 * Save the box.
	 *
	 * @param int $post_id Object ID.
	 */
	public static function save( $post_id ) {
		if (
			! isset( $_POST[ self::FIELD ], $_POST[ self::FIELD . '_nonce' ] )
			|| ! wp_verify_nonce( sanitize_key( $_POST[ self::FIELD . '_nonce' ] ), self::FIELD )
			|| ! current_user_can( 'edit_shared_item', $post_id )
			|| wp_is_post_autosave( $post_id )
			|| wp_is_post_revision( $post_id )
		) {
			return;
		}
		$number = sanitize_text_field( wp_unslash( $_POST[ self::FIELD ] ) );
		if ( '' === $number || (string) get_post_meta( $post_id, TAAS_VRI_Importer::META_KEY, true ) === $number ) {
			delete_post_meta( $post_id, self::META_KEY );
		} else {
			update_post_meta( $post_id, self::META_KEY, wp_slash( $number ) );
		}
	}

	/**
	 * Add the All objects column after the title.
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public static function add_column( $columns ) {
		$out = array();
		foreach ( $columns as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'title' === $key ) {
				$out[ self::FIELD ] = __( 'Package Number', 'sharing-club' );
			}
		}
		return $out;
	}

	/**
	 * Print the All objects column.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Object ID.
	 */
	public static function render_column( $column, $post_id ) {
		if ( self::FIELD === $column ) {
			$number = self::get( $post_id );
			echo esc_html( '' !== $number ? $number : '—' );
		}
	}
}

TAAS_Loan_Package::init();
