<?php
/**
 * Admin screens.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Admin;

use PublicLMS\Container\Container;
use PublicLMS\Admin\RestApi\ToolsController;
use PublicLMS\Content\CourseRepository;
use PublicLMS\Content\Curriculum;
use PublicLMS\Content\Questions\QuestionRepository;
use PublicLMS\Content\SampleCourse;
use PublicLMS\Content\Taxonomies;
use PublicLMS\Core\Pages;
use PublicLMS\Core\Settings\Options;
use PublicLMS\Learning\Community\ReviewService;
use PublicLMS\Learning\EnrollmentService;
use PublicLMS\Learning\ProgressService;
use PublicLMS\Content\PostTypes;
use PublicLMS\Core\Capabilities;
use PublicLMS\Core\Features\Features;
use PublicLMS\Core\Logger;
use PublicLMS\Core\Module;
use PublicLMS\Core\StatusReport;

defined( 'ABSPATH' ) || exit;

/**
 * The LMS menu and its screens: Courses (DataViews), the course builder, the post types' own
 * screens, Settings, Status, and the one notice after activation.
 */
final class AdminModule implements Module {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'admin';
	}

	/**
	 * Feature from the catalogue that gates this module.
	 */
	public function feature(): string {
		return 'admin_screens';
	}

	/**
	 * Define services.
	 *
	 * @param Container $container Service container.
	 */
	public function register( Container $container ): void {
		$container->set( Menu::class, static fn(): Menu => new Menu() );
		$container->set( StatusPage::class, static fn( Container $c ): StatusPage => new StatusPage( $c->get( StatusReport::class ), $c->get( Logger::class ), $c->get( Features::class ) ) );
		$container->set( SettingsPage::class, static fn( Container $c ): SettingsPage => new SettingsPage( $c->get( Features::class ) ) );
		$container->set( CoursesPage::class, static fn( Container $c ): CoursesPage => new CoursesPage( $c->get( Features::class ) ) );
		$container->set( BuilderPage::class, static fn( Container $c ): BuilderPage => new BuilderPage( $c->get( CourseRepository::class ), $c->get( Features::class ) ) );
		$container->set( WelcomeNotice::class, static fn(): WelcomeNotice => new WelcomeNotice() );
		$container->set( PrivateFilesNotice::class, static fn(): PrivateFilesNotice => new PrivateFilesNotice() );
		$container->set( SampleCourse::class, static fn( Container $c ): SampleCourse => new SampleCourse( $c->get( CourseRepository::class ), $c->get( Curriculum::class ), $c->get( QuestionRepository::class ) ) );
		$container->set( Tools::class, static fn( Container $c ): Tools => new Tools( $c->get( Curriculum::class ), $c->get( ProgressService::class ), $c->get( EnrollmentService::class ), $c->get( ReviewService::class ), $c->get( Pages::class ), $c->get( SampleCourse::class ) ) );
		$container->set( ToolsController::class, static fn( Container $c ): ToolsController => new ToolsController( $c->get( Tools::class ), $c->get( Options::class ) ) );
		$container->set( ManagePages::class, static fn( Container $c ): ManagePages => new ManagePages( $c->get( Features::class ) ) );
		$container->set( Commands::class, static fn( Container $c ): Commands => new Commands( $c->get( Menu::class ) ) );
	}

	/**
	 * Attach hooks.
	 *
	 * @param Container $container Service container.
	 */
	public function boot( Container $container ): void {
		// REST requests are not admin requests: the tools' routes register for every request.
		add_filter(
			'publms_rest_controllers',
			static function ( array $controllers ): array {
				$controllers[] = ToolsController::class;
				return $controllers;
			}
		);
		if ( ! is_admin() ) {
			return;
		}
		$menu = $container->get( Menu::class );
		$menu->hooks();
		$this->add_pages( $container, $menu );
		$container->get( BuilderPage::class )->hooks();
		$container->get( Commands::class )->hooks();
		$container->get( WelcomeNotice::class )->hooks();
		$container->get( PrivateFilesNotice::class )->hooks();

		// Edit screens of the plugin's post types open the LMS menu.
		add_filter( 'parent_file', array( $this, 'parent_file' ) );
		add_filter( 'submenu_file', array( $this, 'submenu_file' ) );
	}

	/**
	 * Add the free screens to the menu.
	 *
	 * @param Container $container Service container.
	 * @param Menu      $menu      Menu.
	 */
	public function add_pages( Container $container, Menu $menu ): void {
		$container->get( CoursesPage::class )->add_page( $menu );
		$menu->add_deferred(
			static fn(): AdminPage => AdminPage::existing( 'post-new.php?post_type=' . PostTypes::COURSE, __( 'Add New Course', 'wpinterface-lms' ), PostTypes::CREATE_CAP, 11 )
		);
		$menu->add_deferred(
			static fn(): AdminPage => AdminPage::existing( 'edit-tags.php?taxonomy=publms_category&post_type=' . PostTypes::COURSE, __( 'Categories', 'wpinterface-lms' ), Capabilities::MANAGE_COURSES, 12 )
		);
		$menu->add_deferred(
			static fn(): AdminPage => AdminPage::existing( 'edit-tags.php?taxonomy=' . Taxonomies::LEVEL . '&post_type=' . PostTypes::COURSE, __( 'Levels', 'wpinterface-lms' ), Capabilities::MANAGE_COURSES, 13 )
		);
		$container->get( BuilderPage::class )->add_page( $menu );
		$container->get( ManagePages::class )->add_pages( $menu );
		$container->get( SettingsPage::class )->add_page( $menu );
		$container->get( StatusPage::class )->add_page( $menu );
	}

	/**
	 * Highlight the LMS menu on the post types' screens.
	 *
	 * @param string $parent_file Parent file.
	 */
	public function parent_file( string $parent_file ): string {
		$screen = get_current_screen();
		if ( null !== $screen && in_array( (string) $screen->post_type, PostTypes::all(), true ) ) {
			return Menu::SLUG;
		}
		return $parent_file;
	}

	/**
	 * Highlight the Courses entry on the post types' screens.
	 *
	 * @param string|null $submenu_file Submenu file.
	 */
	public function submenu_file( ?string $submenu_file ): ?string {
		global $plugin_page;
		if ( BuilderPage::SLUG === $plugin_page ) {
			return CoursesPage::SLUG;
		}
		$screen = get_current_screen();
		if ( null !== $screen && in_array( (string) $screen->post_type, PostTypes::all(), true ) && ! in_array( (string) $screen->id, array( 'edit-' . Taxonomies::CATEGORY, 'edit-' . Taxonomies::LEVEL ), true ) ) {
			return CoursesPage::SLUG;
		}
		return $submenu_file;
	}
}
