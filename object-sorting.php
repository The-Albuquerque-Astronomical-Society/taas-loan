<?php
/**
 * Sorting for every column on TAAS Loan Program > All packages.
 *
 * WordPress already sorts Title and Date. This adds Package Number,
 * Availability, Categories and Excerpt, and starts the list sorted by Package
 * Number, smallest first. The Re-Order screen of the Post Types Order plugin
 * starts in that order too.
 *
 * @package TAAS_Loan_Program
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Makes the All packages columns sortable.
 */
class TAAS_Loan_Sorting {

	/** Column key => name used in the page address (orderby=...). */
	const COLUMNS = array(
		TAAS_Loan_Package::FIELD        => 'taas_package',
		'taas_availability'             => 'taas_availability',
		'taxonomy-shared_item_category' => 'taas_category',
		'note'                          => 'taas_excerpt',
	);

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_filter( 'manage_edit-shared_item_sortable_columns', array( __CLASS__, 'columns' ) );
		add_filter( 'posts_clauses', array( __CLASS__, 'clauses' ), 10, 2 );
		add_filter( 'post_date_column_time', array( __CLASS__, 'date_column' ), 10, 2 );
		add_filter( 'pto/interface/query/args', array( __CLASS__, 'reorder_args' ) );
		add_filter( 'posts_clauses', array( __CLASS__, 'reorder_clauses' ), 10, 2 );
	}

	/**
	 * Make the column headings clickable.
	 *
	 * @param array $columns Sortable columns.
	 * @return array
	 */
	public static function columns( $columns ) {
		$columns = array_merge( $columns, self::COLUMNS );
		// Show the starting sort arrow on Package Number instead of WordPress's default, Date.
		if ( isset( $columns['date'] ) && is_array( $columns['date'] ) ) {
			unset( $columns['date'][4] );
		}
		$columns[ TAAS_Loan_Package::FIELD ] = array(
			self::COLUMNS[ TAAS_Loan_Package::FIELD ],
			false,
			__( 'Package Number', 'sharing-club' ),
			__( 'Table ordered by Package Number.', 'sharing-club' ),
			'asc',
		);
		return $columns;
	}

	/**
	 * Show the Date column as MM/DD/YY, like the other dates of the loan program.
	 *
	 * @param string  $shown Date and time from WordPress.
	 * @param WP_Post $post  Post.
	 * @return string
	 */
	public static function date_column( $shown, $post ) {
		if ( 'shared_item' !== $post->post_type || '0000-00-00 00:00:00' === $post->post_date ) {
			return $shown;
		}
		/* translators: 1: date, 2: time. */
		return sprintf( __( '%1$s at %2$s', 'sharing-club' ), get_the_time( TAAS_Loan_Shortcodes::DATE_FORMAT, $post ), get_the_time( get_option( 'time_format' ), $post ) );
	}

	/**
	 * Sort the list. Packages with nothing in the column always go last, and
	 * ties are sorted by title.
	 *
	 * @param array    $clauses SQL parts.
	 * @param WP_Query $query   Query.
	 * @return array
	 */
	public static function clauses( $clauses, $query ) {
		if ( ! is_admin() || ! $query->is_main_query() || 'shared_item' !== $query->get( 'post_type' ) ) {
			return $clauses;
		}

		global $wpdb;
		$orderby = $query->get( 'orderby' );
		$dir     = 'DESC' === strtoupper( (string) $query->get( 'order' ) ) ? 'DESC' : 'ASC';

		// No heading clicked yet. Checks the address because WordPress fills in its own sort for drafts.
		if ( empty( $_GET['orderby'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$orderby = 'taas_package';
			$dir     = 'ASC';
		}

		switch ( $orderby ) {
			case 'taas_package':
				$order = self::package_sql( $dir );
				break;

			case 'taas_availability':
				$order = self::availability_sql() . " $dir";
				break;

			case 'taas_category':
				$value = "(SELECT GROUP_CONCAT(t.name ORDER BY t.name SEPARATOR ', ')
					FROM {$wpdb->term_relationships} tr
					INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = 'shared_item_category'
					INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id
					WHERE tr.object_id = {$wpdb->posts}.ID)";
				$order = "$value IS NULL, $value $dir";
				break;

			case 'taas_excerpt':
				$order = "{$wpdb->posts}.post_excerpt = '', {$wpdb->posts}.post_excerpt $dir";
				break;

			default:
				return $clauses;
		}

		$clauses['orderby'] = "$order, {$wpdb->posts}.post_title ASC, {$wpdb->posts}.ID ASC";
		return $clauses;
	}

	/**
	 * Mark the query of the Re-Order screen, so reorder_clauses() can find it.
	 *
	 * @param array $args Query arguments.
	 * @return array
	 */
	public static function reorder_args( $args ) {
		if ( isset( $args['post_type'] ) && 'shared_item' === $args['post_type'] ) {
			$args['taas_reorder'] = true;
		}
		return $args;
	}

	/**
	 * Sort the Re-Order screen by Package Number until a custom order is saved.
	 * Saving gives each package its own menu_order, which then comes first.
	 *
	 * @param array    $clauses SQL parts.
	 * @param WP_Query $query   Query.
	 * @return array
	 */
	public static function reorder_clauses( $clauses, $query ) {
		if ( $query->get( 'taas_reorder' ) ) {
			global $wpdb;
			$clauses['orderby'] = "{$wpdb->posts}.menu_order ASC, " . self::package_sql( 'ASC' ) . ", {$wpdb->posts}.post_title ASC, {$wpdb->posts}.ID ASC";
		}
		return $clauses;
	}

	/**
	 * SQL that sorts by Package Number, with packages that have none last.
	 *
	 * @param string $dir ASC or DESC.
	 * @return string
	 */
	private static function package_sql( $dir ) {
		global $wpdb;
		$value = $wpdb->prepare(
			"COALESCE((SELECT MAX(meta_value) FROM {$wpdb->postmeta} WHERE post_id = {$wpdb->posts}.ID AND meta_key = %s), '')",
			TAAS_Loan_Package::META_KEY
		);
		// By number first, so 9 comes before 10.
		return "$value = '', $value + 0 $dir, $value $dir";
	}

	/**
	 * SQL that ranks packages by availability: Available, Returned, Requested,
	 * Checked Out, Damaged needs repair.
	 *
	 * @return string
	 */
	private static function availability_sql() {
		global $wpdb;
		$ranks = array(
			'in'        => 1,
			'requested' => 2,
			'out'       => 3,
			'repair'    => 4,
		);
		$ids   = array();
		foreach ( TAAS_Loan_Shortcodes::loans() as $item_id => $loan ) {
			$ids[ $ranks[ $loan['status'] ] ][] = (int) $item_id;
		}
		if ( ! $ids ) {
			return '(0 + 0)';
		}
		$sql = 'CASE';
		foreach ( $ids as $rank => $list ) {
			$sql .= " WHEN {$wpdb->posts}.ID IN (" . implode( ',', $list ) . ') THEN ' . (int) $rank;
		}
		// Never lent out.
		return $sql . ' ELSE 0 END';
	}
}

TAAS_Loan_Sorting::init();
