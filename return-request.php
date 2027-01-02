<?php
/**
 * Return Request button on the Package Status page: emails a borrower, asking them to
 * bring the package back when it's convenient.
 *
 * @package TAAS_Loan_Program
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Asks borrowers to return packages.
 */
class TAAS_Loan_Return_Request {

	/** Admin-post action and nonce name. */
	const ACTION = 'taas_return_request';

	/** Meta of a loan: when its borrower was last asked (MySQL date). */
	const META = 'taas_return_requested';

	/** Query argument with the result. */
	const RESULT = 'taas-return-request';

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
		add_filter( 'removable_query_args', array( __CLASS__, 'removable' ) );
	}

	/**
	 * Keep the result out of the page's own links.
	 *
	 * @param string[] $args Query arguments.
	 * @return string[]
	 */
	public static function removable( $args ) {
		$args[] = self::RESULT;
		return $args;
	}

	/**
	 * Who has a package.
	 *
	 * @param object $loan Loan, with user_id, comment_author and comment_author_email.
	 * @return array{name:string,email:string}
	 */
	private static function borrower( $loan ) {
		$user = get_userdata( (int) $loan->user_id );
		if ( $user ) {
			return TAAS_Loan_Notify::member_contact( $user );
		}
		// Older and imported loans can have a name but no member account.
		return array(
			'name'  => (string) $loan->comment_author,
			'email' => (string) $loan->comment_author_email,
		);
	}

	/**
	 * The button of a loan, and when it was last used.
	 *
	 * @param object $loan Row of the Package Status list.
	 * @return string HTML.
	 */
	public static function button( $loan ) {
		if ( 'out' !== $loan->availability ) {
			return '—';
		}
		$borrower = self::borrower( $loan );
		if ( ! is_email( $borrower['email'] ) ) {
			return esc_html__( 'No email address on file', 'sharing-club' );
		}
		$url = wp_nonce_url( admin_url( 'admin-post.php?action=' . self::ACTION . '&loan=' . (int) $loan->ID ), self::ACTION . (int) $loan->ID );
		/* translators: 1: borrower, 2: their email address, 3: package name. */
		$ask  = sprintf( __( 'Email %1$s (%2$s), asking them to return %3$s?', 'sharing-club' ), $borrower['name'], $borrower['email'], $loan->name );
		$html = '<a class="button" style="height:auto;padding:6px 8px;line-height:1.4;white-space:normal;text-align:center" href="' . esc_url( $url ) . '" data-taas-confirm="' . esc_attr( $ask ) . '">' . esc_html__( 'Return Request', 'sharing-club' ) . '</a>';
		$sent = (string) get_comment_meta( (int) $loan->ID, self::META, true );
		if ( '' !== $sent ) {
			/* translators: %s: date. */
			$html .= '<br>' . esc_html( sprintf( __( 'Sent %s', 'sharing-club' ), mysql2date( TAAS_Loan_Shortcodes::DATE_FORMAT, $sent ) ) );
		}
		return $html;
	}

	/**
	 * Send the email, and go back to the list.
	 */
	public static function handle() {
		if ( ! current_user_can( TAAS_Loan_Access::CAP ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'sharing-club' ), 403 );
		}
		$loan_id = isset( $_GET['loan'] ) ? absint( $_GET['loan'] ) : 0;
		check_admin_referer( self::ACTION . $loan_id );

		$loan   = get_comment( $loan_id );
		$result = 'gone';
		if (
			$loan && 'lending' === $loan->comment_type && get_post( $loan->comment_post_ID )
			&& 'out' === TAAS_Loan_Shortcodes::lending_state( $loan->comment_date, $loan->comment_date_gmt, (string) get_comment_meta( $loan_id, TAAS_Loan_Shortcodes::STATE_META, true ) )
		) {
			$borrower = self::borrower( $loan );
			$result   = TAAS_Loan_Notify::send_return_request( get_post( $loan->comment_post_ID ), $borrower['name'], $borrower['email'], $loan->comment_date ) ? 'sent' : 'failed';
			if ( 'sent' === $result ) {
				update_comment_meta( $loan_id, self::META, current_time( 'mysql' ) );
			}
		}

		// Back to the same page of the list. Only these: the address may also have an action, like deleting.
		$back = array( self::RESULT => $result );
		wp_parse_str( (string) wp_parse_url( (string) wp_get_referer(), PHP_URL_QUERY ), $was );
		foreach ( array( 'paged', 'orderby', 'order' ) as $key ) {
			if ( isset( $was[ $key ] ) && is_string( $was[ $key ] ) ) {
				$back[ $key ] = sanitize_key( $was[ $key ] );
			}
		}
		wp_safe_redirect( add_query_arg( $back, TAAS_Loan_Notify::portal_url() ) );
		exit;
	}

	/**
	 * Say how it went, on the Package Status page.
	 */
	public static function render_result() {
		$messages = array(
			'sent'   => array( 'success', __( 'Return request sent to the borrower.', 'sharing-club' ) ),
			'failed' => array( 'error', __( 'The return request could not be sent. Try again, or contact the borrower yourself.', 'sharing-club' ) ),
			'gone'   => array( 'error', __( 'No return request was sent, because that package is no longer checked out.', 'sharing-club' ) ),
		);
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only shows a message.
		$result = isset( $_GET[ self::RESULT ] ) ? sanitize_key( $_GET[ self::RESULT ] ) : '';
		if ( isset( $messages[ $result ] ) ) {
			echo '<div class="notice notice-' . esc_attr( $messages[ $result ][0] ) . ' is-dismissible"><p>' . esc_html( $messages[ $result ][1] ) . '</p></div>';
		}
	}
}

TAAS_Loan_Return_Request::init();
