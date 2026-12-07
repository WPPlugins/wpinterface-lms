<?php
/**
 * Authored content: courses, sections, lessons, quizzes, assignments and questions.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Content;

use PublicLMS\Container\Container;
use PublicLMS\Content\Grading\GraderRegistry;
use PublicLMS\Content\Grading\GradingService;
use PublicLMS\Content\Questions\QuestionRepository;
use PublicLMS\Content\RestApi\CoursesController;
use PublicLMS\Content\RestApi\CurriculumController;
use PublicLMS\Content\RestApi\QuestionsController;
use PublicLMS\Content\Cli\CoursesCommand;
use PublicLMS\Content\Cli\QuestionsCommand;
use PublicLMS\Core\Features\Features;
use PublicLMS\Core\Module;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the post types and taxonomies (plan Section 5.3), the repositories, the curriculum
 * service, grading, and the content routes, abilities and commands.
 */
final class ContentModule implements Module {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'content';
	}

	/**
	 * Feature from the catalogue that gates this module.
	 */
	public function feature(): string {
		return 'courses';
	}

	/**
	 * Define services.
	 *
	 * @param Container $container Service container.
	 */
	public function register( Container $container ): void {
		$container->set( PostTypes::class, static fn(): PostTypes => new PostTypes() );
		$container->set( Taxonomies::class, static fn(): Taxonomies => new Taxonomies() );
		$container->set( GraderRegistry::class, static fn(): GraderRegistry => new GraderRegistry() );
		$container->set( GradingService::class, static fn( Container $c ): GradingService => new GradingService( $c->get( GraderRegistry::class ) ) );
		$container->set( QuestionRepository::class, static fn( Container $c ): QuestionRepository => new QuestionRepository( $c->get( GraderRegistry::class ) ) );
		$container->set( CourseRepository::class, static fn(): CourseRepository => new CourseRepository() );
		$container->set( Curriculum::class, static fn(): Curriculum => new Curriculum() );
		$container->set( CourseDuplicator::class, static fn( Container $c ): CourseDuplicator => new CourseDuplicator( $c->get( Curriculum::class ), $c->get( QuestionRepository::class ) ) );
		$container->set( CoursesController::class, static fn( Container $c ): CoursesController => new CoursesController( $c->get( CourseRepository::class ), $c->get( Curriculum::class ), $c->get( CourseDuplicator::class ) ) );
		$container->set( CurriculumController::class, static fn( Container $c ): CurriculumController => new CurriculumController( $c->get( CourseRepository::class ), $c->get( Curriculum::class ), $c->get( GraderRegistry::class ), $c->get( Features::class ) ) );
		$container->set( QuestionsController::class, static fn( Container $c ): QuestionsController => new QuestionsController( $c->get( QuestionRepository::class ), $c->get( GraderRegistry::class ) ) );
		$container->set( ContentAbilities::class, static fn( Container $c ): ContentAbilities => new ContentAbilities( $c->get( CourseRepository::class ), $c->get( Curriculum::class ) ) );
	}

	/**
	 * Attach hooks.
	 *
	 * @param Container $container Service container.
	 */
	public function boot( Container $container ): void {
		add_action( 'init', array( $container->get( PostTypes::class ), 'register' ), 5 );
		add_action( 'init', array( $container->get( Taxonomies::class ), 'register' ), 6 );
		add_action( 'init', array( PostTypes::class, 'maybe_flush_rewrite' ), 99 );
		add_filter( 'user_has_cap', array( PostTypes::class, 'grant_create' ) );
		add_filter( 'map_meta_cap', array( PostTypes::class, 'course_owner_caps' ), 10, 4 );
		PublishingPolicy::hooks();

		add_filter(
			'publms_rest_controllers',
			static function ( array $controllers ): array {
				return array_merge( $controllers, array( CoursesController::class, CurriculumController::class, QuestionsController::class ) );
			}
		);
		$container->get( ContentAbilities::class )->hooks();
		add_action(
			'publms_cli_commands',
			static function ( Container $c ): void {
				\WP_CLI::add_command( 'publms course', new CoursesCommand( $c ) );
				\WP_CLI::add_command( 'publms question', new QuestionsCommand( $c ) );
			}
		);

		// Changes made outside the builder (the editor, quick edit, trash and restore, which
		// WordPress saves through wp_update_post()) keep the curriculum copy and version in step.
		$curriculum = $container->get( Curriculum::class );
		foreach ( array_merge( array( PostTypes::SECTION ), PostTypes::items() ) as $type ) {
			add_action(
				'save_post_' . $type,
				static function ( int $post_id, \WP_Post $post, bool $update ) use ( $curriculum ): void {
					if ( Curriculum::$silent || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || 'auto-draft' === $post->post_status ) {
						return;
					}
					unset( $update );
					$course_id = (int) get_post_meta( $post_id, Meta::COURSE_ID, true );
					if ( $course_id > 0 ) {
						$curriculum->changed( $course_id );
					}
				},
				10,
				3
			);
		}
		// A quiz deleted for good takes its questions with it.
		$questions = $container->get( QuestionRepository::class );
		add_action(
			'before_delete_post',
			static function ( int $post_id ) use ( $questions ): void {
				if ( PostTypes::QUIZ === get_post_type( $post_id ) ) {
					$questions->delete_for_quiz( $post_id );
				}
			}
		);
	}
}
