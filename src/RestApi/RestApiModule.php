<?php
/**
 * The REST API and abilities.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\RestApi;

use PublicLMS\Container\Container;
use PublicLMS\Core\Features\Features;
use PublicLMS\Core\Module;
use PublicLMS\Core\Settings\Options;
use PublicLMS\Core\Settings\SettingsRegistry;
use PublicLMS\Core\StatusReport;

defined( 'ABSPATH' ) || exit;

/**
 * Routes under wpinterface-lms/v1 (plan Section 5.8) and the Abilities API.
 * Phase 0 ships settings and status; content, enrollment and the rest follow their phases, each
 * module registering its own controllers through the publms_rest_controllers filter.
 */
final class RestApiModule implements Module {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'rest';
	}

	/**
	 * Feature from the catalogue that gates this module.
	 */
	public function feature(): string {
		return 'rest_api';
	}

	/**
	 * Define services.
	 *
	 * @param Container $container Service container.
	 */
	public function register( Container $container ): void {
		$container->set( SettingsController::class, static fn( Container $c ): SettingsController => new SettingsController( $c->get( Options::class ), $c->get( SettingsRegistry::class ), $c->get( Features::class ) ) );
		$container->set( StatusController::class, static fn( Container $c ): StatusController => new StatusController( $c->get( StatusReport::class ), $c->get( Features::class ) ) );
		$container->set( Abilities::class, static fn( Container $c ): Abilities => new Abilities( $c->get( StatusReport::class ), $c->get( Features::class ) ) );
	}

	/**
	 * Attach hooks.
	 *
	 * @param Container $container Service container.
	 */
	public function boot( Container $container ): void {
		add_action(
			'rest_api_init',
			static function () use ( $container ): void {
				/**
				 * Filter the REST controllers that register. Modules add theirs here.
				 *
				 * @since 0.1.0
				 * @param list<class-string<RestController>> $controllers Controller service ids.
				 */
				$controllers = apply_filters( 'publms_rest_controllers', array( SettingsController::class, StatusController::class ) );
				foreach ( (array) $controllers as $controller ) {
					if ( is_string( $controller ) && $container->has( $controller ) ) {
						$container->get( $controller )->register();
					}
				}
			}
		);
		$container->get( Abilities::class )->hooks();
	}
}
