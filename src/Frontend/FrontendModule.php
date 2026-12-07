<?php
/**
 * Front-end rendering.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Frontend;

use PublicLMS\Container\Container;
use PublicLMS\Core\Module;

defined( 'ABSPATH' ) || exit;

/**
 * The template loader, shared by every module that renders front-end templates.
 */
final class FrontendModule implements Module {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'frontend';
	}

	/**
	 * Feature from the catalogue that gates this module.
	 */
	public function feature(): string {
		return 'hooks_templates';
	}

	/**
	 * Define services.
	 *
	 * @param Container $container Service container.
	 */
	public function register( Container $container ): void {
		$container->set( TemplateLoader::class, static fn(): TemplateLoader => new TemplateLoader() );
	}

	/**
	 * Attach hooks. The pages that use the front-end assets enqueue them themselves
	 * (CourseTemplates, Blocks, LearningArea).
	 *
	 * @param Container $container Service container.
	 */
	public function boot( Container $container ): void {
		unset( $container );
	}
}
