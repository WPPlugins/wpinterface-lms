<?php
/**
 * PayPal.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Commerce\Gateways;

use PublicLMS\Commerce\Money;
use PublicLMS\Commerce\Orders\Order;

defined( 'ABSPATH' ) || exit;

/**
 * PayPal Orders API v2 (ADR 0001): the buyer approves on paypal.com, comes back, and the order is
 * captured. Webhooks (PAYMENT.CAPTURE.COMPLETED, .DENIED, .REFUNDED) are checked with PayPal's
 * verify-webhook-signature endpoint before anything is believed.
 */
final class PayPalGateway implements PaymentGateway {

	public const ID      = 'paypal';
	public const LIVE    = 'https://api-m.paypal.com';
	public const SANDBOX = 'https://api-m.sandbox.paypal.com';

	/**
	 * Currencies PayPal accepts with the decimals we send (HUF and TWD need whole amounts there,
	 * so they are left out).
	 */
	public const CURRENCIES = array( 'AUD', 'BRL', 'CAD', 'CNY', 'CZK', 'DKK', 'EUR', 'HKD', 'ILS', 'JPY', 'MYR', 'MXN', 'NZD', 'NOK', 'PHP', 'PLN', 'GBP', 'SGD', 'SEK', 'CHF', 'THB', 'USD' );

