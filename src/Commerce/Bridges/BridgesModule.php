<?php
/**
 * Store bridges.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Commerce\Bridges;

use PublicLMS\Container\Container;
use PublicLMS\Core\Features\Features;
use PublicLMS\Core\Module;
use PublicLMS\Learning\EnrollmentService;

defined( 'ABSPATH' ) || exit;

/**
 * Plan M1 and M2: sell courses through WooCommerce or Easy Digital Downloads instead of the
 * built-in checkout. Each bridge loads when its store plugin is active.
 */
final class BridgesModule implements Module {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'store-bridges';
	}

	/**
	 * {@inheritDoc}
	 */
	public function feature(): ?string {
		return null;
	}

	/**
	 * Define services.
	 *
	 * @param Container $container Service container.
	 */
	public function register( Container $container ): void {
		$container->set( ProductLinks::class, static fn( Container $c ): ProductLinks => new ProductLinks( $c->get( EnrollmentService::class ) ) );
		$container->set( WooCommerceBridge::class, static fn( Container $c ): WooCommerceBridge => new WooCommerceBridge( $c->get( ProductLinks::class ) ) );
		$container->set( EddBridge::class, static fn( Container $c ): EddBridge => new EddBridge( $c->get( ProductLinks::class ) ) );
	}

	/**
	 * Attach hooks.
	 *
	 * @param Container $container Service container.
	 */
	public function boot( Container $container ): void {
		$features = $container->get( Features::class );
		$woo      = $features->is_available( 'woocommerce_bridge' ) && class_exists( 'WooCommerce' );
		$edd      = $features->is_available( 'edd_bridge' ) && function_exists( 'edd_get_order' );
		if ( $woo || $edd ) {
			$container->get( ProductLinks::class )->hooks();
		}
		if ( $woo ) {
			$container->get( WooCommerceBridge::class )->hooks();
		}
		if ( $edd ) {
			$container->get( EddBridge::class )->hooks();
		}
	}
}
