<?php
/**
 * People: instructors and public profiles.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\People;

use PublicLMS\Container\Container;
use PublicLMS\Core\Module;
use PublicLMS\Core\Settings\Options;
use PublicLMS\Frontend\TemplateLoader;
use PublicLMS\Learning\Emails\Mailer;
use PublicLMS\People\RestApi\InstructorsController;

defined( 'ABSPATH' ) || exit;

/**
 * Plan P3 and P4: applying to teach, approving instructors, and public profiles.
 */
final class PeopleModule implements Module {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'people';
	}

	/**
	 * Feature from the catalogue that gates this module.
	 */
	public function feature(): string {
		return 'roles';
	}

	/**
	 * Define services.
	 *
	 * @param Container $container Service container.
	 */
	public function register( Container $container ): void {
		$container->set( InstructorService::class, static fn( Container $c ): InstructorService => new InstructorService( $c->get( Options::class ), $c->get( Mailer::class ) ) );
		$container->set( Assistants::class, static fn(): Assistants => new Assistants() );
		$container->set( Profiles::class, static fn( Container $c ): Profiles => new Profiles( $c->get( Options::class ), $c->get( TemplateLoader::class ) ) );
		$container->set( InstructorsController::class, static fn( Container $c ): InstructorsController => new InstructorsController( $c->get( InstructorService::class ) ) );
	}

	/**
	 * Attach hooks.
	 *
	 * @param Container $container Service container.
	 */
	public function boot( Container $container ): void {
		$container->get( Profiles::class )->hooks();
		$container->get( Assistants::class )->hooks();
		add_filter(
			'publms_rest_controllers',
			static function ( array $controllers ): array {
				$controllers[] = InstructorsController::class;
				return $controllers;
			}
		);
		// Deleting a user drops their application with their other meta; nothing else to clean.
	}
}
