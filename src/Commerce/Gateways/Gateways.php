<?php
/**
 * Gateway registry.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Commerce\Gateways;

defined( 'ABSPATH' ) || exit;

/**
 * Every payment gateway, in the order buyers see them.
 */
final class Gateways {

	/**
	 * Gateways by id, once built.
	 *
	 * @var array<string, PaymentGateway>|null
	 */
	private ?array $gateways = null;

	/**
	 * Constructor.
	 *
	 * @param GatewaySettings $settings Settings.
	 */
	public function __construct( private readonly GatewaySettings $settings ) {
	}

	/**
	 * All gateways.
	 *
	 * @return array<string, PaymentGateway>
	 */
	public function all(): array {
		if ( null !== $this->gateways ) {
			return $this->gateways;
		}
		$list = array(
			new StripeGateway( $this->settings ),
			new PayPalGateway( $this->settings ),
			new OfflineGateway( $this->settings ),
		);

		/**
		 * Filter the payment gateways. Pro adds Razorpay, Mollie and Paddle here.
		 *
		 * @since 0.5.0
		 * @param list<PaymentGateway> $list     Gateways.
		 * @param GatewaySettings      $settings Settings store gateways can use.
		 */
		$list           = (array) apply_filters( 'publms_payment_gateways', $list, $this->settings );
		$this->gateways = array();
		foreach ( $list as $gateway ) {
			if ( $gateway instanceof PaymentGateway && 1 === preg_match( '/^[a-z0-9-]+$/', $gateway->id() ) ) {
				$this->gateways[ $gateway->id() ] = $gateway;
			}
		}
		return $this->gateways;
	}

	/**
	 * A gateway by id.
	 *
	 * @param string $id Id.
	 */
	public function get( string $id ): ?PaymentGateway {
		return $this->all()[ $id ] ?? null;
	}

	/**
	 * Gateways buyers can use now.
	 *
	 * @param string $currency Currency.
	 * @return array<string, PaymentGateway>
	 */
	public function available( string $currency ): array {
		return array_filter( $this->all(), static fn( PaymentGateway $g ): bool => $g->is_available( $currency ) );
	}

	/**
	 * The settings store.
	 */
	public function settings(): GatewaySettings {
		return $this->settings;
	}
}
