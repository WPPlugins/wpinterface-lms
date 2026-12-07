<?php
/**
 * The content bank.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Content\Library;

use PublicLMS\Container\Container;
use PublicLMS\Content\Curriculum;
use PublicLMS\Content\Questions\QuestionRepository;
use PublicLMS\Core\Module;

defined( 'ABSPATH' ) || exit;

/**
 * Reusable lessons, quizzes and assignments and their routes.
 */
final class ContentBankModule implements Module {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'content-bank';
	}

	/**
	 * Feature from the catalogue that gates this module.
	 */
	public function feature(): string {
		return 'content_bank';
	}

	/**
	 * {@inheritDoc}
	 */
	public function register( Container $container ): void {
		$container->set( ContentBank::class, static fn( Container $c ): ContentBank => new ContentBank( $c->get( Curriculum::class ), $c->get( QuestionRepository::class ) ) );
		$container->set( ContentBankController::class, static fn( Container $c ): ContentBankController => new ContentBankController( $c->get( ContentBank::class ), $c->get( Curriculum::class ) ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function boot( Container $container ): void {
		unset( $container );
		add_filter( 'publms_rest_controllers', static fn( array $controllers ): array => array_merge( $controllers, array( ContentBankController::class ) ) );
	}
}
