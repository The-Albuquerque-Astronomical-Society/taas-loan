<?php
/**
 * Asset Inventory: what the telescopes, eyepieces and accessories on the Equipment page are
 * worth, with a total for each category, and an Excel file of it.
 *
 * Admin page: TAAS Loan Program > Asset Inventory
 *
 * @package TAAS_Loan_Program
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adds up equipment values and makes the Excel file.
 */
class TAAS_Loan_Assets {

	/** Admin page slug. */
	const PAGE = 'taas-asset-inventory';

	/** Form action and nonce name. */
	const DOWNLOAD = 'taas_asset_inventory_download';

	/** Cell styles in the Excel file, in the order they're listed in styles(). */
	const PLAIN      = 0;
	const BOLD       = 1;
	const MONEY      = 2;
	const BOLD_MONEY = 3;

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ) );
		add_action( 'admin_post_' . self::DOWNLOAD, array( __CLASS__, 'handle_download' ) );
	}

	/**
	 * Equipment and total value of each category.
	 *
	 * @return array<string,array{name:string,rows:array[],missing:int,total:float}> Type => category. 'missing' is how many have no value.
	 */
	public static function categories() {
		$equipment = TAAS_Loan_Equipment::all();
		uksort( $equipment, 'strnatcasecmp' );
		$out = array();
		foreach ( TAAS_Loan_Equipment::type_names() as $type => $name ) {
			$rows         = array_values( wp_list_filter( $equipment, array( 'type' => $type ) ) );
			$values       = array_filter( array_column( $rows, 'value' ), 'is_numeric' );
			$out[ $type ] = array(
				'name'    => $name,
				'rows'    => $rows,
				'missing' => count( $rows ) - count( $values ),
				'total'   => round( array_sum( $values ), 2 ),
			);
		}
		return $out;
	}

	/* ------------------------------------------------------------------
	 * Excel file
	 * ------------------------------------------------------------------ */

	/**
	 * One cell.
	 *
	 * @param string                $ref     Cell address, e.g. B2.
	 * @param string|int|float|null $value   Text or number. Text is never treated as a formula.
	 * @param int                   $style   One of the style constants.
	 * @param string                $formula Formula that gives the value, without the "=".
	 * @return string XML.
	 */
	private static function cell( $ref, $value, $style = self::PLAIN, $formula = '' ) {
		if ( null === $value || '' === $value ) {
			return '';
		}
		if ( is_string( $value ) ) {
			// Control characters aren't allowed in XML.
			$value = (string) preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $value );
			return '<c r="' . $ref . '" s="' . $style . '" t="inlineStr"><is><t xml:space="preserve">' . self::xml( $value ) . '</t></is></c>';
		}
		// Always a point, whatever the server's language is.
		$number = is_int( $value ) ? (string) $value : number_format( $value, 2, '.', '' );
		return '<c r="' . $ref . '" s="' . $style . '">' . ( '' !== $formula ? '<f>' . self::xml( $formula ) . '</f>' : '' ) . '<v>' . $number . '</v></c>';
	}

	/**
	 * Escape text for XML.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function xml( $text ) {
		return htmlspecialchars( $text, ENT_QUOTES | ENT_XML1 | ENT_SUBSTITUTE, 'UTF-8' );
	}

	/**
	 * One worksheet. The heading row stays in view when scrolling.
	 *
	 * @param int[]    $widths Column widths.
	 * @param string[] $rows   Cells of each row, as XML.
	 * @return string XML.
	 */
	private static function sheet( array $widths, array $rows ) {
		$xml  = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';
		$xml .= '<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>';
		$xml .= '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols>';
		foreach ( $widths as $i => $width ) {
			$xml .= '<col min="' . ( $i + 1 ) . '" max="' . ( $i + 1 ) . '" width="' . $width . '" customWidth="1"/>';
		}
		$xml .= '</cols><sheetData>';
		foreach ( $rows as $i => $cells ) {
			$xml .= '<row r="' . ( $i + 1 ) . '">' . $cells . '</row>';
		}
		return $xml . '</sheetData><pageSetup orientation="landscape" fitToWidth="1" fitToHeight="0"/></worksheet>';
	}

	/**
	 * Heading row.
	 *
	 * @param string[] $labels Column names.
	 * @return string XML.
	 */
	private static function heading( array $labels ) {
		$cells = '';
		foreach ( $labels as $i => $label ) {
			$cells .= self::cell( chr( 65 + $i ) . '1', $label, self::BOLD );
		}
		return $cells;
	}

	/**
	 * The worksheets: a summary, then one for each category. The totals are formulas,
	 * so they stay right if a value is changed in Excel.
	 *
	 * @return array<string,string> Sheet name => XML.
	 */
	private static function sheets() {
		$total   = __( 'Total', 'sharing-club' );
		$details = array();
		$summary = array(
			self::heading(
				array(
					__( 'Category', 'sharing-club' ),
					__( 'Items', 'sharing-club' ),
					__( 'Items without a value', 'sharing-club' ),
					__( 'Total value', 'sharing-club' ),
				)
			),
		);
		$sums    = array( 0, 0, 0.0 );
		foreach ( self::categories() as $category ) {
			$rows = array(
				self::heading(
					array(
						__( 'ID', 'sharing-club' ),
						__( 'Description', 'sharing-club' ),
						__( 'Package or location', 'sharing-club' ),
						__( 'Value', 'sharing-club' ),
						__( 'Comment', 'sharing-club' ),
					)
				),
			);
			foreach ( $category['rows'] as $item ) {
				$r      = count( $rows ) + 1;
				$rows[] = self::cell( 'A' . $r, (string) $item['equipment_id'] )
					. self::cell( 'B' . $r, (string) $item['description'] )
					. self::cell( 'C' . $r, (string) $item['package'] )
					. self::cell( 'D' . $r, is_numeric( $item['value'] ) ? (float) $item['value'] : null, self::MONEY )
					. self::cell( 'E' . $r, (string) $item['comment'] );
			}
			if ( ! $category['rows'] ) {
				$rows[] = '';
			}
			$last   = count( $rows );
			$rows[] = self::cell( 'A' . ( $last + 1 ), $total, self::BOLD )
				. self::cell( 'D' . ( $last + 1 ), $category['total'], self::BOLD_MONEY, "SUM(D2:D{$last})" );

			// Excel doesn't allow these characters, or more than 31, in a sheet name.
			$name             = mb_substr( str_replace( array( '[', ']', ':', '*', '?', '/', '\\' ), ' ', $category['name'] ), 0, 31 );
			$details[ $name ] = self::sheet( array( 12, 55, 22, 14, 55 ), $rows );

			$r         = count( $summary ) + 1;
			$count     = count( $category['rows'] );
			$sheet     = "'" . str_replace( "'", "''", $name ) . "'!";
			$summary[] = self::cell( 'A' . $r, $category['name'] )
				. self::cell( 'B' . $r, $count, self::PLAIN, "COUNTA({$sheet}A2:A{$last})" )
				. self::cell( 'C' . $r, $category['missing'], self::PLAIN, "B{$r}-COUNT({$sheet}D2:D{$last})" )
				. self::cell( 'D' . $r, $category['total'], self::MONEY, $sheet . 'D' . ( $last + 1 ) );
			$sums[0]  += $count;
			$sums[1]  += $category['missing'];
			$sums[2]  += $category['total'];
		}
		$last      = count( $summary );
		$r         = $last + 1;
		$summary[] = self::cell( 'A' . $r, $total, self::BOLD )
			. self::cell( 'B' . $r, $sums[0], self::BOLD, "SUM(B2:B{$last})" )
			. self::cell( 'C' . $r, $sums[1], self::BOLD, "SUM(C2:C{$last})" )
			. self::cell( 'D' . $r, $sums[2], self::BOLD_MONEY, "SUM(D2:D{$last})" );
		$summary[] = '';
		/* translators: %s: date. */
		$summary[] = self::cell( 'A' . ( $r + 2 ), sprintf( __( 'Made on %s', 'sharing-club' ), current_time( 'm/d/y' ) ) );

		return array( __( 'Summary', 'sharing-club' ) => self::sheet( array( 24, 12, 24, 16 ), $summary ) ) + $details;
	}

	/**
	 * Styles of the Excel file: plain, bold, dollars and bold dollars.
	 *
	 * @return string XML.
	 */
	private static function styles() {
		return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
			. '<numFmts count="1"><numFmt numFmtId="164" formatCode="&quot;$&quot;#,##0.00"/></numFmts>'
			. '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
			. '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
			. '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
			. '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
			. '<cellXfs count="4"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
			. '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
			. '<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
			. '<xf numFmtId="164" fontId="1" fillId="0" borderId="0" xfId="0" applyNumberFormat="1" applyFont="1"/></cellXfs>'
			. '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
	}

	/**
	 * Write the Excel file.
	 *
	 * @param string $path Where to put it.
	 * @return bool Whether it worked.
	 */
	public static function export( $path ) {
		$zip = new ZipArchive();
		if ( true !== $zip->open( $path, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
			return false;
		}
		$head  = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
		$rels  = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
		$pack  = 'http://schemas.openxmlformats.org/package/2006/';
		$mime  = 'application/vnd.openxmlformats-officedocument.spreadsheetml.';
		$types = '';
		$list  = '';
		$links = '';
		$files = array();
		$n     = 0;
		foreach ( self::sheets() as $name => $xml ) {
			++$n;
			$files[ "xl/worksheets/sheet{$n}.xml" ] = $xml;

			$types .= '<Override PartName="/xl/worksheets/sheet' . $n . '.xml" ContentType="' . $mime . 'worksheet+xml"/>';
			$list  .= '<sheet name="' . self::xml( $name ) . '" sheetId="' . $n . '" r:id="rId' . $n . '"/>';
			$links .= '<Relationship Id="rId' . $n . '" Type="' . $rels . '/worksheet" Target="worksheets/sheet' . $n . '.xml"/>';
		}
		$files['xl/styles.xml']              = self::styles();
		$files['xl/workbook.xml']            = $head . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="' . $rels . '"><sheets>' . $list . '</sheets><calcPr calcId="191029" fullCalcOnLoad="1"/></workbook>';
		$files['xl/_rels/workbook.xml.rels'] = $head . '<Relationships xmlns="' . $pack . 'relationships">' . $links . '<Relationship Id="rId' . ( $n + 1 ) . '" Type="' . $rels . '/styles" Target="styles.xml"/></Relationships>';
		$files['_rels/.rels']                = $head . '<Relationships xmlns="' . $pack . 'relationships"><Relationship Id="rId1" Type="' . $rels . '/officeDocument" Target="xl/workbook.xml"/></Relationships>';

		$types = $head . '<Types xmlns="' . $pack . 'content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
			. '<Override PartName="/xl/workbook.xml" ContentType="' . $mime . 'sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="' . $mime . 'styles+xml"/>' . $types . '</Types>';

		$ok = $zip->addFromString( '[Content_Types].xml', $types );
		foreach ( $files as $name => $xml ) {
			$ok = $ok && $zip->addFromString( $name, $xml );
		}
		return $zip->close() && $ok;
	}

	/* ------------------------------------------------------------------
	 * Admin page
	 * ------------------------------------------------------------------ */

	/**
	 * Add TAAS Loan Program > Asset Inventory.
	 */
	public static function add_menu() {
		add_submenu_page(
			'edit.php?post_type=shared_item',
			__( 'Asset Inventory', 'sharing-club' ),
			__( 'Asset Inventory', 'sharing-club' ),
			TAAS_Loan_Access::CAP,
			self::PAGE,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Make the Excel file and download it.
	 */
	public static function handle_download() {
		TAAS_Loan_Equipment::check( self::DOWNLOAD );
		if ( ! class_exists( 'ZipArchive' ) ) {
			wp_die( esc_html__( 'This server can\'t make Excel files. Ask your web host to turn on the PHP zip extension.', 'sharing-club' ) );
		}
		$path = wp_tempnam( 'taas-asset-inventory' );
		register_shutdown_function(
			static function () use ( $path ) {
				if ( $path && is_file( $path ) ) {
					wp_delete_file( $path );
				}
			}
		);
		if ( ! $path || ! self::export( $path ) ) {
			wp_die( esc_html__( 'The Excel file could not be made. The server may be out of disk space.', 'sharing-club' ) );
		}
		clearstatcache();
		while ( ob_get_level() ) {
			ob_end_clean();
		}
		nocache_headers();
		header( 'Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' );
		header( 'Content-Disposition: attachment; filename="taas-asset-inventory-' . current_time( 'Y-m-d' ) . '.xlsx"' );
		header( 'Content-Length: ' . filesize( $path ) );
		header( 'X-Content-Type-Options: nosniff' );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- streams the file.
		exit;
	}

	/**
	 * Show the Asset Inventory page.
	 */
	public static function render_page() {
		if ( ! current_user_can( TAAS_Loan_Access::CAP ) ) {
			return;
		}
		$categories = self::categories();
		$missing    = array_sum( array_column( $categories, 'missing' ) );

		echo '<div class="wrap"><h1>' . esc_html__( 'Asset Inventory', 'sharing-club' ) . '</h1>';
		echo '<p>' . esc_html__( 'What the telescopes, eyepieces and accessories are worth, from the values on the Equipment page.', 'sharing-club' ) . '</p>';
		echo '<table class="widefat striped" style="max-width:700px"><thead><tr>';
		echo '<th scope="col">' . esc_html__( 'Category', 'sharing-club' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Items', 'sharing-club' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Items without a value', 'sharing-club' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Total value', 'sharing-club' ) . '</th></tr></thead><tbody>';
		$items = 0;
		foreach ( $categories as $type => $category ) {
			$items += count( $category['rows'] );
			$url    = admin_url( 'edit.php?post_type=shared_item&page=' . TAAS_Loan_Equipment::PAGE . '&type=' . $type );
			echo '<tr><th scope="row"><a href="' . esc_url( $url ) . '">' . esc_html( $category['name'] ) . '</a></th>';
			echo '<td>' . esc_html( number_format_i18n( count( $category['rows'] ) ) ) . '</td>';
			echo '<td>' . esc_html( number_format_i18n( $category['missing'] ) ) . '</td>';
			echo '<td>' . esc_html( TAAS_Loan_Equipment::money( $category['total'] ) ) . '</td></tr>';
		}
		echo '</tbody><tfoot><tr><th scope="row"><strong>' . esc_html__( 'Total', 'sharing-club' ) . '</strong></th>';
		echo '<td><strong>' . esc_html( number_format_i18n( $items ) ) . '</strong></td>';
		echo '<td><strong>' . esc_html( number_format_i18n( $missing ) ) . '</strong></td>';
		echo '<td><strong>' . esc_html( TAAS_Loan_Equipment::money( array_sum( array_column( $categories, 'total' ) ) ) ) . '</strong></td></tr></tfoot></table>';
		if ( $missing ) {
			echo '<p>' . esc_html__( 'Items without a value aren\'t in the totals. Add their values on the Equipment page.', 'sharing-club' ) . '</p>';
		}

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( self::DOWNLOAD ) . '">';
		wp_nonce_field( self::DOWNLOAD );
		submit_button( __( 'Download Excel file', 'sharing-club' ) );
		echo '</form>';
		echo '<p class="description">' . esc_html__( 'The file has these totals, and a sheet for each category listing every item and its value.', 'sharing-club' ) . '</p></div>';
	}
}

TAAS_Loan_Assets::init();
