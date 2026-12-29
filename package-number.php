<?php
/**
 * Package Numbers.
 *
 * Units with the same number are one package.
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

	/** Post meta with the number. */
	const META_KEY = '_taas_package_number';

	/** Option set once old numbers have been moved to META_KEY. */
	const MOVED_OPTION = 'taas_loan_package_numbers_moved';

	/** Nonce action and form field name. */
	const FIELD = 'taas_package_number';

	/**
	 * Register hooks.
	 */
	public static function init() {
		// Before anything looks up a number.
		add_action( 'init', array( __CLASS__, 'move_old_numbers' ), 1 );
		add_action( 'add_meta_boxes_shared_item', array( __CLASS__, 'add_box' ) );
		add_action( 'save_post_shared_item', array( __CLASS__, 'save' ) );
		// After the Availability column (20), so this one lands right next to the title.
		add_filter( 'manage_shared_item_posts_columns', array( __CLASS__, 'add_column' ), 30 );
		add_action( 'manage_shared_item_posts_custom_column', array( __CLASS__, 'render_column' ), 10, 2 );
	}

	/**
	 * Versions before 2.6.0 kept the number of some packages under another key. Move
	 * them, once, keeping any number that was typed by hand.
	 */
	public static function move_old_numbers() {
		if ( get_option( self::MOVED_OPTION ) ) {
			return;
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_taas_vri_item_id'" );
		if ( $wpdb->last_error ) {
			return;
		}
		foreach ( $rows as $row ) {
			if ( '' === self::get( (int) $row->post_id ) && '' !== $row->meta_value ) {
				update_post_meta( (int) $row->post_id, self::META_KEY, wp_slash( $row->meta_value ) );
				if ( self::get( (int) $row->post_id ) !== $row->meta_value ) {
					// Not saved. Try again on the next page load.
					return;
				}
			}
		}
		delete_post_meta_by_key( '_taas_vri_item_id' );
		delete_post_meta_by_key( '_taas_vri_unit' );
		update_option( self::MOVED_OPTION, 1 );
	}

	/**
	 * The number of a package.
	 *
	 * @param int $post_id Post ID.
	 * @return string Number, or '' if it has none.
	 */
	public static function get( $post_id ) {
		return (string) get_post_meta( $post_id, self::META_KEY, true );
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
	 * @param WP_Post $post Package.
	 */
	public static function render_box( $post ) {
		wp_nonce_field( self::FIELD, self::FIELD . '_nonce' );
		printf(
			'<input type="text" class="widefat" name="%1$s" value="%2$s" aria-label="%3$s">',
			esc_attr( self::FIELD ),
			esc_attr( self::get( $post->ID ) ),
			esc_attr__( 'Package Number', 'sharing-club' )
		);
	}

	/**
	 * Save the box.
	 *
	 * @param int $post_id Post ID.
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
		if ( '' === $number ) {
			delete_post_meta( $post_id, self::META_KEY );
		} else {
			update_post_meta( $post_id, self::META_KEY, wp_slash( $number ) );
		}
	}

	/**
	 * Add the All packages column after the title.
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
	 * Print the All packages column.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Post ID.
	 */
	public static function render_column( $column, $post_id ) {
		if ( self::FIELD === $column ) {
			$number = self::get( $post_id );
			echo esc_html( '' !== $number ? $number : '—' );
		}
	}
}

TAAS_Loan_Package::init();