	/**
	 * Constructor.
	 *
	 * @param GatewaySettings $settings Settings.
	 */
	public function __construct( private readonly GatewaySettings $settings ) {
	}

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return self::ID;
	}

	/**
	 * {@inheritDoc}
	 */
	public function title(): string {
		$title = (string) $this->settings->get( self::ID, 'title' );
		return '' !== $title ? $title : 'PayPal';
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return __( 'Pay with your PayPal account or a card on PayPal’s page.', 'wpinterface-lms' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function mode(): string {
		return 'live' === $this->settings->get( self::ID, 'mode', 'test' ) ? 'live' : 'test';
	}

	/**
	 * API base of a mode.
	 *
	 * @param string $mode Mode.
	 */
	private static function base( string $mode ): string {
		return 'live' === $mode ? self::LIVE : self::SANDBOX;
	}

	/**
	 * Credentials of a mode.
	 *
	 * @param string $mode Mode.
	 * @return array{0: string, 1: string}
	 */
	private function credentials( string $mode ): array {
		return array(
			(string) $this->settings->get( self::ID, $mode . '_client_id' ),
			(string) $this->settings->get( self::ID, $mode . '_secret' ),
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $currency Currency.
	 */
	public function is_available( string $currency ): bool {
		list( $id, $secret ) = $this->credentials( $this->mode() );
		return (bool) $this->settings->get( self::ID, 'enabled', false ) && '' !== $id && '' !== $secret && in_array( strtoupper( $currency ), self::CURRENCIES, true );
	}

	/**
	 * An access token, cached until shortly before it expires.
	 *
	 * @param string $mode Mode.
	 * @return string|\WP_Error
	 */
	private function token( string $mode ) {
		list( $id, $secret ) = $this->credentials( $mode );
		$cache               = 'publms_paypal_token_' . md5( $mode . $id . $secret );
		$token               = get_transient( $cache );
		if ( is_string( $token ) && '' !== $token ) {
			return $token;
		}
		$reply = Http::request(
			'POST',
			self::base( $mode ) . '/v1/oauth2/token',
			array(
				'Authorization' => 'Basic ' . base64_encode( $id . ':' . $secret ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP Basic authentication.
				'Content-Type'  => 'application/x-www-form-urlencoded',
			),
			array( 'grant_type' => 'client_credentials' )
		);
		if ( is_wp_error( $reply ) ) {
			return $reply;
		}
		if ( 200 !== $reply['status'] || empty( $reply['json']['access_token'] ) ) {
			return new \WP_Error( 'publms_paypal_auth', __( 'PayPal refused the store’s credentials. Check the client ID and secret on LMS → Payments.', 'wpinterface-lms' ), array( 'status' => 502 ) );
		}
		set_transient( $cache, (string) $reply['json']['access_token'], max( 60, (int) ( $reply['json']['expires_in'] ?? 3600 ) - 120 ) );
		return (string) $reply['json']['access_token'];
	}

	/**
	 * Call the API with JSON.
	 *
	 * @param string            $mode       Mode.
	 * @param string            $method     Method.
	 * @param string            $path       Path.
	 * @param array<mixed>|null $body       Body.
	 * @param string            $request_id PayPal-Request-Id for idempotency, or ''.
	 * @return array{status: int, json: array<mixed>, raw: string}|\WP_Error
	 */
	private function call( string $mode, string $method, string $path, ?array $body = null, string $request_id = '' ) {
		$token = $this->token( $mode );
		if ( is_wp_error( $token ) ) {
			return $token;
		}
		$headers = array(
			'Authorization' => 'Bearer ' . $token,
			'Content-Type'  => 'application/json',
			'Prefer'        => 'return=representation',
		);
		if ( '' !== $request_id ) {
			$headers['PayPal-Request-Id'] = $request_id;
		}
		return Http::request( $method, self::base( $mode ) . $path, $headers, null === $body ? null : (string) wp_json_encode( $body ) );
	}

	/**
	 * A call to PayPal's API with this site's credentials, for Pro's billing (ADR 0004).
	 *
	 * @param string            $mode       test or live.
	 * @param string            $method     HTTP method.
	 * @param string            $path       Path, e.g. "/v1/billing/subscriptions".
	 * @param array<mixed>|null $body       JSON body.
	 * @param string            $request_id PayPal-Request-Id for idempotency, or ''.
	 * @return array{status: int, json: array<mixed>, raw: string}|\WP_Error
	 */
	public function api( string $mode, string $method, string $path, ?array $body = null, string $request_id = '' ) {
		return $this->call( $mode, $method, $path, $body, $request_id );
	}

	/**
	 * An error from a PayPal reply, for callers of api().
	 *
	 * @param array{status: int, json: array<mixed>, raw: string} $reply Reply.
	 */
	public static function api_error( array $reply ): \WP_Error {
		return self::error( $reply );
	}

	/**
	 * An error from a PayPal reply.
	 *
	 * @param array{status: int, json: array<mixed>, raw: string} $reply Reply.
	 */
	private static function error( array $reply ): \WP_Error {
		$message = (string) ( $reply['json']['details'][0]['description'] ?? ( $reply['json']['message'] ?? '' ) );
		return new \WP_Error(
			'publms_paypal',
			'' !== $message
				/* translators: %s: message from PayPal. */
				? sprintf( __( 'PayPal said: %s', 'wpinterface-lms' ), $message )
				: __( 'PayPal could not take the payment. Try again, or pick another way to pay.', 'wpinterface-lms' ),
			array( 'status' => 402 )
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Order                                                 $order Order.
	 * @param array{return: string, cancel: string}                 $urls  URLs.
	 * @param list<array{course_id: int, name: string, total: int}> $items Lines.
	 */
	public function start( Order $order, array $urls, array $items ) {
		$names = array_map( static fn( array $item ): string => wp_specialchars_decode( $item['name'], ENT_QUOTES ), $items );
		$body  = array(
			'intent'         => 'CAPTURE',
			'purchase_units' => array(
				array(
					'reference_id' => $order->order_key,
					'custom_id'    => (string) $order->id,
					'invoice_id'   => 'publms-' . $order->id . '-' . substr( md5( home_url() ), 0, 8 ),
					'description'  => mb_substr( implode( ', ', $names ), 0, 127 ),
					'amount'       => array(
						'currency_code' => $order->currency,
						'value'         => Money::decimal( $order->total, $order->currency ),
					),
				),
			),
			'payment_source' => array(
				'paypal' => array(
					'experience_context' => array(
						'brand_name'          => mb_substr( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ), 0, 127 ),
						'shipping_preference' => 'NO_SHIPPING',
						'user_action'         => 'PAY_NOW',
						'return_url'          => $urls['return'],
						'cancel_url'          => $urls['cancel'],
					),
				),
			),
		);
		$reply = $this->call( $order->mode, 'POST', '/v2/checkout/orders', $body, 'publms-' . $order->order_key );
		if ( is_wp_error( $reply ) ) {
			return $reply;
		}
		if ( ! in_array( $reply['status'], array( 200, 201 ), true ) || empty( $reply['json']['id'] ) ) {
			return self::error( $reply );
		}
		foreach ( (array) ( $reply['json']['links'] ?? array() ) as $link ) {
			if ( in_array( $link['rel'] ?? '', array( 'payer-action', 'approve' ), true ) ) {
				return array(
					'redirect' => (string) $link['href'],
					'ref'      => (string) $reply['json']['id'],
				);
			}
		}
		return self::error( $reply );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Order                 $order Order.
	 * @param array<string, string> $query Query.
	 */
	public function confirm( Order $order, array $query ) {
		$paypal_order = (string) ( $query['token'] ?? '' );
		if ( '' === $paypal_order || $paypal_order !== $order->gateway_ref ) {
			return null;
		}
		$reply = $this->call( $order->mode, 'POST', '/v2/checkout/orders/' . rawurlencode( $paypal_order ) . '/capture', null, 'publms-capture-' . $order->order_key );
		if ( is_wp_error( $reply ) ) {
			return $reply;
		}
		if ( 422 === $reply['status'] && 'ORDER_ALREADY_CAPTURED' === ( $reply['json']['details'][0]['issue'] ?? '' ) ) {
			$reply = $this->call( $order->mode, 'GET', '/v2/checkout/orders/' . rawurlencode( $paypal_order ) );
			if ( is_wp_error( $reply ) ) {
				return $reply;
			}
		}
		if ( ! in_array( $reply['status'], array( 200, 201 ), true ) ) {
			return self::error( $reply );
		}
		return self::capture_event( $reply['json'] );
	}

	/**
	 * A paid event from a captured PayPal order, or null while the capture is not complete.
	 *
	 * @param array<mixed> $paypal_order Order object.
	 * @return array{type: string, order_id: int, ref: string, amount: int, currency: string, checkout: string}|null
	 */
	public static function capture_event( array $paypal_order ): ?array {
		$unit    = (array) ( $paypal_order['purchase_units'][0] ?? array() );
		$capture = (array) ( $unit['payments']['captures'][0] ?? array() );
		if ( 'COMPLETED' !== ( $capture['status'] ?? '' ) ) {
			return null;
		}
		$currency = strtoupper( (string) ( $capture['amount']['currency_code'] ?? '' ) );
		return array(
			'type'     => 'paid',
			'order_id' => (int) ( $capture['custom_id'] ?? ( $unit['custom_id'] ?? 0 ) ),
			'ref'      => (string) ( $capture['id'] ?? '' ),
			'amount'   => Money::parse( (string) ( $capture['amount']['value'] ?? '0' ), $currency ),
			'currency' => $currency,
			'checkout' => (string) ( $paypal_order['id'] ?? '' ),
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function webhook( \WP_REST_Request $request ) {
		$event = json_decode( $request->get_body(), true );
		if ( ! is_array( $event ) ) {
			return new \WP_Error( 'publms_bad_payload', 'Invalid payload.', array( 'status' => 400 ) );
		}
		$verified = false;
		foreach ( array( 'live', 'test' ) as $mode ) {
			$webhook_id          = (string) $this->settings->get( self::ID, $mode . '_webhook_id' );
			list( $id, $secret ) = $this->credentials( $mode );
			if ( '' === $webhook_id || '' === $id || '' === $secret ) {
				continue;
			}
			$reply = $this->call(
				$mode,
				'POST',
				'/v1/notifications/verify-webhook-signature',
				array(
					'auth_algo'         => sanitize_text_field( (string) $request->get_header( 'paypal_auth_algo' ) ),
					'cert_url'          => esc_url_raw( (string) $request->get_header( 'paypal_cert_url' ) ),
					'transmission_id'   => sanitize_text_field( (string) $request->get_header( 'paypal_transmission_id' ) ),
					'transmission_sig'  => sanitize_text_field( (string) $request->get_header( 'paypal_transmission_sig' ) ),
					'transmission_time' => sanitize_text_field( (string) $request->get_header( 'paypal_transmission_time' ) ),
					'webhook_id'        => $webhook_id,
					'webhook_event'     => $event,
				)
			);
			if ( ! is_wp_error( $reply ) && 200 === $reply['status'] && 'SUCCESS' === ( $reply['json']['verification_status'] ?? '' ) ) {
				$verified = true;
				break;
			}
		}//end foreach
		if ( ! $verified ) {
			return new \WP_Error( 'publms_bad_signature', 'Invalid signature.', array( 'status' => 400 ) );
		}

		/**
		 * Fires for every PayPal event PayPal vouched for (Pro: subscriptions).
		 *
		 * @since 0.7.0
		 * @param array<mixed>  $event   PayPal event.
		 * @param PayPalGateway $gateway Gateway.
		 */
		do_action( 'publms_paypal_event', $event, $this );
		return self::events( $event );
	}

	/**
	 * Events from a verified PayPal webhook event.
	 *
	 * @param array<mixed> $event Event.
	 * @return list<array{type: string, order_id: int, ref: string, amount: int, currency: string, charge?: string}>
	 */
	public static function events( array $event ): array {
		$resource = (array) ( $event['resource'] ?? array() );
		$currency = strtoupper( (string) ( $resource['amount']['currency_code'] ?? '' ) );
		$amount   = Money::parse( (string) ( $resource['amount']['value'] ?? '0' ), $currency );
		switch ( (string) ( $event['event_type'] ?? '' ) ) {
			case 'PAYMENT.CAPTURE.COMPLETED':
				return array(
					array(
						'type'     => 'paid',
						'order_id' => (int) ( $resource['custom_id'] ?? 0 ),
						'ref'      => (string) ( $resource['id'] ?? '' ),
						'amount'   => $amount,
						'currency' => $currency,
					),
				);
			case 'PAYMENT.CAPTURE.DENIED':
				return array(
					array(
						'type'     => 'failed',
						'order_id' => (int) ( $resource['custom_id'] ?? 0 ),
						'ref'      => (string) ( $resource['id'] ?? '' ),
						'amount'   => 0,
						'currency' => $currency,
					),
				);
			case 'PAYMENT.CAPTURE.REFUNDED':
				// The resource is the refund; its "up" link names the capture it returns.
				$capture = '';
				foreach ( (array) ( $resource['links'] ?? array() ) as $link ) {
					if ( 'up' === ( $link['rel'] ?? '' ) && 1 === preg_match( '#/captures/([^/?]+)#', (string) ( $link['href'] ?? '' ), $m ) ) {
						$capture = $m[1];
					}
				}
				if ( '' === $capture || 'COMPLETED' !== ( $resource['status'] ?? 'COMPLETED' ) ) {
					return array();
				}
				return array(
					array(
						'type'     => 'refunded',
						'order_id' => 0,
						'ref'      => (string) ( $resource['id'] ?? '' ),
						'amount'   => $amount,
						'currency' => $currency,
						'charge'   => $capture,
					),
				);
		}//end switch
		return array();
	}

	/**
	 * {@inheritDoc}
	 */
	public function supports_refunds(): bool {
		return true;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Order  $order  Order.
	 * @param string $charge Capture id.
	 * @param int    $amount Amount.
	 * @param string $reason Reason.
	 */
	public function refund( Order $order, string $charge, int $amount, string $reason ) {
		$body = array(
			'amount' => array(
				'currency_code' => $order->currency,
				'value'         => Money::decimal( $amount, $order->currency ),
			),
		);
		if ( '' !== $reason ) {
			$body['note_to_payer'] = mb_substr( $reason, 0, 255 );
		}
		$reply = $this->call( $order->mode, 'POST', '/v2/payments/captures/' . rawurlencode( $charge ) . '/refund', $body, 'publms-refund-' . $order->order_key . '-' . $order->refunded . '-' . $amount );
		if ( is_wp_error( $reply ) ) {
			return $reply;
		}
		if ( ! in_array( $reply['status'], array( 200, 201 ), true ) || empty( $reply['json']['id'] ) || 'CANCELLED' === ( $reply['json']['status'] ?? '' ) || 'FAILED' === ( $reply['json']['status'] ?? '' ) ) {
			return self::error( $reply );
		}
		return (string) $reply['json']['id'];
	}

	/**
	 * {@inheritDoc}
	 */
	public function fields(): array {
		return array(
			array(
				'id'      => 'enabled',
				'label'   => __( 'Accept PayPal', 'wpinterface-lms' ),
				'type'    => 'toggle',
				'default' => false,
			),
			array(
				'id'      => 'title',
				'label'   => __( 'Name at checkout', 'wpinterface-lms' ),
				'type'    => 'text',
				'default' => '',
			),
			array(
				'id'      => 'mode',
				'label'   => __( 'Mode', 'wpinterface-lms' ),
				'type'    => 'select',
				'default' => 'test',
				'choices' => array(
					'test' => __( 'Sandbox: no real money moves', 'wpinterface-lms' ),
					'live' => __( 'Live', 'wpinterface-lms' ),
				),
			),
			array(
				'id'    => 'test_client_id',
				'label' => __( 'Sandbox client ID', 'wpinterface-lms' ),
				'type'  => 'text',
				'help'  => __( 'PayPal Developer Dashboard → Apps & Credentials, Sandbox.', 'wpinterface-lms' ),
			),
			array(
				'id'    => 'test_secret',
				'label' => __( 'Sandbox secret', 'wpinterface-lms' ),
				'type'  => 'secret',
			),
			array(
				'id'    => 'test_webhook_id',
				'label' => __( 'Sandbox webhook ID', 'wpinterface-lms' ),
				'type'  => 'text',
				'help'  => __( 'Add the webhook address below to the app, with the Payment capture completed, denied and refunded events, and copy its ID.', 'wpinterface-lms' ),
			),
			array(
				'id'    => 'live_client_id',
				'label' => __( 'Live client ID', 'wpinterface-lms' ),
				'type'  => 'text',
			),
			array(
				'id'    => 'live_secret',
				'label' => __( 'Live secret', 'wpinterface-lms' ),
				'type'  => 'secret',
			),
			array(
				'id'    => 'live_webhook_id',
				'label' => __( 'Live webhook ID', 'wpinterface-lms' ),
				'type'  => 'text',
			),
		);
	}
}
