<?php
/**
 * Archive: export all loan program data to one file, and import it again.
 *
 * The file is a .zip with archive.json (packages, categories, loans, wait lists, package
 * history, equipment, inventory sheets, settings) and, if wanted, the pictures.
 *
 * Importing replaces the data on the website with the archive's. Pictures go first and
 * can be picked up again if that is interrupted; everything else is one database
 * transaction, so if something fails the website stays as it was. No emails are sent.
 *
 * Admin page: TAAS Loan Program > Archive
 * WP-CLI:     wp taas-loan export [<file>] [--without-pictures]
 *             wp taas-loan import <file> [--yes]
 *
 * @package TAAS_Loan_Program
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Exports and imports archives.
 */
class TAAS_Loan_Archive {

	/** Admin page slug. */
	const PAGE = 'taas-loan-archive';

	/** Form action and nonce names. */
	const EXPORT = 'taas_loan_export';
	const IMPORT = 'taas_loan_import';

	/** What to type to confirm an import. */
	const CONFIRM = 'REPLACE';

	/** Marks archive files, and the version of their layout. */
	const FORMAT  = 'taas-loan-archive';
	const VERSION = 1;

	/** Name of the data file inside the archive, and the most it may unpack to. */
	const DATA      = 'archive.json';
	const MAX_BYTES = 104857600;

	/** Post meta on pictures brought in from an archive: the file's SHA-1. */
	const PICTURE_META = '_taas_archive_sha1';

	const POST_TYPE = 'shared_item';
	const TAXONOMY  = 'shared_item_category';

	/** Lists every archive has. */
	const LISTS = array( 'members', 'pictures', 'categories', 'packages', 'loans', 'equipment', 'history', 'inventory' );

	/** Loan columns, besides the package and member. */
	const LOAN_COLUMNS = array( 'comment_type', 'comment_approved', 'comment_author', 'comment_author_email', 'comment_content', 'comment_date', 'comment_date_gmt', 'comment_karma', 'comment_agent' );

	/** Equipment columns. */
	const EQUIPMENT_COLUMNS = array( 'equipment_id', 'type', 'description', 'package', 'value', 'aperture_in', 'aperture_mm', 'focal_length', 'focal_ratio', 'focuser', 'comment' );

