<?php
/**
 * Package Status page: the packages that are checked out, those requested, the wait
 * lists, and those that are damaged. This has the loans of each section, and prints the
 * Requested and Damaged ones. Lending_Table prints Checked Out, and TAAS_Loan_Waitlist
 * the wait lists.
 *
 * @package TAAS_Loan_Program
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sections of the Package Status page.
 */
class TAAS_Loan_Status {

	/**
	 * Packages with a status, and who has, requested or last had them, sorted by Package
	 * Number. Goes by each package's latest loan, like the website does.
	 *
	 * @param string $status 'out', 'requested' or 'repair'.
	 * @return object[] Loans.
	 */
	public static function rows( $status ) {
		global $wpdb;
		$ids = array_map( 'intval', wp_list_pluck( wp_list_filter( TAAS_Loan_Shortcodes::loans(), array( 'status' => $status ) ), 'id' ) );
		if ( ! $ids ) {
			return array();
		}
		$in = implode( ',', $ids );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- only whole numbers.
		$rows = (array) $wpdb->get_results(
			"SELECT l.comment_ID AS ID, l.comment_post_ID AS item_id, p.post_title AS name, l.comment_agent AS note, l.comment_author, l.comment_author_email, l.user_id, l.comment_date, l.comment_date_gmt
			FROM {$wpdb->comments} l
			INNER JOIN {$wpdb->posts} p ON p.ID = l.comment_post_ID
			WHERE p.post_type = 'shared_item' AND l.comment_ID IN ({$in})"
		);
		// phpcs:enable
		foreach ( $rows as $row ) {
			$row->availability  = $status;
			$row->fr_date_start = self::date( $row->comment_date );
			$row->fr_date_end   = self::date( $row->comment_date_gmt );
			$row->number        = TAAS_Loan_Package::get( $row->item_id );
			$row->user          = TAAS_Loan_Notify::last_first( get_userdata( (int) $row->user_id ), (string) $row->comment_author );
			$row->expires       = TAAS_Loan_Membership::expires( $row->user_id );
		}
		return self::sort( $rows, 'number' );
	}

	/**
	 * A date as it's shown.
	 *
	 * @param string $date MySQL date.
	 * @return string '' if there is none.
	 */
	private static function date( $date ) {
		return 0 === strpos( (string) $date, '0000' ) ? '' : (string) mysql2date( TAAS_Loan_Shortcodes::DATE_FORMAT, $date );
	}

	/**
	 * Sort loans. Empty ones go last in both directions, and ties are sorted by package name.
	 *
	 * @param object[] $rows Loans.
	 * @param string   $by   What to sort by.
	 * @param bool     $desc Whether to start with the last one.
	 * @return object[]
	 */
	public static function sort( array $rows, $by, $desc = false ) {
		usort(
			$rows,
			static function ( $a, $b ) use ( $by, $desc ) {
				$x = (string) $a->$by;
				$y = (string) $b->$by;
				if ( ( '' === $x ) !== ( '' === $y ) ) {
					return '' === $x ? 1 : -1;
				}
				// Natural order, so 9 comes before 10.
				$order = $desc ? strnatcasecmp( $y, $x ) : strnatcasecmp( $x, $y );
				$order = $order ? $order : strnatcasecmp( $a->name, $b->name );
				return $order ? $order : $a->ID - $b->ID;
			}
		);
		return $rows;
	}

	/**
	 * Links to change a request or a repair.
	 *
	 * @param string $status 'requested' or 'repair'; anything else has no links.
	 * @param int    $id     Loan ID.
	 * @return string[] HTML.
	 */
	public static function links( $status, $id ) {
		$page = 'edit.php?post_type=shared_item&page=';
		$edit = '<a href="' . esc_url( admin_url( $page . 'display_lending_form&action=edit&ID=' . (int) $id ) ) . '">';
		if ( 'repair' === $status ) {
			return array( $edit . esc_html__( 'Edit repair notes', 'sharing-club' ) . '</a>' );
		}
		if ( 'requested' !== $status ) {
			return array();
		}
		$cancel = admin_url( $page . 'display_lending_table&action=delete&lending[0]=' . (int) $id );
		return array(
			$edit . esc_html__( 'Edit request', 'sharing-club' ) . '</a>',
			'<a href="' . esc_url( $cancel ) . '" onclick="return confirm( this.dataset.ask );" data-ask="' . esc_attr__( 'Delete this request, so the package is available again? No email is sent to the member who requested it.', 'sharing-club' ) . '">' . esc_html__( 'Cancel request', 'sharing-club' ) . '</a>',
		);
	}

