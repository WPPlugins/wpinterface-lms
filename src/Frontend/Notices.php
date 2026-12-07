<?php
/**
 * One-time messages after a form post.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Frontend;

defined( 'ABSPATH' ) || exit;

/**
 * A form posted without JavaScript redirects back with its outcome in the URL: the message, its
 * kind and a signature made with the site's salt, so nobody can craft a link that shows a
 * message of their own on the site. Nothing is stored per user, so this works behind any cache
 * that respects query strings.
 */
final class Notices {

	private const ARG_MESSAGE = 'publms_msg';
	private const ARG_TYPE    = 'publms_type';
	private const ARG_SIG     = 'publms_sig';

	/**
	 * A URL that shows a message once.
	 *
	 * @param string $url     Destination.
	 * @param string $message Message.
	 * @param string $type    success or error.
	 */
	public static function url( string $url, string $message, string $type = 'success' ): string {
		$type    = 'error' === $type ? 'error' : 'success';
		$message = sanitize_text_field( $message );
		$url     = remove_query_arg( array( self::ARG_MESSAGE, self::ARG_TYPE, self::ARG_SIG ), $url );
		return add_query_arg(
			array(
				self::ARG_MESSAGE => rawurlencode( $message ),
				self::ARG_TYPE    => $type,
				self::ARG_SIG     => self::sign( $message, $type ),
			),
			$url
		);
	}

	/**
	 * The message in the current request, if its signature holds.
	 *
	 * @return array{message: string, type: string}|null
	 */
	public static function current(): ?array {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only display, verified by its signature.
		if ( ! isset( $_GET[ self::ARG_MESSAGE ], $_GET[ self::ARG_TYPE ], $_GET[ self::ARG_SIG ] ) ) {
			return null;
		}
		$message = sanitize_text_field( wp_unslash( (string) $_GET[ self::ARG_MESSAGE ] ) );
		$type    = sanitize_key( wp_unslash( (string) $_GET[ self::ARG_TYPE ] ) );
		$sig     = sanitize_key( wp_unslash( (string) $_GET[ self::ARG_SIG ] ) );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( '' === $message || ! hash_equals( self::sign( $message, $type ), $sig ) ) {
			return null;
		}
		return array(
			'message' => $message,
			'type'    => $type,
		);
	}

	/**
	 * Print the current message, if any.
	 */
	public static function render(): void {
		$notice = self::current();
		if ( null === $notice ) {
			return;
		}
		printf(
			'<div class="publms-notice publms-notice--%1$s" role="%2$s">%3$s</div>',
			esc_attr( $notice['type'] ),
			'error' === $notice['type'] ? 'alert' : 'status',
			esc_html( $notice['message'] )
		);
	}

	/**
	 * Ask the signed-in visitor before a link acts for them. Links that join a group or open a
	 * gift arrive by email, so they work with a plain GET; without this step another site could
	 * load the same link in a hidden frame or image and act for whoever is signed in.
	 *
	 * @param string $title    Page title.
	 * @param string $question What will happen.
	 * @param string $label    The button that does it.
	 * @param string $go       The same link with a nonce.
	 * @param string $cancel   Where "Not now" goes.
	 */
	public static function confirm( string $title, string $question, string $label, string $go, string $cancel ): void {
		\PublicLMS\Core\PageCache::exclude( 'confirmation' );
		$html = sprintf(
			'<h1>%1$s</h1><p>%2$s</p><p><a class="button button-primary button-large" href="%3$s">%4$s</a> <a class="button button-large" href="%5$s">%6$s</a></p>',
			esc_html( $title ),
			esc_html( $question ),
			esc_url( $go ),
			esc_html( $label ),
			esc_url( $cancel ),
			esc_html__( 'Not now', 'wpinterface-lms' )
		);
		wp_die( wp_kses( $html, Kses::html() ), esc_html( $title ), array( 'response' => 200 ) );
	}

	/**
	 * Whether the link in this request carries the visitor's confirmation.
	 *
	 * @param string $action Nonce action.
	 */
	public static function confirmed( string $action ): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- This is the nonce check.
		return isset( $_GET['_wpnonce'] ) && false !== wp_verify_nonce( sanitize_key( wp_unslash( (string) $_GET['_wpnonce'] ) ), $action );
	}

	/**
	 * Signature of a message.
	 *
	 * @param string $message Message.
	 * @param string $type    Type.
	 */
	private static function sign( string $message, string $type ): string {
		return substr( hash_hmac( 'sha256', $type . '|' . $message, wp_salt( 'nonce' ) ), 0, 20 );
	}
}
