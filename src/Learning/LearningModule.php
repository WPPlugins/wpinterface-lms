<?php
/**
 * The learning experience: enrollment, progress, quizzes, assignments, certificates, community.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Learning;

defined( 'ABSPATH' ) || exit;

use PublicLMS\Container\Container;
use PublicLMS\Content\Curriculum;
use PublicLMS\Content\Grading\GraderRegistry;
use PublicLMS\Content\Grading\GradingService;
use PublicLMS\Content\Questions\QuestionRepository;
use PublicLMS\Core\Module;
use PublicLMS\Core\Pages;
use PublicLMS\Core\Settings\Options;
use PublicLMS\Frontend\BlockData;
use PublicLMS\Frontend\Blocks;
use PublicLMS\Frontend\CourseTemplates;
use PublicLMS\Frontend\FormHandler;
use PublicLMS\Frontend\LearningArea;
use PublicLMS\Frontend\TemplateLoader;
use PublicLMS\Learning\Assignments\SubmissionRepository;
use PublicLMS\Learning\Assignments\SubmissionService;
use PublicLMS\Learning\Certificates\CertificateService;
use PublicLMS\Learning\Cli\EnrollmentCommand;
use PublicLMS\Learning\Community\CommentTypes;
use PublicLMS\Learning\Community\QuestionService;
use PublicLMS\Learning\Community\ReviewService;
use PublicLMS\Learning\Emails\CustomEmails;
use PublicLMS\Learning\Emails\Mailer;
use PublicLMS\Learning\Emails\Reminders;
use PublicLMS\Learning\Quiz\AttemptRepository;
use PublicLMS\Learning\Quiz\AttemptService;
use PublicLMS\Frontend\Extras;
use PublicLMS\Learning\Extras\Announcements;
use PublicLMS\Learning\Extras\Notes;
use PublicLMS\Learning\Extras\Notifications;
use PublicLMS\Learning\Certificates\CertificateTemplates;
use PublicLMS\Learning\RestApi\AnnouncementsController;
use PublicLMS\Learning\RestApi\CertificateDesignsController;
use PublicLMS\Learning\RestApi\EmailsController;
use PublicLMS\Learning\RestApi\ReportsController;
use PublicLMS\Learning\Rules\CourseRules;
use PublicLMS\Learning\RestApi\CommunityController;
use PublicLMS\Learning\RestApi\EnrollmentController;
use PublicLMS\Learning\RestApi\StaffController;
use PublicLMS\Learning\RestApi\LessonFilesController;
use PublicLMS\Learning\RestApi\WorkController;


/**
 * Plan Phase 2. The services live in the container; this module attaches the hooks that tie
 * them together (a completed course issues its certificate, then the email goes out) and adds
 * the routes, abilities and commands.
 */
