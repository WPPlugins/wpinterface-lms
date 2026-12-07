<?php
/**
 * Native commerce.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Commerce;

use PublicLMS\Commerce\Coupons\CouponRepository;
use PublicLMS\Commerce\Coupons\CouponService;
use PublicLMS\Commerce\Gateways\Gateways;
use PublicLMS\Commerce\Gateways\GatewaySettings;
use PublicLMS\Commerce\Orders\OrderRepository;
use PublicLMS\Commerce\Orders\OrderService;
use PublicLMS\Commerce\RestApi\CouponsController;
use PublicLMS\Commerce\RestApi\OrdersController;
use PublicLMS\Commerce\RestApi\PaymentsController;
use PublicLMS\Commerce\RestApi\WebhooksController;
use PublicLMS\Container\Container;
use PublicLMS\Core\Logger;
use PublicLMS\Core\Maintenance;
use PublicLMS\Core\Module;
use PublicLMS\Core\Pages;
use PublicLMS\Core\Settings\Options;
use PublicLMS\Core\Settings\SettingsRegistry;
use PublicLMS\Learning\Emails\Mailer;
use PublicLMS\Learning\EnrollmentService;
use PublicLMS\Learning\Rules\CourseRules;

defined( 'ABSPATH' ) || exit;

/**
 * Plan M3 and M4, free since the 0.5.0 re-tier: cart, checkout, orders, coupons, tax, refunds,
 * and the Offline, Stripe and PayPal gateways (ADR 0001).
 */
final class CommerceModule implements Module {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'commerce';
	}

	/**
	 * {@inheritDoc}
	 */
	public function feature(): string {
		return 'checkout';
	}

	/**
	 * Define services.
	 *
	 * @param Container $container Service container.
	 */
	public function register( Container $container ): void {
		$container->get( SettingsRegistry::class )->add( Store::section() );

		$container->set( Store::class, static fn( Container $c ): Store => new Store( $c->get( Options::class ) ) );
		$container->set( Cart::class, static fn(): Cart => new Cart() );
		$container->set( Products::class, static fn( Container $c ): Products => new Products( $c->get( Store::class ) ) );
		$container->set( PlaceOrderGuard::class, static fn(): PlaceOrderGuard => new PlaceOrderGuard() );
		$container->set( CouponRepository::class, static fn(): CouponRepository => new CouponRepository() );
		$container->set( CouponService::class, static fn( Container $c ): CouponService => new CouponService( $c->get( CouponRepository::class ), $c->get( Store::class ) ) );
		$container->set( GatewaySettings::class, static fn(): GatewaySettings => new GatewaySettings() );
		$container->set( Gateways::class, static fn( Container $c ): Gateways => new Gateways( $c->get( GatewaySettings::class ) ) );
		$container->set( OrderRepository::class, static fn(): OrderRepository => new OrderRepository() );
		$container->set(
			OrderService::class,
			static fn( Container $c ): OrderService => new OrderService(
				$c->get( OrderRepository::class ),
				$c->get( Store::class ),
				$c->get( CouponService::class ),
				$c->get( CouponRepository::class ),
				$c->get( Gateways::class ),
				$c->get( EnrollmentService::class ),
				$c->get( Logger::class ),
				$c->get( CourseRules::class ),
				$c->get( Products::class )
			)
		);
		$container->set(
			Checkout::class,
			static fn( Container $c ): Checkout => new Checkout(
				$c->get( Cart::class ),
				$c->get( Store::class ),
				$c->get( OrderService::class ),
				$c->get( CouponService::class ),
				$c->get( Gateways::class ),
				$c->get( Pages::class ),
				$c->get( PlaceOrderGuard::class ),
				$c->get( CourseRules::class ),
				$c->get( Products::class )
			)
		);
		$container->set(
			OrderEmails::class,
			static fn( Container $c ): OrderEmails => new OrderEmails(
				$c->get( Mailer::class ),
				$c->get( OrderRepository::class ),
				$c->get( Store::class ),
				$c->get( Gateways::class ),
				$c->get( Checkout::class )
			)
		);
		$container->set( OrderPrivacy::class, static fn( Container $c ): OrderPrivacy => new OrderPrivacy( $c->get( OrderRepository::class ), $c->get( Store::class ) ) );
		$container->set( WebhooksController::class, static fn( Container $c ): WebhooksController => new WebhooksController( $c->get( Gateways::class ), $c->get( OrderService::class ), $c->get( Logger::class ) ) );
		$container->set( OrdersController::class, static fn( Container $c ): OrdersController => new OrdersController( $c->get( OrderService::class ), $c->get( Store::class ), $c->get( Gateways::class ) ) );
		$container->set( CouponsController::class, static fn( Container $c ): CouponsController => new CouponsController( $c->get( CouponRepository::class ), $c->get( CouponService::class ) ) );
		$container->set( PaymentsController::class, static fn( Container $c ): PaymentsController => new PaymentsController( $c->get( Gateways::class ), $c->get( Store::class ) ) );
	}

	/**
	 * Attach hooks.
	 *
	 * @param Container $container Service container.
	 */
	public function boot( Container $container ): void {
		$container->get( Cart::class )->hooks();
		$container->get( Checkout::class )->hooks();
		// A visitor with a cart sees "In your cart" on course pages: keep their pages uncached.
		add_filter( 'publms_private_cookies', static fn( array $names ): array => array_merge( $names, array( Cart::COOKIE ) ) );
		$container->get( OrderEmails::class )->hooks();
		$container->get( OrderPrivacy::class )->hooks();
		add_action( Maintenance::HOOK, static fn() => $container->get( OrderService::class )->cancel_stale() );
		add_action( Maintenance::HOOK, static fn() => $container->get( PlaceOrderGuard::class )->prune() );
		add_filter(
			'publms_rest_controllers',
			static function ( array $controllers ): array {
				array_push( $controllers, WebhooksController::class, OrdersController::class, CouponsController::class, PaymentsController::class );
				return $controllers;
			}
		);
	}
}