	/**
	 * Links to the sections, with how many are in each.
	 *
	 * @param int $out       Packages checked out.
	 * @param int $requested Packages requested.
	 * @param int $damaged   Packages damaged.
	 */
	public static function render_nav( $out, $requested, $damaged ) {
		$sections = array(
			'taas-checked-out' => array( __( 'Checked Out', 'sharing-club' ), $out ),
			'taas-requested'   => array( __( 'Requested', 'sharing-club' ), $requested ),
			'taas-wait-lists'  => array( __( 'Wait Lists', 'sharing-club' ), array_sum( array_map( 'count', array_column( TAAS_Loan_Waitlist::packages(), 'waiting' ) ) ) ),
			'taas-damaged'     => array( __( 'Damaged', 'sharing-club' ), $damaged ),
		);
		$links    = array();
		foreach ( $sections as $id => $section ) {
			$links[] = '<a href="#' . esc_attr( $id ) . '">' . esc_html( $section[0] ) . ' (' . (int) $section[1] . ')</a>';
		}
		echo '<p>' . implode( ' | ', $links ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
	}

	/**
	 * Requested section.
	 *
	 * @param object[] $rows From rows().
	 */
	public static function render_requested( array $rows ) {
		echo '<h2 id="taas-requested">' . esc_html__( 'Requested', 'sharing-club' ) . '</h2>';
		if ( ! $rows ) {
			echo '<p>' . esc_html__( 'No packages are requested.', 'sharing-club' ) . '</p>';
			return;
		}
		$table = array();
		foreach ( $rows as $row ) {
			$check_out = '<a href="' . esc_url( TAAS_Loan_Checkout::page_url( (int) $row->item_id, (int) $row->user_id ) ) . '">' . esc_html__( 'Check out', 'sharing-club' ) . '</a>';
			$table[]   = array(
				esc_html( $row->name ),
				self::text( $row->number ),
				self::text( $row->user ),
				TAAS_Loan_Membership::shown_html( $row->expires ),
				self::waiting( $row->item_id ),
				self::text( $row->note ),
				TAAS_Loan_Membership::button( $row ),
				implode( ' | ', array_merge( array( $check_out ), self::links( 'requested', $row->ID ) ) ),
			);
		}
		self::render_table(
			array(
				__( 'Package', 'sharing-club' ),
				__( 'Package Number', 'sharing-club' ),
				__( 'User', 'sharing-club' ),
				__( 'Membership Expires', 'sharing-club' ),
				__( 'Wait List', 'sharing-club' ),
				__( 'Admin Notes', 'sharing-club' ),
				__( 'Contact', 'sharing-club' ),
				__( 'Actions', 'sharing-club' ),
			),
			$table
		);
	}

	/**
	 * Damaged section.
	 *
	 * @param object[] $rows From rows().
	 */
	public static function render_damaged( array $rows ) {
		echo '<h2 id="taas-damaged">' . esc_html__( 'Damaged', 'sharing-club' ) . '</h2>';
		if ( ! $rows ) {
			echo '<p>' . esc_html__( 'No packages are damaged.', 'sharing-club' ) . '</p>';
			return;
		}
		echo '<p>' . esc_html__( 'Nobody can borrow these until they are marked as returned.', 'sharing-club' ) . '</p>';
		$table = array();
		foreach ( $rows as $row ) {
			$returned = admin_url( 'edit.php?post_type=shared_item&page=display_lending_table&action=return&lending[0]=' . (int) $row->ID );
			$table[]  = array(
				esc_html( $row->name ),
				self::text( $row->number ),
				self::text( $row->user ),
				self::text( $row->fr_date_start ),
				self::waiting( $row->item_id ),
				self::text( $row->note ),
				TAAS_Loan_Membership::button( $row ),
				implode( ' | ', array_merge( self::links( 'repair', $row->ID ), array( '<a href="' . esc_url( $returned ) . '">' . esc_html__( 'Mark as returned', 'sharing-club' ) . '</a>' ) ) ),
			);
		}
		self::render_table(
			array(
				__( 'Package', 'sharing-club' ),
				__( 'Package Number', 'sharing-club' ),
				__( 'Last User', 'sharing-club' ),
				__( 'Lending Date', 'sharing-club' ),
				__( 'Wait List', 'sharing-club' ),
				__( 'Admin Notes', 'sharing-club' ),
				__( 'Contact', 'sharing-club' ),
				__( 'Actions', 'sharing-club' ),
			),
			$table
		);
	}

	/**
	 * Text of a cell.
	 *
	 * @param string $text Text.
	 * @return string HTML.
	 */
	private static function text( $text ) {
		return '' !== (string) $text ? esc_html( $text ) : '&mdash;';
	}

	/**
	 * How many members are waiting for a package.
	 *
	 * @param int $item_id Package.
	 * @return string HTML.
	 */
	public static function waiting( $item_id ) {
		static $counts = null;
		if ( null === $counts ) {
			$counts = TAAS_Loan_Waitlist::counts();
		}
		if ( empty( $counts[ (int) $item_id ] ) ) {
			return '&mdash;';
		}
		/* translators: %d: number of members waiting. */
		return '<a href="#taas-wait-lists">' . esc_html( sprintf( __( '%d waiting', 'sharing-club' ), $counts[ (int) $item_id ] ) ) . '</a>';
	}

	/**
	 * Print a table.
	 *
	 * @param string[]   $labels Column names.
	 * @param string[][] $rows   Cells of each row, as escaped HTML.
	 */
	private static function render_table( array $labels, array $rows ) {
		echo '<div style="overflow-x:auto"><table class="widefat striped"><thead><tr>';
		foreach ( $labels as $label ) {
			echo '<th scope="col">' . esc_html( $label ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $rows as $cells ) {
			echo '<tr><td>' . implode( '</td><td>', $cells ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the callers.
		}
		echo '</tbody></table></div>';
	}
}
