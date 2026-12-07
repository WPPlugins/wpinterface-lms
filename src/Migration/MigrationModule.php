<?php
/**
 * Migration from other LMS plugins.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Migration;

use PublicLMS\Container\Container;
use PublicLMS\Content\Curriculum;
use PublicLMS\Content\Questions\QuestionRepository;
use PublicLMS\Core\Module;
use PublicLMS\Learning\Community\ReviewService;
use PublicLMS\Learning\EnrollmentRepository;
use PublicLMS\Learning\ProgressService;
use PublicLMS\Migration\Sources\LearnDashSource;
use PublicLMS\Migration\Sources\LearnPressSource;
use PublicLMS\Migration\Sources\LifterSource;
use PublicLMS\Migration\Sources\MasteriyoSource;
use PublicLMS\Migration\Sources\TutorSource;

defined( 'ABSPATH' ) || exit;

/**
 * Plan G7: brings courses, students, progress and reviews over from Tutor LMS, LearnDash,
 * LifterLMS, LearnPress and Masteriyo. LMS → Tools starts it; `wp publms migrate` runs it from
 * the command line.
 */
final class MigrationModule implements Module {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'migration';
	}

	/**
	 * Feature from the catalogue that gates this module.
	 */
	public function feature(): string {
		return 'migration';
	}

	/**
	 * {@inheritDoc}
	 */
	public function register( Container $container ): void {
		$container->set( Importer::class, static fn( Container $c ): Importer => new Importer( $c->get( Curriculum::class ), $c->get( QuestionRepository::class ), $c->get( EnrollmentRepository::class ), $c->get( ProgressService::class ), $c->get( ReviewService::class ) ) );
		$container->set(
			Migrator::class,
			static fn( Container $c ): Migrator => new Migrator(
				$c->get( Importer::class ),
				static fn(): array => array( new TutorSource(), new LearnDashSource(), new LifterSource(), new LearnPressSource(), new MasteriyoSource() )
			)
		);
		$container->set( MigrationController::class, static fn( Container $c ): MigrationController => new MigrationController( $c->get( Migrator::class ) ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function boot( Container $container ): void {
		add_action(
			Migrator::HOOK,
			static function () use ( $container ): void {
				$container->get( Migrator::class )->batch();
			}
		);
		add_filter( 'publms_rest_controllers', static fn( array $controllers ): array => array_merge( $controllers, array( MigrationController::class ) ) );
		add_action(
			'publms_cli_commands',
			static function ( Container $c ): void {
				\WP_CLI::add_command( 'publms migrate', new MigrateCommand( $c->get( Migrator::class ) ) );
			}
		);
	}
}
