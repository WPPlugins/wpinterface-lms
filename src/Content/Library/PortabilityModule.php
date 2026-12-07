<?php
/**
 * Course export and import.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Content\Library;

use PublicLMS\Container\Container;
use PublicLMS\Content\CourseRepository;
use PublicLMS\Content\Curriculum;
use PublicLMS\Content\PostTypes;
use PublicLMS\Content\Questions\QuestionRepository;
use PublicLMS\Core\Module;
use PublicLMS\RestApi\RestController;
use WP_CLI;

defined( 'ABSPATH' ) || exit;

/**
 * The export and import routes and `wp publms course export|import`.
 */
final class PortabilityModule implements Module {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'portability';
	}

	/**
	 * Feature from the catalogue that gates this module.
	 */
	public function feature(): string {
		return 'course_import_export';
	}

	/**
	 * {@inheritDoc}
	 */
	public function register( Container $container ): void {
		$container->set( Portability::class, static fn( Container $c ): Portability => new Portability( $c->get( CourseRepository::class ), $c->get( Curriculum::class ), $c->get( QuestionRepository::class ) ) );
		$container->set( PortabilityController::class, static fn( Container $c ): PortabilityController => new PortabilityController( $c->get( Portability::class ) ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function boot( Container $container ): void {
		add_filter( 'publms_rest_controllers', static fn( array $controllers ): array => array_merge( $controllers, array( PortabilityController::class ) ) );
		add_filter(
			'publms_builder_data',
			static function ( array $data, int $course_id ): array {
				$data['export_url'] = rest_url( RestController::NAMESPACE . '/courses/' . $course_id . '/export' );
				return $data;
			},
			10,
			2
		);
		add_action(
			'publms_cli_commands',
			static function ( Container $c ): void {
				WP_CLI::add_command( 'publms course export', new PortabilityCommand( $c->get( Portability::class ), 'export' ) );
				WP_CLI::add_command( 'publms course import', new PortabilityCommand( $c->get( Portability::class ), 'import' ) );
			}
		);
		unset( $container );
	}

	/**
	 * Whether a post type is importable content.
	 *
	 * @param string $type Post type.
	 */
	public static function is_item( string $type ): bool {
		return in_array( $type, PostTypes::items(), true );
	}
}
