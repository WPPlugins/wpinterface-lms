<?php
/**
 * Payment settings.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Commerce\RestApi;

use PublicLMS\Commerce\Gateways\Gateways;
use PublicLMS\Commerce\Store;
use PublicLMS\Core\Capabilities;
use PublicLMS\RestApi\RestController;

defined( 'ABSPATH' ) || exit;

/**
 * GET /payments/gateways and PUT /payments/gateways/{id}, for administrators. Keys are
 * write-only (ADR 0001, decision 8): replies say whether a key is set and end with its last four
 * characters; a request changes a key only when it sends a new one, and null clears it.
 */
final class PaymentsController extends RestController {

	/**
	 * Constructor.
	 *
	 * @param Gateways $gateways Gateways.
	 * @param Store    $store    Store.
	 */
	public function __construct(
		private readonly Gateways $gateways,
		private readonly Store $store
	) {
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		$admin = self::requires( Capabilities::MANAGE_LMS );
		register_rest_route(
			self::NAMESPACE,
			'/payments/gateways',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'index' ),
				'permission_callback' => $admin,
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/payments/gateways/(?P<id>[a-z0-9-]+)',
			array(
				'methods'             => \WP_REST_Server::EDITABLE,
				'callback'            => array( $this, 'update' ),
				'permission_callback' => $admin,
				'args'                => array(
					'values' => array(
						'type'     => 'object',
						'required' => true,
					),
				),
			)
		);
	}

	/**
	 * GET /payments/gateways.
	 */
	public function index(): \WP_REST_Response {
		$currency = $this->store->currency();
		$out      = array();
		// The service's own name for administrators; buyers see title().
		$names = array(
			'stripe'  => 'Stripe',
			'paypal'  => 'PayPal',
			'offline' => __( 'Offline payments', 'wpinterface-lms' ),
		);
		foreach ( $this->gateways->all() as $gateway ) {
			$out[] = array(
				'id'        => $gateway->id(),
				'name'      => $names[ $gateway->id() ] ?? $gateway->title(),
				'title'     => $gateway->title(),
				'available' => $gateway->is_available( $currency ),
				'mode'      => $gateway->mode(),
				'webhook'   => $gateway->supports_refunds() ? WebhooksController::url( $gateway->id() ) : '',
				'fields'    => $this->gateways->settings()->describe( $gateway ),
			);
		}
		return self::private_response(
			array(
				'currency' => $currency,
				'gateways' => $out,
			)
		);
	}

	/**
	 * PUT /payments/gateways/{id}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function update( \WP_REST_Request $request ) {
		$gateway = $this->gateways->get( (string) $request['id'] );
		if ( null === $gateway ) {
			return self::not_found( __( 'Unknown payment method.', 'wpinterface-lms' ) );
		}
		$this->gateways->settings()->save( $gateway, (array) $request['values'] );
		return $this->index();
	}
}
