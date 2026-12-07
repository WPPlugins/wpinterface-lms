<?php
/**
 * HTTP client for payment services.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Commerce\Gateways;

defined( 'ABSPATH' ) || exit;

/**
 * The only outbound requests the free edition makes (ADR 0001, decision 9): calls to Stripe and
 * PayPal, made through wp_remote_request() so tests can answer them (pre_http_request) and
 * hosts' proxies apply. No SDKs.
 */
final class Http {

	/**
	 * Send a request and read the JSON reply.
	 *
	 * @param string                   $method  Method.
	 * @param string                   $url     URL.
	 * @param array<string, string>    $headers Headers.
	 * @param array<mixed>|string|null $body    Body: an array is form-encoded, a string is sent as is.
	 * @return array{status: int, json: array<mixed>, raw: string}|\WP_Error
	 */
	public static function request( string $method, string $url, array $headers = array(), $body = null ) {
		$args = array(
			'method'      => $method,
			'headers'     => $headers + array( 'User-Agent' => 'PublicLMS/' . ( defined( 'PUBLMS_VERSION' ) ? PUBLMS_VERSION : '0' ) . '; ' . home_url( '/' ) ),
			'timeout'     => 30,
			'redirection' => 0,
			'sslverify'   => true,
		);
		if ( null !== $body ) {
			$args['body'] = is_array( $body ) ? http_build_query( $body, '', '&' ) : $body;
		}
		$response = wp_remote_request( $url, $args );
		if ( is_wp_error( $response ) ) {
			return new \WP_Error( 'publms_gateway_unreachable', __( 'The payment service could not be reached. Try again in a moment.', 'wpinterface-lms' ), array( 'status' => 502 ) );
		}
		$raw  = (string) wp_remote_retrieve_body( $response );
		$json = json_decode( $raw, true );
		return array(
			'status' => (int) wp_remote_retrieve_response_code( $response ),
			'json'   => is_array( $json ) ? $json : array(),
			'raw'    => $raw,
		);
	}
}
