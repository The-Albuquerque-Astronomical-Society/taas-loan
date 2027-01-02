<?php
/**
 * "Ask a question" form at the bottom of the member page: emails a member's
 * question to the Telescope Loan Program Manager.
 *
 * @package TAAS_Loan_Program
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Members' questions.
 */
class TAAS_Loan_Question {

	/** Form field, nonce action and the form's id on the page. */
	const FIELD = 'taas_question';

	/** Query argument that says the question was sent. */
	const RESULT = 'taas-question-sent';

	/** Longest question, in characters. */
	const MAX_LENGTH = 3000;

	/**
	 * Whether a question was just sent.
	 *
	 * @var bool
	 */
	private static $sent = false;

	/**
	 * What went wrong, if anything.
	 *
	 * @var string
	 */
	private static $error = '';

	/**
	 * What the member typed, to show again if it couldn't be sent.
	 *
	 * @var string
	 */
	private static $typed = '';

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'handle' ) );
	}

	/**
	 * Send a question. If that fails, the page shows the form again with what they typed.
	 */
	public static function handle() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only shows a message.
		if ( isset( $_GET[ self::RESULT ] ) ) {
			self::$sent = true;
			// Keep it out of the page's own links, which are made from this address.
			$_SERVER['REQUEST_URI'] = remove_query_arg( self::RESULT );
		}

		if ( ! isset( $_POST[ self::FIELD ], $_POST[ self::FIELD . '_nonce' ] ) || ! is_string( $_POST[ self::FIELD ] ) || ! is_user_logged_in() ) {
			return;
		}
		self::$sent = false;
		// Kept as typed, since WordPress's cleaning changes text like "scopes < 8 inches". It's escaped wherever it's shown.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		self::$typed = trim( str_replace( "\r\n", "\n", wp_check_invalid_utf8( wp_unslash( $_POST[ self::FIELD ] ) ) ) );

		if ( ! wp_verify_nonce( sanitize_key( $_POST[ self::FIELD . '_nonce' ] ), self::FIELD ) ) {
			self::$error = __( 'This page was open too long. Please click Send question again.', 'sharing-club' );
		} elseif ( '' === self::$typed ) {
			self::$error = __( 'Please type your question first.', 'sharing-club' );
		} elseif ( mb_strlen( self::$typed ) > self::MAX_LENGTH ) {
			/* translators: %s: number of characters. */
			self::$error = sprintf( __( 'Please shorten your question to %s characters.', 'sharing-club' ), number_format_i18n( self::MAX_LENGTH ) );
		} elseif ( ! TAAS_Loan_Notify::send_question( wp_get_current_user(), self::$typed ) ) {
			self::$error = __( 'Your question could not be sent. Please try again later.', 'sharing-club' );
		} else {
			// Redirect, so reloading the page doesn't send it again.
			wp_safe_redirect( add_query_arg( self::RESULT, '1' ) . '#' . self::FIELD );
			exit;
		}
	}

	/**
	 * The form, for a logged-in member.
	 *
	 * @return string HTML.
	 */
	public static function form() {
		$html = '<div class="taas-loan taas-loan-question" id="' . esc_attr( self::FIELD ) . '">';
		if ( self::$sent ) {
			/* translators: %s: loan manager's name and title. */
			$html .= '<p class="taas-loan-note taas-loan-note-good" role="status">' . esc_html( sprintf( __( 'Your question was sent to %s, who will reply by email.', 'sharing-club' ), TAAS_Loan_Notify::manager_label() ) ) . '</p>';
		} elseif ( '' !== self::$error ) {
			$html .= '<p class="taas-loan-note" role="alert">' . esc_html( self::$error ) . '</p>';
		}
		$html .= '<h2 class="taas-loan-heading">' . esc_html__( 'Have a question?', 'sharing-club' ) . '</h2>';
		$html .= '<form method="post" action="' . esc_url( remove_query_arg( self::RESULT ) . '#' . self::FIELD ) . '">';
		$html .= wp_nonce_field( self::FIELD, self::FIELD . '_nonce', false, false );
		/* translators: %s: loan manager's name and title. */
		$html .= '<p><label for="taas-question-text">' . esc_html( sprintf( __( 'Send it to %s. The reply will come to your email address.', 'sharing-club' ), TAAS_Loan_Notify::manager_label() ) ) . '</label></p>';
		$html .= '<p><textarea id="taas-question-text" name="' . esc_attr( self::FIELD ) . '" rows="5" maxlength="' . (int) self::MAX_LENGTH . '" required>' . esc_textarea( self::$typed ) . '</textarea></p>';
		$html .= '<p><button type="submit" class="taas-loan-button">' . esc_html__( 'Send question', 'sharing-club' ) . '</button></p>';
		return $html . '</form></div>';
	}
}

TAAS_Loan_Question::init();
