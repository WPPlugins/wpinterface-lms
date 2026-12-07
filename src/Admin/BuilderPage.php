<?php
/**
 * LMS → Course builder.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Admin;

use PublicLMS\Content\CourseRepository;
use PublicLMS\Content\PostTypes;
use PublicLMS\Core\Features\Features;
use PublicLMS\Core\Scripts;
use PublicLMS\RestApi\RestController;

defined( 'ABSPATH' ) || exit;

/**
 * Mounts the course builder (assets/src/builder) for one course: admin.php?page=publms-builder&course=ID.
 * A hidden page (no menu entry); the Courses screen, the course edit screen and the item
 * edit screens link to it.
 */
final class BuilderPage {

	public const SLUG = 'publms-builder';

	/**
	 * Constructor.
	 *
	 * @param CourseRepository $courses  Courses.
	 * @param Features         $features Feature availability.
	 */
	public function __construct(
		private readonly CourseRepository $courses,
		private readonly Features $features
	) {
	}

	/**
	 * Add the page to the menu (hidden).
	 *
	 * @param Menu $menu Menu.
	 */
	public function add_page( Menu $menu ): void {
		$menu->add_deferred(
			fn(): AdminPage => new AdminPage(
				self::SLUG,
				__( 'Course builder', 'wpinterface-lms' ),
				__( 'Course builder', 'wpinterface-lms' ),
				'edit_publms_courses',
				15,
				array( $this, 'render' ),
				array( $this, 'load' ),
				true
			)
		);
	}

	/**
	 * Attach hooks: the links into the builder.
	 */
	public function hooks(): void {
		add_filter( 'post_row_actions', array( $this, 'row_action' ), 10, 2 );
		add_action( 'add_meta_boxes', array( $this, 'meta_box' ) );
		add_filter( 'page_row_actions', array( $this, 'row_action' ), 10, 2 );
	}

	/**
	 * URL of the builder for a course.
	 *
	 * @param int $course_id Course id.
	 */
	public static function url( int $course_id ): string {
		return Menu::url( self::SLUG, array( 'course' => $course_id ) );
	}

	/**
	 * The course in the request, or null.
	 */
	private function course(): ?\PublicLMS\Content\Course {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only id; capabilities are checked.
		$id = isset( $_GET['course'] ) ? absint( wp_unslash( $_GET['course'] ) ) : 0;
		return $id > 0 ? $this->courses->find( $id ) : null;
	}

	/**
	 * Enqueue the app.
	 */
	public function load(): void {
		$course = $this->course();
		if ( null === $course || ! current_user_can( 'edit_post', $course->id ) ) {
			return;
		}
		wp_enqueue_media();
		if ( ! Scripts::enqueue( 'builder/app' ) ) {
			return;
		}
		Scripts::enqueue_style( 'builder/app', array( 'wp-components' ) );
		wp_add_inline_script(
			Scripts::handle( 'builder/app' ),
			'window.publmsBuilder=' . (string) wp_json_encode( $this->boot_data( $course->id ), JSON_HEX_TAG | JSON_HEX_AMP ) . ';',
			'before'
		);

		/**
		 * Fires when the builder is enqueued, so Pro adds its bundle after it.
		 *
		 * @since 0.2.0
		 * @param int $course_id Course id.
		 */
		// The library's editors and panels register through the builder's extension points.
		Scripts::enqueue( 'builder/library', array( Scripts::handle( 'builder/app' ) ) );
		do_action( 'publms_builder_enqueued', $course->id );
	}

	/**
	 * What the builder needs before its first request.
	 *
	 * @param int $course_id Course id.
	 * @return array<string, mixed>
	 */
	public function boot_data( int $course_id ): array {
		$data = array(
			'courseId'       => $course_id,
			'version'        => PUBLMS_VERSION,
			'edition'        => $this->features->edition(),
			'restRoot'       => esc_url_raw( rest_url( RestController::NAMESPACE ) ),
			'coursesUrl'     => CoursesPage::url(),
			'editBase'       => admin_url( 'post.php?action=edit&post=' ),
			'features'       => $this->features->report(),
			// Creating question banks and filling them is for people who manage all courses.
			'canManageBanks' => current_user_can( \PublicLMS\Core\Capabilities::MANAGE_COURSES ),
			// Teaching assistants edit; they neither start nor remove courses, items or statuses.
			'canCreate'      => current_user_can( PostTypes::CREATE_CAP ),
			'assistant'      => \PublicLMS\People\Assistants::only( get_current_user_id() ),
			'privateExposed' => \PublicLMS\Learning\Assignments\PrivateUploads::exposed(),
		);

		/**
		 * Filter the data the builder starts with.
		 *
		 * @since 0.2.0
		 * @param array<string, mixed> $data      Boot data.
		 * @param int                  $course_id Course id.
		 */
		return (array) apply_filters( 'publms_builder_boot_data', $data, $course_id );
	}

	/**
	 * The page.
	 */
	public function render(): void {
		$course = $this->course();
		if ( null === $course ) {
			echo '<div class="wrap publms-admin"><h1>' . esc_html__( 'Course builder', 'wpinterface-lms' ) . '</h1><p>' . esc_html__( 'Choose a course to build.', 'wpinterface-lms' ) . ' <a href="' . esc_url( CoursesPage::url() ) . '">' . esc_html__( 'All courses', 'wpinterface-lms' ) . '</a></p></div>';
			return;
		}
		if ( ! current_user_can( 'edit_post', $course->id ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to edit this course.', 'wpinterface-lms' ), '', array( 'response' => 403 ) );
		}
		echo '<div class="publms-admin publms-builder-wrap">';
		if ( null === Scripts::asset( 'builder/app' ) ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'The course builder is not built. Run `npm install && npm run build` in the plugin folder.', 'wpinterface-lms' ) . '</p></div>';
		}
		echo '<div id="publms-builder"></div></div>';
	}

	/**
	 * A "Builder" link on the courses list.
	 *
	 * @param array<string, string> $actions Row actions.
	 * @param \WP_Post              $post    Post.
	 * @return array<string, string>
	 */
	public function row_action( array $actions, \WP_Post $post ): array {
		if ( PostTypes::COURSE === $post->post_type && current_user_can( 'edit_post', $post->ID ) ) {
			$actions = array( 'publms_builder' => '<a href="' . esc_url( self::url( (int) $post->ID ) ) . '">' . esc_html__( 'Builder', 'wpinterface-lms' ) . '</a>' ) + $actions;
		}
		return $actions;
	}

	/**
	 * A box with the builder link on the course and item edit screens.
	 */
	public function meta_box(): void {
		foreach ( PostTypes::all() as $type ) {
			if ( PostTypes::SECTION === $type ) {
				continue;
			}
			add_meta_box(
				'publms-builder-link',
				__( 'Course builder', 'wpinterface-lms' ),
				function ( \WP_Post $post ): void {
					$course_id = PostTypes::COURSE === $post->post_type ? (int) $post->ID : (int) get_post_meta( $post->ID, \PublicLMS\Content\Meta::COURSE_ID, true );
					if ( $course_id <= 0 ) {
						echo '<p>' . esc_html__( 'Not part of a course yet.', 'wpinterface-lms' ) . '</p>';
						return;
					}
					echo '<p><a class="button button-primary" href="' . esc_url( self::url( $course_id ) ) . '">' . esc_html__( 'Open the course builder', 'wpinterface-lms' ) . '</a></p>';
				},
				$type,
				'side',
				'high'
			);
		}
	}
}