final class LearningModule implements Module {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'learning';
	}

	/**
	 * Feature from the catalogue that gates this module.
	 */
	public function feature(): string {
		return 'enrollment';
	}

	/**
	 * Define services.
	 *
	 * @param Container $container Service container.
	 */
	public function register( Container $container ): void {
		$container->set( EnrollmentRepository::class, static fn(): EnrollmentRepository => new EnrollmentRepository() );
		$container->set( ActivityLog::class, static fn( Container $c ): ActivityLog => new ActivityLog( $c->get( Options::class ) ) );
		$container->set( AccessPolicy::class, static fn( Container $c ): AccessPolicy => new AccessPolicy( $c->get( EnrollmentRepository::class ) ) );
		$container->set( ProgressService::class, static fn( Container $c ): ProgressService => new ProgressService( $c->get( EnrollmentRepository::class ), $c->get( Curriculum::class ), $c->get( ActivityLog::class ) ) );
		$container->set( CourseRules::class, static fn( Container $c ): CourseRules => new CourseRules( $c->get( EnrollmentRepository::class ), $c->get( ProgressService::class ) ) );
		$container->set( EnrollmentService::class, static fn( Container $c ): EnrollmentService => new EnrollmentService( $c->get( EnrollmentRepository::class ), $c->get( ProgressService::class ), $c->get( ActivityLog::class ), $c->get( Options::class ), $c->get( CourseRules::class ) ) );
		$container->set( LessonService::class, static fn( Container $c ): LessonService => new LessonService( $c->get( AccessPolicy::class ), $c->get( EnrollmentRepository::class ), $c->get( ProgressService::class ), $c->get( Options::class ) ) );
		$container->set( AttemptRepository::class, static fn(): AttemptRepository => new AttemptRepository() );
		$container->set(
			AttemptService::class,
			static fn( Container $c ): AttemptService => new AttemptService(
				$c->get( AttemptRepository::class ),
				$c->get( QuestionRepository::class ),
				$c->get( GraderRegistry::class ),
				$c->get( GradingService::class ),
				$c->get( AccessPolicy::class ),
				$c->get( EnrollmentRepository::class ),
				$c->get( ProgressService::class ),
				$c->get( ActivityLog::class )
			)
		);
		$container->set( SubmissionRepository::class, static fn(): SubmissionRepository => new SubmissionRepository() );
		$container->set( SubmissionService::class, static fn( Container $c ): SubmissionService => new SubmissionService( $c->get( SubmissionRepository::class ), $c->get( AccessPolicy::class ), $c->get( EnrollmentRepository::class ), $c->get( ProgressService::class ), $c->get( ActivityLog::class ) ) );
		$container->set( CertificateService::class, static fn( Container $c ): CertificateService => new CertificateService( $c->get( Pages::class ), $c->get( ActivityLog::class ) ) );
		$container->set( ReviewService::class, static fn( Container $c ): ReviewService => new ReviewService( $c->get( EnrollmentRepository::class ), $c->get( Options::class ) ) );
		$container->set( QuestionService::class, static fn( Container $c ): QuestionService => new QuestionService( $c->get( AccessPolicy::class ) ) );
		$container->set( Mailer::class, static fn( Container $c ): Mailer => new Mailer( $c->get( Options::class ), $c->get( TemplateLoader::class ), $c->get( Pages::class ) ) );
		$container->set( CustomEmails::class, static fn( Container $c ): CustomEmails => new CustomEmails( $c->get( Mailer::class ), $c->get( \PublicLMS\Commerce\Orders\OrderRepository::class ), $c->get( \PublicLMS\Commerce\Store::class ) ) );
		$container->set( \PublicLMS\Learning\Extras\Schedule::class, static fn( Container $c ): \PublicLMS\Learning\Extras\Schedule => new \PublicLMS\Learning\Extras\Schedule( $c->get( EnrollmentRepository::class ), $c->get( Curriculum::class ), $c->get( CourseRules::class ), $c->get( \PublicLMS\Learning\Certificates\CertificateService::class ), $c->get( SubmissionRepository::class ) ) );
		$container->set( Reminders::class, static fn( Container $c ): Reminders => new Reminders( $c->get( Options::class ), $c->get( Mailer::class ), $c->get( ActivityLog::class ), $c->get( CourseRules::class ), $c->get( Curriculum::class ) ) );
		// Plan L9 and L10: notes and bookmarks, notifications, announcements, live lessons.
		$container->set( ReportsController::class, static fn(): ReportsController => new ReportsController() );
		$container->set( EmailsController::class, static fn( Container $c ): EmailsController => new EmailsController( $c->get( Mailer::class ), $c->get( Options::class ) ) );
		$container->set( CertificateTemplates::class, static fn(): CertificateTemplates => new CertificateTemplates() );
		$container->set( CertificateDesignsController::class, static fn( Container $c ): CertificateDesignsController => new CertificateDesignsController( $c->get( CertificateTemplates::class ) ) );
		$container->set( Notes::class, static fn( Container $c ): Notes => new Notes( $c->get( AccessPolicy::class ) ) );
		$container->set( Notifications::class, static fn(): Notifications => new Notifications() );
		$container->set( Announcements::class, static fn( Container $c ): Announcements => new Announcements( $c->get( Mailer::class ) ) );
		$container->set( AnnouncementsController::class, static fn( Container $c ): AnnouncementsController => new AnnouncementsController( $c->get( Announcements::class ) ) );
		$container->set(
			Extras::class,
			static fn( Container $c ): Extras => new Extras(
				$c->get( Notes::class ),
				$c->get( Notifications::class ),
				$c->get( Announcements::class ),
				$c->get( AccessPolicy::class ),
				$c->get( EnrollmentRepository::class ),
				$c->get( Pages::class )
			)
		);

		$container->set( EnrollmentController::class, static fn( Container $c ): EnrollmentController => new EnrollmentController( $c->get( EnrollmentService::class ), $c->get( EnrollmentRepository::class ), $c->get( ProgressService::class ), $c->get( LessonService::class ), $c->get( CertificateService::class ) ) );
		$container->set( LessonFiles::class, static fn( Container $c ): LessonFiles => new LessonFiles( $c->get( AccessPolicy::class ) ) );
		$container->set( LessonFilesController::class, static fn( Container $c ): LessonFilesController => new LessonFilesController( $c->get( LessonFiles::class ) ) );
		$container->set( WorkController::class, static fn( Container $c ): WorkController => new WorkController( $c->get( AttemptService::class ), $c->get( AttemptRepository::class ), $c->get( SubmissionService::class ), $c->get( SubmissionRepository::class ) ) );
		$container->set( StaffQueries::class, static fn(): StaffQueries => new StaffQueries() );
		$container->set(
			StaffController::class,
			static fn( Container $c ): StaffController => new StaffController(
				$c->get( StaffQueries::class ),
				$c->get( EnrollmentRepository::class ),
				$c->get( ProgressService::class ),
				$c->get( AttemptService::class ),
				$c->get( AttemptRepository::class ),
				$c->get( QuestionService::class ),
				$c->get( ReviewService::class )
			)
		);
		$container->set( CommunityController::class, static fn( Container $c ): CommunityController => new CommunityController( $c->get( ReviewService::class ), $c->get( QuestionService::class ) ) );
		// The front end: the learning area, the forms behind it, blocks and course templates.
		$container->set( LearningArea::class, static fn( Container $c ): LearningArea => new LearningArea( $c->get( AccessPolicy::class ), $c->get( EnrollmentRepository::class ), $c->get( ProgressService::class ), $c->get( LessonService::class ), $c->get( Curriculum::class ), $c->get( Options::class ), $c->get( TemplateLoader::class ) ) );
		$container->set( \PublicLMS\Frontend\BrowserEvents::class, static fn( Container $c ): \PublicLMS\Frontend\BrowserEvents => new \PublicLMS\Frontend\BrowserEvents( $c->get( EnrollmentRepository::class ), $c->get( \PublicLMS\Commerce\Orders\OrderRepository::class ) ) );
		$container->set( FormHandler::class, static fn( Container $c ): FormHandler => new FormHandler( $c->get( EnrollmentService::class ), $c->get( LessonService::class ), $c->get( AttemptService::class ), $c->get( SubmissionService::class ), $c->get( ReviewService::class ), $c->get( QuestionService::class ) ) );
		$container->set(
			BlockData::class,
			static fn( Container $c ): BlockData => new BlockData(
				$c->get( EnrollmentRepository::class ),
				$c->get( ProgressService::class ),
				$c->get( AccessPolicy::class ),
				$c->get( ReviewService::class ),
				$c->get( CertificateService::class ),
				$c->get( SubmissionRepository::class ),
				$c->get( AttemptRepository::class ),
				$c->get( ActivityLog::class ),
				$c->get( LearningArea::class ),
				$c->get( Options::class ),
				$c->get( Pages::class ),
				$c->get( CourseRules::class )
			)
		);
		$container->set( Blocks::class, static fn( Container $c ): Blocks => new Blocks( $c->get( TemplateLoader::class ), $c->get( BlockData::class ) ) );
		$container->set( CourseTemplates::class, static fn( Container $c ): CourseTemplates => new CourseTemplates( $c->get( TemplateLoader::class ), $c->get( Pages::class ) ) );
		$container->set( ContentGuard::class, static fn( Container $c ): ContentGuard => new ContentGuard( $c->get( AccessPolicy::class ) ) );
		$container->set( Privacy::class, static fn( Container $c ): Privacy => new Privacy( $c->get( EnrollmentRepository::class ), $c->get( Options::class ) ) );
		$container->set( LearningAbilities::class, static fn( Container $c ): LearningAbilities => new LearningAbilities( $c->get( EnrollmentService::class ), $c->get( EnrollmentRepository::class ), $c->get( ProgressService::class ) ) );
	}

	/**
	 * Attach hooks.
	 *
	 * @param Container $container Service container.
	 */
	public function boot( Container $container ): void {
		wp_cache_add_non_persistent_groups( array( ProgressService::CACHE_GROUP ) );
		CommentTypes::hooks();
		$container->get( ReviewService::class )->hooks();
		$container->get( Mailer::class )->hooks();
		$container->get( Reminders::class )->hooks();
		$container->get( \PublicLMS\Learning\Extras\Schedule::class )->hooks();
		$container->get( CustomEmails::class )->hooks();
		$container->get( LearningAbilities::class )->hooks();

		// A completed course issues its certificate first, so the email (priority 20) can link it.
		add_action(
			'publms_course_completed',
			static function ( Enrollment $enrollment ) use ( $container ): void {
				$container->get( CertificateService::class )->issue( $enrollment );
			}
		);
		add_filter(
			'publms_certificate_for_email',
			static function ( $certificate, Enrollment $enrollment ) use ( $container ) {
				return $container->get( CertificateService::class )->for_enrollment( $enrollment->user_id, $enrollment->course_id ) ?? $certificate;
			},
			10,
			2
		);
		add_action(
			'publms_maintenance',
			static function () use ( $container ): void {
				$container->get( ActivityLog::class )->prune();
			}
		);
		$container->get( Privacy::class )->hooks();
		$container->get( ContentGuard::class )->hooks();
		$container->get( LessonFiles::class )->hooks();
		$container->get( LearningArea::class )->hooks();
		$container->get( CourseRules::class )->hooks();
		$container->get( Notifications::class )->hooks();
		add_action( 'init', array( $container->get( CertificateTemplates::class ), 'register' ) );
		$container->get( Announcements::class )->hooks();
		$container->get( Extras::class )->hooks();
		$container->get( FormHandler::class )->hooks();
		$container->get( \PublicLMS\Frontend\BrowserEvents::class )->hooks();
		$container->get( Blocks::class )->hooks();
		$container->get( CourseTemplates::class )->hooks();

		add_filter(
			'publms_rest_controllers',
			static function ( array $controllers ): array {
				return array_merge( $controllers, array( EnrollmentController::class, WorkController::class, LessonFilesController::class, CommunityController::class, StaffController::class, AnnouncementsController::class, CertificateDesignsController::class, EmailsController::class, ReportsController::class ) );
			}
		);
		add_action(
			'publms_cli_commands',
			static function ( Container $c ): void {
				\WP_CLI::add_command( 'publms enrollment', new EnrollmentCommand( $c ) );
			}
		);
	}
}
