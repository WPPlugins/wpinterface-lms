<?php
/**
 * Payment webhooks.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Commerce\RestApi;

use PublicLMS\Commerce\Gateways\Gateways;
use PublicLMS\Commerce\Orders\OrderService;
use PublicLMS\Core\Logger;
use PublicLMS\RestApi\RestController;

defined( 'ABSPATH' ) || exit;

/**
 * POST /payments/{gateway}/webhook. Open to anyone, because payment services call it; each
 * gateway verifies the request (Stripe's signature, PayPal's verification endpoint) before any
 * event is applied, and applying an event twice changes nothing.
 */
final class WebhooksController extends RestController {

	/**
	 * Constructor.
	 *
	 * @param Gateways     $gateways Gateways.
	 * @param OrderService $orders   Orders.
	 * @param Logger       $logger   Log.
	 */
	public function __construct(
		private readonly Gateways $gateways,
		private readonly OrderService $orders,
		private readonly Logger $logger
	) {
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		register_rest_route(
			self::NAMESPACE,
			'/payments/(?P<gateway>[a-z0-9-]+)/webhook',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'receive' ),
				// Public by design: Stripe and PayPal call it without a WordPress login. Nothing is
				// acted on until the gateway has verified the event's signature with the site's secret.
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * The address to give a payment service.
	 *
	 * @param string $gateway Gateway id.
	 */
	public static function url( string $gateway ): string {
		return rest_url( self::NAMESPACE . '/payments/' . $gateway . '/webhook' );
	}

	/**
	 * Receive a webhook.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function receive( \WP_REST_Request $request ) {
		$gateway = $this->gateways->get( (string) $request['gateway'] );
		if ( null === $gateway ) {
			return self::not_found( 'Unknown payment method.' );
		}
		$events = $gateway->webhook( $request );
		if ( is_wp_error( $events ) ) {
			$this->logger->warning( sprintf( 'Rejected a %s webhook: %s', $gateway->id(), $events->get_error_message() ) );
			return $events;
		}
		$applied = 0;
		foreach ( $events as $event ) {
			if ( null !== $this->orders->apply( $gateway, $event ) ) {
				++$applied;
			}
		}
		return rest_ensure_response(
			array(
				'received' => true,
				'applied'  => $applied,
			)
		);
	}
}