	/** Package history columns, besides the loan. */
	const HISTORY_COLUMNS = array( 'package', 'title', 'from_date', 'to_date', 'name' );

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ) );
		add_action( 'admin_post_' . self::EXPORT, array( __CLASS__, 'handle_export' ) );
		add_action( 'admin_post_' . self::IMPORT, array( __CLASS__, 'handle_import' ) );

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			WP_CLI::add_command( 'taas-loan export', array( __CLASS__, 'cli_export' ) );
			WP_CLI::add_command( 'taas-loan import', array( __CLASS__, 'cli_import' ) );
		}
	}

	/* ------------------------------------------------------------------
	 * Exporting
	 * ------------------------------------------------------------------ */

	/**
	 * Meta of a post, term or comment, without WordPress's editing notes.
	 *
	 * @param string $type 'post', 'term' or 'comment'.
	 * @param int    $id   ID.
	 * @return array<string,array> Key => values.
	 */
	private static function meta( $type, $id ) {
		$out = array();
		foreach ( (array) get_metadata( $type, $id ) as $key => $values ) {
			if ( ! in_array( $key, array( '_edit_lock', '_edit_last' ), true ) ) {
				$out[ $key ] = array_map( 'maybe_unserialize', $values );
			}
		}
		return $out;
	}

	/**
	 * IDs of the pictures used in a description.
	 *
	 * @param string $content Description.
	 * @return int[]
	 */
	private static function pictures_in( $content ) {
		$ids = array();
		if ( preg_match_all( '/\[gallery[^\]]*\bids=["\']([\d,\s]+)["\']/', $content, $found ) ) {
			$ids = explode( ',', implode( ',', $found[1] ) );
		}
		if ( preg_match_all( '/\bwp-image-(\d+)/', $content, $found ) ) {
			$ids = array_merge( $ids, $found[1] );
		}
		return array_map( 'intval', $ids );
	}

	/**
	 * Everything in the loan program.
	 *
	 * @return array
	 */
	public static function data() {
		global $wpdb;
		$data = array(
			'format'  => self::FORMAT,
			'version' => self::VERSION,
			'site'    => home_url(),
			'created' => current_time( 'mysql' ),
		) + array_fill_keys( self::LISTS, array() );

		$pictures = array();
		$members  = array();

		$terms = get_terms(
			array(
				'taxonomy'   => self::TAXONOMY,
				'hide_empty' => false,
				'orderby'    => 'term_id',
			)
		);
		foreach ( is_wp_error( $terms ) ? array() : $terms as $term ) {
			$meta                 = self::meta( 'term', $term->term_id );
			$data['categories'][] = array(
				'id'          => $term->term_id,
				'name'        => $term->name,
				'slug'        => $term->slug,
				'description' => $term->description,
				'parent'      => $term->parent,
				'meta'        => $meta,
			);
			$pictures[]           = (int) get_term_meta( $term->term_id, TAAS_Loan_Shortcodes::TERM_IMAGE, true );
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$posts = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->posts} WHERE post_type = %s AND post_status != 'auto-draft' ORDER BY ID", self::POST_TYPE ) );
		foreach ( $posts as $post ) {
			$data['packages'][] = array(
				'id'         => (int) $post->ID,
				'title'      => $post->post_title,
				'slug'       => $post->post_name,
				'content'    => $post->post_content,
				'excerpt'    => $post->post_excerpt,
				'status'     => $post->post_status,
				'password'   => $post->post_password,
				'date'       => $post->post_date,
				'date_gmt'   => $post->post_date_gmt,
				'order'      => (int) $post->menu_order,
				'author'     => (int) $post->post_author,
				'categories' => array_map( 'intval', wp_get_object_terms( $post->ID, self::TAXONOMY, array( 'fields' => 'ids' ) ) ),
				'meta'       => self::meta( 'post', $post->ID ),
			);
			$pictures[]         = (int) get_post_meta( $post->ID, '_thumbnail_id', true );
			$pictures           = array_merge( $pictures, self::pictures_in( $post->post_content ) );
			$members[]          = (int) $post->post_author;
		}

		$loans = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->comments} WHERE comment_type IN ('lending', %s) ORDER BY comment_ID", TAAS_Loan_Waitlist::TYPE ), ARRAY_A );
		foreach ( $loans as $loan ) {
			$data['loans'][] = array(
				'id'      => (int) $loan['comment_ID'],
				'package' => (int) $loan['comment_post_ID'],
				'member'  => (int) $loan['user_id'],
				'meta'    => self::meta( 'comment', $loan['comment_ID'] ),
			) + array_intersect_key( $loan, array_flip( self::LOAN_COLUMNS ) );
			$members[]       = (int) $loan['user_id'];
		}

		// Pictures uploaded to a package, and others the loan program uses.
		$attached = $wpdb->get_col( $wpdb->prepare( "SELECT a.ID FROM {$wpdb->posts} a INNER JOIN {$wpdb->posts} p ON p.ID = a.post_parent WHERE a.post_type = 'attachment' AND p.post_type = %s", self::POST_TYPE ) );
		// phpcs:enable
		$pictures = array_unique( array_filter( array_merge( $pictures, array_map( 'intval', $attached ) ) ) );
		sort( $pictures );
		foreach ( $pictures as $id ) {
			$post = get_post( $id );
			if ( $post && 'attachment' === $post->post_type ) {
				$data['pictures'][] = array(
					'id'          => $id,
					'package'     => (int) $post->post_parent,
					'title'       => $post->post_title,
					'caption'     => $post->post_excerpt,
					'description' => $post->post_content,
					'alt'         => (string) get_post_meta( $id, '_wp_attachment_image_alt', true ),
					'url'         => (string) wp_get_attachment_url( $id ),
				);
			}
		}

		foreach ( array_unique( array_filter( $members ) ) as $id ) {
			$user = get_userdata( $id );
			if ( $user ) {
				$data['members'][] = array(
					'id'    => $id,
					'login' => $user->user_login,
					'email' => $user->user_email,
					'name'  => $user->display_name,
				);
			}
		}

		foreach ( TAAS_Loan_Equipment::all() as $row ) {
			$data['equipment'][] = array_intersect_key( $row, array_flip( self::EQUIPMENT_COLUMNS ) );
		}
		foreach ( TAAS_Loan_History::all() as $row ) {
			$data['history'][] = array( 'loan' => (int) $row['lending_id'] ) + array_intersect_key( $row, array_flip( self::HISTORY_COLUMNS ) );
		}
		foreach ( TAAS_Loan_Inventory::all() as $number => $items ) {
			$data['inventory'][] = array(
				'package' => (string) $number,
				'items'   => $items,
			);
		}

		$data['settings'] = (array) get_option( 'scwp_options', array() );
		$data['heading']  = (string) get_option( TAAS_Loan_Inventory::HEADING_OPTION, '' );
		return $data;
	}

	/**
	 * Make an archive file.
	 *
	 * @param string $path          Where to put it. Replaced if it exists.
	 * @param bool   $with_pictures Include the picture files.
	 * @return array|WP_Error 'counts', and 'missing' (names of pictures whose file is gone).
	 */
	public static function export( $path, $with_pictures = true ) {
		if ( ! class_exists( 'ZipArchive' ) ) {
			return self::no_zip();
		}
		self::no_time_limit();
		$failed = new WP_Error( 'taas_archive_write', __( 'The archive could not be made. The server may be out of disk space.', 'sharing-club' ) );
		$data   = self::data();
		$zip    = new ZipArchive();
		if ( true !== $zip->open( $path, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
			return $failed;
		}
		$missing = array();
		foreach ( $data['pictures'] as $i => $picture ) {
			$file = (string) get_attached_file( $picture['id'] );
			if ( '' === $file || ! is_file( $file ) || ! is_readable( $file ) ) {
				$missing[] = $picture['title'];
				continue;
			}
			$name                          = 'pictures/' . $picture['id'] . '-' . sanitize_file_name( basename( $file ) );
			$data['pictures'][ $i ]['sha1'] = sha1_file( $file );
			$data['pictures'][ $i ]['file'] = $name;
			if ( $with_pictures ) {
				$zip->addFile( $file, $name );
				// Pictures are compressed already.
				$zip->setCompressionName( $name, ZipArchive::CM_STORE );
			}
		}
		$json = wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		if ( ! $json || ! $zip->addFromString( self::DATA, $json ) || ! $zip->close() ) {
			return $failed;
		}
		return array(
			'counts'  => self::counts( $data ),
			'missing' => $missing,
		);
	}

	/**
	 * How much of each thing an archive has.
	 *
	 * @param array $data Archive data.
	 * @return array<string,int>
	 */
	private static function counts( array $data ) {
		return array_map( 'count', array_intersect_key( $data, array_flip( self::LISTS ) ) );
	}

	/**
	 * Counts in words.
	 *
	 * @param array<string,int> $n From counts().
	 * @return string
	 */
	private static function summary( array $n ) {
		return sprintf(
			/* translators: 1: packages, 2: categories, 3: loan records, 4: package history lines, 5: pieces of equipment, 6: inventory sheets, 7: pictures. */
			__( '%1$d packages, %2$d categories, %3$d loan and wait list records, %4$d package history lines, %5$d pieces of equipment, %6$d inventory sheets and %7$d pictures', 'sharing-club' ),
			$n['packages'],
			$n['categories'],
			$n['loans'],
			$n['history'],
			$n['equipment'],
			$n['inventory'],
			$n['pictures']
		);
	}

	/**
	 * Error for servers without the zip extension.
	 *
	 * @return WP_Error
	 */
	private static function no_zip() {
		return new WP_Error( 'taas_archive_zip', __( 'This server cannot make or read archives. Ask your web host to turn on the PHP "zip" extension.', 'sharing-club' ) );
	}

	/**
	 * Keep going, even if it takes long or the browser is closed.
	 */
	private static function no_time_limit() {
		ignore_user_abort( true );
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 0 );
		}
	}

	/* ------------------------------------------------------------------
	 * Importing
	 * ------------------------------------------------------------------ */

	/**
	 * Read and check an archive's data.
	 *
	 * @param ZipArchive $zip Open archive.
	 * @return array|WP_Error
	 */
	private static function read( ZipArchive $zip ) {
		$wrong = new WP_Error( 'taas_archive_format', __( 'This is not a TAAS Loan Program archive, or it is damaged. Nothing was changed.', 'sharing-club' ) );
		$stat  = $zip->statName( self::DATA );
		if ( ! $stat || $stat['size'] > self::MAX_BYTES ) {
			return $wrong;
		}
		$data = json_decode( (string) $zip->getFromName( self::DATA ), true );
		if ( ! is_array( $data ) || ! isset( $data['format'], $data['version'] ) || self::FORMAT !== $data['format'] ) {
			return $wrong;
		}
		if ( (int) $data['version'] > self::VERSION ) {
			return new WP_Error( 'taas_archive_version', __( 'This archive was made by a newer version of the plugin. Update the plugin first. Nothing was changed.', 'sharing-club' ) );
		}
		foreach ( self::LISTS as $list ) {
			if ( ! isset( $data[ $list ] ) || ! is_array( $data[ $list ] ) || count( array_filter( $data[ $list ], 'is_array' ) ) !== count( $data[ $list ] ) ) {
				return $wrong;
			}
		}
		$needs = array(
			'members'    => array( 'id', 'login', 'email', 'name' ),
			'pictures'   => array( 'id', 'package', 'title', 'caption', 'description', 'alt', 'url' ),
			'categories' => array( 'id', 'name', 'slug', 'description', 'parent', 'meta' ),
			'packages'   => array( 'id', 'title', 'slug', 'content', 'excerpt', 'status', 'password', 'date', 'date_gmt', 'order', 'author', 'categories', 'meta' ),
			'loans'      => array_merge( array( 'id', 'package', 'member', 'meta' ), self::LOAN_COLUMNS ),
			'equipment'  => self::EQUIPMENT_COLUMNS,
			'history'    => array_merge( array( 'loan' ), self::HISTORY_COLUMNS ),
			'inventory'  => array( 'package', 'items' ),
		);
		foreach ( $needs as $list => $keys ) {
			foreach ( $data[ $list ] as $row ) {
				foreach ( $keys as $key ) {
					$is_list = in_array( $key, array( 'meta', 'categories', 'items' ), true );
					if ( ! array_key_exists( $key, $row ) || is_array( $row[ $key ] ) !== $is_list ) {
						return $wrong;
					}
				}
			}
		}
		return $data;
	}

	/**
	 * Match the archive's members to accounts on this website: the same account, or else the same email.
	 *
	 * @param array[] $members Members.
	 * @return array<int,int> ID in the archive => user ID.
	 */
	private static function match_members( array $members ) {
		$out = array();
		foreach ( $members as $member ) {
			$same = get_userdata( (int) $member['id'] );
			if ( $same && ( $same->user_login === $member['login'] || 0 === strcasecmp( $same->user_email, $member['email'] ) ) ) {
				$out[ (int) $member['id'] ] = $same->ID;
				continue;
			}
			$user = is_email( $member['email'] ) ? get_user_by( 'email', $member['email'] ) : false;
			if ( $user ) {
				$out[ (int) $member['id'] ] = $user->ID;
			}
		}
		return $out;
	}

	/**
	 * Find a picture in the Media Library.
	 *
	 * @param array $picture Picture from the archive.
	 * @return int Attachment ID, or 0.
	 */
	private static function find_picture( array $picture ) {
		if ( empty( $picture['sha1'] ) || ! is_string( $picture['sha1'] ) ) {
			return 0;
		}
		$file = 'attachment' === get_post_type( (int) $picture['id'] ) ? (string) get_attached_file( (int) $picture['id'] ) : '';
		if ( '' !== $file && is_file( $file ) && sha1_file( $file ) === $picture['sha1'] ) {
			return (int) $picture['id'];
		}
		$found = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_key'       => self::PICTURE_META, // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'     => $picture['sha1'], // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		return $found && is_file( (string) get_attached_file( $found[0] ) ) ? (int) $found[0] : 0;
	}

	/**
	 * Put a picture from the archive in the Media Library.
	 *
	 * @param ZipArchive $zip     Open archive.
	 * @param array      $picture Picture.
	 * @return int Attachment ID, or 0 if it isn't in the archive or isn't a picture.
	 */
	private static function add_picture( ZipArchive $zip, array $picture ) {
		$name = isset( $picture['file'] ) && is_string( $picture['file'] ) ? $picture['file'] : '';
		if ( ! preg_match( '#^pictures/\d+-([^/\\\\]+)$#', $name, $match ) || false === $zip->locateName( $name ) ) {
			return 0;
		}
		$type = wp_check_filetype( $match[1] );
		$temp = wp_tempnam( $match[1] );
		$from = $zip->getStream( $name );
		if ( ! $temp || ! $from || 0 !== strpos( (string) $type['type'], 'image/' ) ) {
			return 0;
		}
		// phpcs:disable WordPress.WP.AlternativeFunctions -- streams the file, however big it is.
		$to = fopen( $temp, 'wb' );
		stream_copy_to_stream( $from, $to );
		fclose( $to );
		fclose( $from );
		// phpcs:enable
		$sha1 = sha1_file( $temp );
		// Checks that it really is a picture, and makes the smaller sizes.
		$id = media_handle_sideload(
			array(
				'name'     => $match[1],
				'tmp_name' => $temp,
			),
			0,
			null,
			array(
				'post_title'   => wp_slash( sanitize_text_field( $picture['title'] ) ),
				'post_excerpt' => wp_slash( wp_kses_post( $picture['caption'] ) ),
				'post_content' => wp_slash( wp_kses_post( $picture['description'] ) ),
			)
		);
		if ( is_wp_error( $id ) ) {
			if ( is_file( $temp ) ) {
				wp_delete_file( $temp );
			}
			return 0;
		}
		update_post_meta( $id, '_wp_attachment_image_alt', wp_slash( sanitize_text_field( $picture['alt'] ) ) );
		update_post_meta( $id, self::PICTURE_META, $sha1 );
		return (int) $id;
	}

	/**
	 * Point a description at this website's copies of the pictures.
	 *
	 * @param string         $content  Description.
	 * @param array<int,int> $pictures ID in the archive => attachment ID.
	 * @param array[]        $list     Pictures from the archive.
	 * @return string
	 */
	private static function relink( $content, array $pictures, array $list ) {
		$content = preg_replace_callback(
			'/(\[gallery[^\]]*\bids=["\'])([\d,\s]+)(["\'])/',
			static function ( $m ) use ( $pictures ) {
				$ids = array();
				foreach ( array_map( 'intval', explode( ',', $m[2] ) ) as $id ) {
					if ( isset( $pictures[ $id ] ) ) {
						$ids[] = $pictures[ $id ];
					}
				}
				return $m[1] . implode( ',', $ids ) . $m[3];
			},
			$content
		);
		// Image blocks have the ID in their settings and in the image's class.
		$content = preg_replace_callback(
			'/(<!-- wp:image \{[^>]*?"id":|\bwp-image-)(\d+)/',
			static function ( $m ) use ( $pictures ) {
				return $m[1] . ( isset( $pictures[ (int) $m[2] ] ) ? $pictures[ (int) $m[2] ] : $m[2] );
			},
			$content
		);
		foreach ( $list as $picture ) {
			$new = isset( $pictures[ (int) $picture['id'] ] ) ? (string) wp_get_attachment_url( $pictures[ (int) $picture['id'] ] ) : '';
			if ( '' !== $new && '' !== $picture['url'] && $new !== $picture['url'] ) {
				// Without the extension, so it also changes the smaller sizes (photo-300x200.jpg).
				$old     = preg_replace( '/\.\w+$/', '', $picture['url'] );
				$new     = preg_replace( '/\.\w+$/', '', $new );
				$content = preg_replace_callback(
					'/' . preg_quote( $old, '/' ) . '(?=(?:-\d+x\d+)?\.\w)/',
					static function () use ( $new ) {
						return $new;
					},
					$content
				);
			}
		}
		return $content;
	}

	/**
	 * Add meta from the archive.
	 *
	 * @param string $type 'post', 'term' or 'comment'.
	 * @param int    $id   ID.
	 * @param array  $meta Key => values.
	 */
	private static function add_meta( $type, $id, array $meta ) {
		foreach ( $meta as $key => $values ) {
			delete_metadata( $type, $id, wp_slash( (string) $key ) );
			foreach ( (array) $values as $value ) {
				add_metadata( $type, $id, wp_slash( (string) $key ), wp_slash( $value ) );
			}
		}
	}

	/**
	 * Stop the import, which undoes it.
	 *
	 * @param mixed $result Result of a WordPress or database call.
	 * @return mixed The result, if it's fine.
	 * @throws RuntimeException If it isn't.
	 */
	private static function must( $result ) {
		if ( is_wp_error( $result ) || false === $result ) {
			global $wpdb;
			throw new RuntimeException( is_wp_error( $result ) ? $result->get_error_message() : $wpdb->last_error ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- escaped where it's shown.
		}
		return $result;
	}

	/**
	 * Replace the loan program's data with an archive.
	 *
	 * @param string $path Archive file.
	 * @return array|WP_Error 'counts' and 'warnings'.
	 */
	public static function import( $path ) {
		global $wpdb;
		if ( ! class_exists( 'ZipArchive' ) ) {
			return self::no_zip();
		}
		$zip = new ZipArchive();
		if ( true !== $zip->open( $path ) ) {
			return new WP_Error( 'taas_archive_open', __( 'This file could not be opened. Choose a .zip archive made with Export. Nothing was changed.', 'sharing-club' ) );
		}
		$data = self::read( $zip );
		if ( is_wp_error( $data ) ) {
			$zip->close();
			return $data;
		}
		self::no_time_limit();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $wpdb->prefix . self::IMPORT ) ) ) {
			$zip->close();
			return new WP_Error( 'taas_archive_busy', __( 'Another import is still running. Wait for it to finish.', 'sharing-club' ) );
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';

		// Nothing is replaced yet: this only adds pictures that aren't in the Media Library.
		$pictures = array();
		$missing  = array();
		foreach ( $data['pictures'] as $picture ) {
			$id = self::find_picture( $picture );
			$id = $id ? $id : self::add_picture( $zip, $picture );
			if ( $id ) {
				$pictures[ (int) $picture['id'] ] = $id;
			} else {
				$missing[] = $picture['title'];
			}
		}
		$zip->close();

		$wpdb->query( 'START TRANSACTION' );
		try {
			$warnings = self::replace( $data, $pictures );
			$wpdb->query( 'COMMIT' );
			$result = array(
				'counts'   => array( 'pictures' => count( $pictures ) ) + self::counts( $data ),
				'warnings' => $warnings,
			);
			if ( $missing ) {
				/* translators: %s: names of pictures. */
				$result['warnings'][] = sprintf( __( 'These pictures are not in the archive or the Media Library, or could not be added: %s', 'sharing-club' ), implode( ', ', $missing ) );
			}
		} catch ( Throwable $error ) {
			$wpdb->query( 'ROLLBACK' );
			/* translators: %s: error message. */
			$result = new WP_Error( 'taas_archive_failed', sprintf( __( 'The import failed, so the data was left as it was. %s', 'sharing-club' ), $error->getMessage() ) );
		}
		wp_cache_flush();
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $wpdb->prefix . self::IMPORT ) );
		// phpcs:enable
		return $result;
	}

	/**
	 * Delete the current data and add the archive's. Runs inside a transaction.
	 *
	 * @param array          $data     Archive data.
	 * @param array<int,int> $pictures ID in the archive => attachment ID.
	 * @return string[] Warnings.
	 * @throws RuntimeException If something can't be saved.
	 */
	private static function replace( array $data, array $pictures ) {
		global $wpdb;
		$warnings = array();
		$members  = self::match_members( $data['members'] );
		$names    = array_column( $data['members'], 'name', 'id' );

		TAAS_Loan_Reset::reset( false );
		// Or the starting categories would be added to the archive's.
		update_option( 'taas_loan_default_categories', 1 );

		// Categories, in their old order: the website shows them in the order they were added.
		$terms = array();
		foreach ( $data['categories'] as $category ) {
			$term = self::must( wp_insert_term( wp_slash( $category['name'] ), self::TAXONOMY, array( 'slug' => $category['slug'] ) ) );

			$terms[ (int) $category['id'] ] = (int) $term['term_id'];
		}
		foreach ( $data['categories'] as $category ) {
			$id     = $terms[ (int) $category['id'] ];
			$parent = isset( $terms[ (int) $category['parent'] ] ) ? $terms[ (int) $category['parent'] ] : 0;
			// phpcs:disable WordPress.DB.DirectDatabaseQuery
			self::must(
				$wpdb->update(
					$wpdb->term_taxonomy,
					array(
						'parent'      => $parent,
						'description' => wp_kses_post( $category['description'] ),
					),
					array(
						'term_id'  => $id,
						'taxonomy' => self::TAXONOMY,
					)
				)
			);
			// phpcs:enable
			$image = TAAS_Loan_Shortcodes::TERM_IMAGE;
			if ( isset( $category['meta'][ $image ][0] ) ) {
				$old                        = (int) $category['meta'][ $image ][0];
				$category['meta'][ $image ] = isset( $pictures[ $old ] ) ? array( $pictures[ $old ] ) : array();
			}
			self::add_meta( 'term', $id, $category['meta'] );
		}
		clean_term_cache( array_values( $terms ), self::TAXONOMY );

		// Packages.
		$packages = array();
		foreach ( $data['packages'] as $package ) {
			$old = (int) $package['id'];
			$id  = self::must(
				wp_insert_post(
					wp_slash(
						array(
							// Keeps its old ID, and so its links, if that's free.
							'import_id'     => $old,
							'post_type'     => self::POST_TYPE,
							'post_title'    => $package['title'],
							'post_name'     => $package['slug'],
							'post_content'  => self::relink( $package['content'], $pictures, $data['pictures'] ),
							'post_excerpt'  => $package['excerpt'],
							'post_status'   => $package['status'],
							'post_password' => $package['password'],
							'post_date'     => $package['date'],
							'post_date_gmt' => $package['date_gmt'],
							'menu_order'    => (int) $package['order'],
							'post_author'   => isset( $members[ (int) $package['author'] ] ) ? $members[ (int) $package['author'] ] : get_current_user_id(),
						)
					),
					true
				)
			);

			$packages[ $old ] = $id;
			if ( isset( $package['meta']['_thumbnail_id'][0] ) ) {
				$thumb                            = (int) $package['meta']['_thumbnail_id'][0];
				$package['meta']['_thumbnail_id'] = isset( $pictures[ $thumb ] ) ? array( $pictures[ $thumb ] ) : array();
			}
			self::add_meta( 'post', $id, $package['meta'] );
			self::must( wp_set_object_terms( $id, array_values( array_intersect_key( $terms, array_flip( array_map( 'intval', $package['categories'] ) ) ) ), self::TAXONOMY ) );
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		foreach ( $data['pictures'] as $picture ) {
			if ( isset( $pictures[ (int) $picture['id'] ], $packages[ (int) $picture['package'] ] ) ) {
				self::must( $wpdb->update( $wpdb->posts, array( 'post_parent' => $packages[ (int) $picture['package'] ] ), array( 'ID' => $pictures[ (int) $picture['id'] ] ) ) );
			}
		}

		// Loans and wait lists, oldest first: the newest is a package's current loan, and the oldest is first in line.
		$loans    = array();
		$unlinked = array();
		$left_out = array();
		foreach ( $data['loans'] as $loan ) {
			$member  = (int) $loan['member'];
			$user_id = isset( $members[ $member ] ) ? $members[ $member ] : 0;
			$name    = isset( $names[ $member ] ) ? $names[ $member ] : $loan['comment_author'];
			$waiting = TAAS_Loan_Waitlist::TYPE === $loan['comment_type'];
			if ( ! isset( $packages[ (int) $loan['package'] ] ) || ! in_array( $loan['comment_type'], array( 'lending', TAAS_Loan_Waitlist::TYPE ), true ) ) {
				continue;
			}
			if ( ! $user_id && $waiting ) {
				$left_out[] = $name;
				continue;
			}
			$row                     = array_intersect_key( $loan, array_flip( self::LOAN_COLUMNS ) );
			$row['comment_content']  = wp_kses_post( (string) $row['comment_content'] );
			$row['comment_agent']    = sanitize_text_field( (string) $row['comment_agent'] );
			$row['comment_author']   = sanitize_text_field( (string) $row['comment_author'] );
			$row['comment_karma']    = (int) $row['comment_karma'];
			$row['comment_post_ID']  = $packages[ (int) $loan['package'] ];
			$row['user_id']          = $user_id;
			if ( ! $user_id && $member ) {
				// Shown on Package Status instead of the account.
				$row['comment_author'] = sanitize_text_field( $name );
				$unlinked[]            = $name;
			}
			self::must( $wpdb->insert( $wpdb->comments, $row ) );
			$id = (int) $wpdb->insert_id;

			$loans[ (int) $loan['id'] ] = $id;
			self::add_meta( 'comment', $id, $loan['meta'] );
		}
		if ( $unlinked ) {
			/* translators: %s: names. */
			$warnings[] = sprintf( __( 'No account on this website has the email address of these members, so their loans only have their name: %s', 'sharing-club' ), implode( ', ', array_unique( $unlinked ) ) );
		}
		if ( $left_out ) {
			/* translators: %s: names. */
			$warnings[] = sprintf( __( 'No account on this website has the email address of these members, so they were left off the wait lists: %s', 'sharing-club' ), implode( ', ', array_unique( $left_out ) ) );
		}

		foreach ( $data['equipment'] as $row ) {
			self::must( $wpdb->insert( TAAS_Loan_Equipment::table(), self::clean_row( $row, self::EQUIPMENT_COLUMNS ) ) );
		}
		foreach ( $data['history'] as $row ) {
			$loan = isset( $loans[ (int) $row['loan'] ] ) ? $loans[ (int) $row['loan'] ] : null;
			self::must( $wpdb->insert( TAAS_Loan_History::table(), self::clean_row( $row, self::HISTORY_COLUMNS ) + array( 'lending_id' => $loan ) ) );
		}
		foreach ( $data['inventory'] as $sheet ) {
			$items = array_map( array( 'TAAS_Loan_Inventory', 'clean' ), array_filter( $sheet['items'], 'is_array' ) );
			self::must( TAAS_Loan_Inventory::set( sanitize_text_field( (string) $sheet['package'] ), $items ) );
		}
		// phpcs:enable

		if ( isset( $data['settings'] ) && is_array( $data['settings'] ) ) {
			update_option( 'scwp_options', SCWP_Theme_Options::sanitize( $data['settings'] ) );
		}
		if ( isset( $data['heading'] ) && is_string( $data['heading'] ) && '' !== $data['heading'] ) {
			update_option( TAAS_Loan_Inventory::HEADING_OPTION, sanitize_textarea_field( $data['heading'] ), false );
		} else {
			delete_option( TAAS_Loan_Inventory::HEADING_OPTION );
		}
		return $warnings;
	}

	/**
	 * Some columns of a row as clean text. Empty stays empty.
	 *
	 * @param array    $row     Row.
	 * @param string[] $columns Columns.
	 * @return array<string,string|null>
	 */
	private static function clean_row( array $row, array $columns ) {
		$out = array();
		foreach ( $columns as $column ) {
			$out[ $column ] = null === $row[ $column ] ? null : sanitize_text_field( (string) $row[ $column ] );
		}
		return $out;
	}

	/* ------------------------------------------------------------------
	 * Admin page
	 * ------------------------------------------------------------------ */

	/**
	 * Add TAAS Loan Program > Archive.
	 */
	public static function add_menu() {
		add_submenu_page(
			'edit.php?post_type=shared_item',
			__( 'Archive', 'sharing-club' ),
			__( 'Archive', 'sharing-club' ),
			TAAS_Loan_Access::CAP,
			self::PAGE,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Go back to the Archive page with a message.
	 *
	 * @param array|WP_Error $result Result of an export or import.
	 */
	private static function back( $result ) {
		set_transient( 'taas_archive_result_' . get_current_user_id(), is_wp_error( $result ) ? array( 'error' => $result->get_error_message() ) : $result, HOUR_IN_SECONDS );
		wp_safe_redirect( admin_url( 'edit.php?post_type=shared_item&page=' . self::PAGE ) );
		exit;
	}

	/**
	 * Make an archive and download it.
	 */
	public static function handle_export() {
		if ( ! current_user_can( TAAS_Loan_Access::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'sharing-club' ), 403 );
		}
		check_admin_referer( self::EXPORT );
		$path = wp_tempnam( 'taas-loan-archive' );
		register_shutdown_function(
			static function () use ( $path ) {
				if ( $path && is_file( $path ) ) {
					wp_delete_file( $path );
				}
			}
		);
		$result = self::export( $path, ! empty( $_POST['pictures'] ) );
		if ( is_wp_error( $result ) ) {
			self::back( $result );
		}
		while ( ob_get_level() ) {
			ob_end_clean();
		}
		nocache_headers();
		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename="taas-loan-archive-' . current_time( 'Y-m-d-Hi' ) . '.zip"' );
		header( 'Content-Length: ' . filesize( $path ) );
		header( 'X-Content-Type-Options: nosniff' );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- streams the file, however big it is.
		exit;
	}

	/**
	 * Import an uploaded archive. The upload itself is not kept: PHP deletes it when this request ends.
	 */
	public static function handle_import() {
		// Like "Delete all data", this removes everything, so it's for administrators.
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'sharing-club' ), 403 );
		}
		check_admin_referer( self::IMPORT );
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- set by PHP, and checked below.
		$path = isset( $_FILES['archive']['tmp_name'] ) ? $_FILES['archive']['tmp_name'] : '';
		if ( ! is_string( $path ) || '' === $path || ! is_uploaded_file( $path ) ) {
			/* translators: %s: size, e.g. 64 MB. */
			self::back( new WP_Error( 'taas_archive_upload', sprintf( __( 'The file did not arrive. Files can be up to %s on this server. Nothing was changed.', 'sharing-club' ), size_format( wp_max_upload_size() ) ) ) );
		}
		$confirm = isset( $_POST['confirm'] ) ? sanitize_text_field( wp_unslash( $_POST['confirm'] ) ) : '';
		if ( self::CONFIRM !== $confirm ) {
			/* translators: %s: the word to type. */
			self::back( new WP_Error( 'taas_archive_confirm', sprintf( __( 'Nothing was changed. Type %s in the box to confirm.', 'sharing-club' ), self::CONFIRM ) ) );
		}
		self::back( self::import( $path ) );
	}

	/**
	 * Show the Archive page.
	 */
	public static function render_page() {
		if ( ! current_user_can( TAAS_Loan_Access::CAP ) ) {
			return;
		}
		echo '<div class="wrap"><h1>' . esc_html__( 'Archive', 'sharing-club' ) . '</h1>';

		$key    = 'taas_archive_result_' . get_current_user_id();
		$result = get_transient( $key );
		if ( $result ) {
			delete_transient( $key );
			if ( isset( $result['error'] ) ) {
				echo '<div class="notice notice-error"><p>' . esc_html( $result['error'] ) . '</p></div>';
			} else {
				/* translators: %s: what was in the archive, e.g. "12 packages, 3 categories". */
				echo '<div class="notice notice-success"><p>' . esc_html( sprintf( __( 'Import finished. The archive had %s.', 'sharing-club' ), self::summary( $result['counts'] ) ) ) . '</p></div>';
				foreach ( $result['warnings'] as $warning ) {
					echo '<div class="notice notice-warning"><p>' . esc_html( $warning ) . '</p></div>';
				}
			}
		}
		if ( ! class_exists( 'ZipArchive' ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html( self::no_zip()->get_error_message() ) . '</p></div></div>';
			return;
		}

		echo '<h2>' . esc_html__( 'Export', 'sharing-club' ) . '</h2>';
		echo '<p>' . esc_html__( 'Downloads one .zip file with everything in the loan program: packages, categories, loans, wait lists, package history, equipment, inventory sheets and settings.', 'sharing-club' ) . '</p>';
		echo '<p><strong>' . esc_html__( 'The file has members\' names and email addresses and who borrowed what, so keep it somewhere private.', 'sharing-club' ) . '</strong></p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( self::EXPORT ) . '">';
		wp_nonce_field( self::EXPORT );
		echo '<p><label><input type="checkbox" name="pictures" value="1" checked> ' . esc_html__( 'Include the pictures (a much bigger file)', 'sharing-club' ) . '</label></p>';
		submit_button( __( 'Export', 'sharing-club' ) );
		echo '</form>';

		echo '<h2>' . esc_html__( 'Import', 'sharing-club' ) . '</h2>';
		if ( ! current_user_can( 'manage_options' ) ) {
			echo '<p>' . esc_html__( 'Importing an archive replaces everything in the loan program, so only a site administrator can do it.', 'sharing-club' ) . '</p></div>';
			return;
		}
		echo '<p>' . esc_html__( 'Puts the loan program back to how it was when the archive was made.', 'sharing-club' ) . '</p>';
		echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Everything in the loan program now, including settings, is replaced by what\'s in the archive. This can\'t be undone, so export first. Pictures already in the Media Library are kept.', 'sharing-club' ) . '</p></div>';
		// The action is in the address, so it still arrives if the file is too big for the server.
		echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=' . self::IMPORT ), self::IMPORT ) ) . '">';
		echo '<p><label>' . esc_html__( 'Archive file', 'sharing-club' ) . ' <input type="file" name="archive" accept=".zip" required></label></p>';
		/* translators: %s: size, e.g. 64 MB. */
		echo '<p class="description">' . esc_html( sprintf( __( 'Up to %s on this server. For a bigger one, ask your web host to raise the limit, or use an archive without pictures if they are still in the Media Library.', 'sharing-club' ), size_format( wp_max_upload_size() ) ) ) . '</p>';
		echo '<p><label>';
		/* translators: %s: the word to type. */
		printf( esc_html__( 'Type %s to confirm:', 'sharing-club' ), '<code>' . esc_html( self::CONFIRM ) . '</code>' );
		echo ' <input type="text" name="confirm" autocomplete="off" required></label></p>';
		submit_button( __( 'Import and replace everything', 'sharing-club' ), 'delete' );
		echo '<p class="description">' . esc_html__( 'Keep this page open until it finishes. No emails are sent.', 'sharing-club' ) . '</p></form></div>';
	}

	/* ------------------------------------------------------------------
	 * WP-CLI
	 * ------------------------------------------------------------------ */

	/**
	 * Export all loan program data to an archive file.
	 *
	 * ## OPTIONS
	 *
	 * [<file>]
	 * : Where to put it. Default: taas-loan-archive-<date>.zip in this folder.
	 *
	 * [--without-pictures]
	 * : Leave the picture files out.
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public static function cli_export( $args, $assoc_args ) {
		$path = isset( $args[0] ) ? $args[0] : 'taas-loan-archive-' . current_time( 'Y-m-d-Hi' ) . '.zip';
		if ( file_exists( $path ) ) {
			WP_CLI::error( sprintf( '%s already exists.', $path ) );
		}
		$result = self::export( $path, empty( $assoc_args['without-pictures'] ) );
		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result->get_error_message() );
		}
		foreach ( $result['missing'] as $title ) {
			WP_CLI::warning( sprintf( 'The file of this picture is gone: %s', $title ) );
		}
		WP_CLI::success( sprintf( 'Saved %s: %s.', $path, self::summary( $result['counts'] ) ) );
	}

	/**
	 * Replace all loan program data with an archive file.
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : Archive made with "wp taas-loan export" or on the Archive page.
	 *
	 * [--yes]
	 * : Don't ask for confirmation.
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public static function cli_import( $args, $assoc_args ) {
		WP_CLI::confirm( 'Replace everything in the loan program, including settings, with this archive?', $assoc_args );
		// There's no user on the command line, so WordPress would strip formatting that administrators may use.
		kses_remove_filters();
		$result = self::import( $args[0] );
		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result->get_error_message() );
		}
		foreach ( $result['warnings'] as $warning ) {
			WP_CLI::warning( $warning );
		}
		WP_CLI::success( sprintf( 'Imported %s.', self::summary( $result['counts'] ) ) );
	}
}

TAAS_Loan_Archive::init();
