<?php
/**
 * Stripe.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Commerce\Gateways;

use PublicLMS\Commerce\Orders\Order;

defined( 'ABSPATH' ) || exit;

/**
 * Card and wallet payments on Stripe's hosted Checkout page (ADR 0001): the buyer pays on
 * stripe.com, so the site never sees card details, and 3-D Secure and wallets need no code here.
 * An order is paid when the returning buyer's session says so or when the signed
 * checkout.session.completed webhook arrives, whichever is first.
 */
final class StripeGateway implements PaymentGateway {

	public const ID  = 'stripe';
	public const API = 'https://api.stripe.com/v1/';

	/**
	 * Seconds a webhook's timestamp may be old.
	 */
	public const TOLERANCE = 300;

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
		return '' !== $title ? $title : __( 'Card', 'wpinterface-lms' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return __( 'Pay by card or wallet on Stripe’s secure page.', 'wpinterface-lms' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function mode(): string {
		return 'live' === $this->settings->get( self::ID, 'mode', 'test' ) ? 'live' : 'test';
	}

	/**
	 * The secret key of a mode.
	 *
	 * @param string $mode test or live.
	 */
	private function key( string $mode ): string {
		return (string) $this->settings->get( self::ID, $mode . '_secret_key' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $currency Currency.
	 */
	public function is_available( string $currency ): bool {
		return (bool) $this->settings->get( self::ID, 'enabled', false ) && '' !== $this->key( $this->mode() ) && '' !== $currency;
	}

	/**
	 * Headers for an API call.
	 *
	 * @param string $mode           Mode.
	 * @param string $idempotency    Idempotency key, or ''.
	 * @return array<string, string>
	 */
	private function headers( string $mode, string $idempotency = '' ): array {
		$headers = array(
			'Authorization' => 'Bearer ' . $this->key( $mode ),
			'Content-Type'  => 'application/x-www-form-urlencoded',
		);
		if ( '' !== $idempotency ) {
			$headers['Idempotency-Key'] = $idempotency;
		}
		return $headers;
	}

	/**
	 * A call to Stripe's API with this site's keys, for Pro's billing (ADR 0004, decision 5).
	 *
	 * @param string       $mode        test or live.
	 * @param string       $method      HTTP method.
	 * @param string       $path        Path under /v1/, e.g. "subscriptions/sub_123".
	 * @param array<mixed> $body        Form fields.
	 * @param string       $idempotency Idempotency key, or ''.
	 * @return array{status: int, json: array<mixed>, raw: string}|\WP_Error
	 */
	public function api( string $mode, string $method, string $path, array $body = array(), string $idempotency = '' ) {
		return Http::request( $method, self::API . ltrim( $path, '/' ), $this->headers( $mode, $idempotency ), array() === $body ? null : $body );
	}

	/**
	 * An error from a Stripe reply, for callers of api().
	 *
	 * @param array{status: int, json: array<mixed>, raw: string} $reply Reply.
	 */
	public static function api_error( array $reply ): \WP_Error {
		return self::error( $reply );
	}

	/**
	 * An error from a Stripe reply.
	 *
	 * @param array{status: int, json: array<mixed>, raw: string} $reply Reply.
	 */
	private static function error( array $reply ): \WP_Error {
		$message = (string) ( $reply['json']['error']['message'] ?? '' );
		return new \WP_Error(
			'publms_stripe',
			'' !== $message
				/* translators: %s: message from Stripe. */
				? sprintf( __( 'Stripe said: %s', 'wpinterface-lms' ), $message )
				: __( 'Stripe could not take the payment. Try again, or pick another way to pay.', 'wpinterface-lms' ),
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
		$body = array(
			'mode'                => 'payment',
			'client_reference_id' => (string) $order->id,
			'success_url'         => add_query_arg( 'session_id', '{CHECKOUT_SESSION_ID}', $urls['return'] ),
			'cancel_url'          => $urls['cancel'],
			'locale'              => 'auto',
			'metadata'            => array(
				'order_id'  => (string) $order->id,
				'order_key' => $order->order_key,
				'site'      => home_url( '/' ),
			),
			'payment_intent_data' => array(
				'description' => sprintf( '%s #%s', wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ), $order->number() ),
				'metadata'    => array( 'order_id' => (string) $order->id ),
			),
			'line_items'          => array(),
		);
		if ( '' !== $order->billing_email ) {
			$body['customer_email'] = $order->billing_email;
		}
		foreach ( $items as $item ) {
			if ( $item['total'] <= 0 ) {
				continue;
			}
			$body['line_items'][] = array(
				'quantity'   => 1,
				'price_data' => array(
					'currency'     => strtolower( $order->currency ),
					'unit_amount'  => $item['total'],
					'product_data' => array( 'name' => mb_substr( wp_specialchars_decode( $item['name'], ENT_QUOTES ), 0, 250 ) ),
				),
			);
		}
		$reply = Http::request( 'POST', self::API . 'checkout/sessions', $this->headers( $order->mode, 'publms-' . $order->order_key ), $body );
		if ( is_wp_error( $reply ) ) {
			return $reply;
		}
		if ( 200 !== $reply['status'] || empty( $reply['json']['url'] ) ) {
			return self::error( $reply );
		}
		return array(
			'redirect' => (string) $reply['json']['url'],
			'ref'      => (string) $reply['json']['id'],
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Order                 $order Order.
	 * @param array<string, string> $query Query.
	 */
	public function confirm( Order $order, array $query ) {
		$session = (string) ( $query['session_id'] ?? '' );
		if ( '' === $session || $session !== $order->gateway_ref ) {
			return null;
		}
		$reply = Http::request( 'GET', self::API . 'checkout/sessions/' . rawurlencode( $session ), $this->headers( $order->mode ) );
		if ( is_wp_error( $reply ) ) {
			return $reply;
		}
		if ( 200 !== $reply['status'] ) {
			return self::error( $reply );
		}
		return self::paid_event( $reply['json'] );
	}

	/**
	 * A paid event from a Checkout Session, or null while it is unpaid.
	 *
	 * @param array<mixed> $session Session object.
	 * @return array{type: string, order_id: int, ref: string, amount: int, currency: string, checkout: string}|null
	 */
	public static function paid_event( array $session ): ?array {
		if ( 'paid' !== ( $session['payment_status'] ?? '' ) || empty( $session['payment_intent'] ) ) {
			return null;
		}
		$intent = is_array( $session['payment_intent'] ) ? (string) ( $session['payment_intent']['id'] ?? '' ) : (string) $session['payment_intent'];
		return array(
			'type'     => 'paid',
			'order_id' => (int) ( $session['client_reference_id'] ?? 0 ),
			'ref'      => $intent,
			'amount'   => (int) ( $session['amount_total'] ?? 0 ),
			'currency' => strtoupper( (string) ( $session['currency'] ?? '' ) ),
			'checkout' => (string) ( $session['id'] ?? '' ),
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function webhook( \WP_REST_Request $request ) {
		$payload = $request->get_body();
		$header  = (string) $request->get_header( 'stripe_signature' );
		$secrets = array_filter(
			array(
				(string) $this->settings->get( self::ID, 'test_webhook_secret' ),
				(string) $this->settings->get( self::ID, 'live_webhook_secret' ),
			)
		);
		if ( ! self::verify( $payload, $header, $secrets, time() ) ) {
			return new \WP_Error( 'publms_bad_signature', 'Invalid signature.', array( 'status' => 400 ) );
		}
		$event = json_decode( $payload, true );
		if ( ! is_array( $event ) ) {
			return new \WP_Error( 'publms_bad_payload', 'Invalid payload.', array( 'status' => 400 ) );
		}

		/**
		 * Fires for every Stripe event whose signature checked out (Pro: subscriptions).
		 *
		 * @since 0.7.0
		 * @param array<mixed>  $event   Stripe event.
		 * @param StripeGateway $gateway Gateway.
		 */
		do_action( 'publms_stripe_event', $event, $this );
		return self::events( $event );
	}

	/**
	 * Check a Stripe-Signature header: an HMAC-SHA256 of "timestamp.payload" with the endpoint's
	 * signing secret, no older than TOLERANCE.
	 *
	 * @param string       $payload Raw body.
	 * @param string       $header  Stripe-Signature header.
	 * @param list<string> $secrets Signing secrets to try.
	 * @param int          $now     Current time.
	 */
	public static function verify( string $payload, string $header, array $secrets, int $now ): bool {
		$timestamp  = 0;
		$signatures = array();
		foreach ( explode( ',', $header ) as $part ) {
			$pair = explode( '=', trim( $part ), 2 );
			if ( 2 !== count( $pair ) ) {
				continue;
			}
			if ( 't' === $pair[0] ) {
				$timestamp = (int) $pair[1];
			} elseif ( 'v1' === $pair[0] ) {
				$signatures[] = $pair[1];
			}
		}
		if ( $timestamp <= 0 || abs( $now - $timestamp ) > self::TOLERANCE || array() === $signatures ) {
			return false;
		}
		foreach ( $secrets as $secret ) {
			$expected = hash_hmac( 'sha256', $timestamp . '.' . $payload, $secret );
			foreach ( $signatures as $signature ) {
				if ( hash_equals( $expected, $signature ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Events from a verified Stripe event.
	 *
	 * @param array<mixed> $event Event.
	 * @return list<array{type: string, order_id: int, ref: string, amount: int, currency: string, charge?: string, checkout?: string}>
	 */
	public static function events( array $event ): array {
		$object = (array) ( $event['data']['object'] ?? array() );
		switch ( (string) ( $event['type'] ?? '' ) ) {
			case 'checkout.session.completed':
			case 'checkout.session.async_payment_succeeded':
				$paid = self::paid_event( $object );
				return null === $paid ? array() : array( $paid );
			case 'checkout.session.async_payment_failed':
			case 'checkout.session.expired':
				return array(
					array(
						'type'     => 'failed',
						'order_id' => (int) ( $object['client_reference_id'] ?? 0 ),
						'ref'      => (string) ( $object['id'] ?? '' ),
						'amount'   => 0,
						'currency' => strtoupper( (string) ( $object['currency'] ?? '' ) ),
						'checkout' => (string) ( $object['id'] ?? '' ),
					),
				);
			case 'refund.created':
			case 'refund.updated':
			case 'charge.refund.updated':
				if ( 'succeeded' !== ( $object['status'] ?? '' ) || empty( $object['payment_intent'] ) ) {
					return array();
				}
				return array(
					array(
						'type'     => 'refunded',
						'order_id' => 0,
						'ref'      => (string) ( $object['id'] ?? '' ),
						'amount'   => (int) ( $object['amount'] ?? 0 ),
						'currency' => strtoupper( (string) ( $object['currency'] ?? '' ) ),
						'charge'   => (string) $object['payment_intent'],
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
	 * @param string $charge Payment intent.
	 * @param int    $amount Amount.
	 * @param string $reason Reason.
	 */
	public function refund( Order $order, string $charge, int $amount, string $reason ) {
		$reply = Http::request(
			'POST',
			self::API . 'refunds',
			$this->headers( $order->mode, 'publms-refund-' . $order->order_key . '-' . $order->refunded . '-' . $amount ),
			array(
				'payment_intent' => $charge,
				'amount'         => $amount,
				'metadata'       => array(
					'order_id' => (string) $order->id,
					'reason'   => mb_substr( $reason, 0, 200 ),
				),
			)
		);
		if ( is_wp_error( $reply ) ) {
			return $reply;
		}
		if ( 200 !== $reply['status'] || empty( $reply['json']['id'] ) || 'failed' === ( $reply['json']['status'] ?? '' ) ) {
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
				'label'   => __( 'Accept card payments with Stripe', 'wpinterface-lms' ),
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
					'test' => __( 'Test: no real money moves', 'wpinterface-lms' ),
					'live' => __( 'Live', 'wpinterface-lms' ),
				),
			),
			array(
				'id'    => 'test_secret_key',
				'label' => __( 'Test secret key', 'wpinterface-lms' ),
				'type'  => 'secret',
				'help'  => __( 'Starts with sk_test_ or rk_test_. Stripe Dashboard → Developers → API keys.', 'wpinterface-lms' ),
			),
			array(
				'id'    => 'test_webhook_secret',
				'label' => __( 'Test webhook signing secret', 'wpinterface-lms' ),
				'type'  => 'secret',
				'help'  => __( 'Starts with whsec_. Add the webhook address below in test mode and copy its signing secret.', 'wpinterface-lms' ),
			),
			array(
				'id'    => 'live_secret_key',
				'label' => __( 'Live secret key', 'wpinterface-lms' ),
				'type'  => 'secret',
				'help'  => __( 'Starts with sk_live_ or rk_live_.', 'wpinterface-lms' ),
			),
			array(
				'id'    => 'live_webhook_secret',
				'label' => __( 'Live webhook signing secret', 'wpinterface-lms' ),
				'type'  => 'secret',
			),
		);
	}
}
