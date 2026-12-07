<?php
/**
 * LMS → Settings.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Admin;

use PublicLMS\Core\Capabilities;
use PublicLMS\Core\Features\Features;
use PublicLMS\Core\Scripts;
use PublicLMS\RestApi\RestController;

defined( 'ABSPATH' ) || exit;

/**
 * Mounts the settings app (assets/src/admin/app), which reads and writes the settings through
 * the REST API. Without a build it says so instead of showing an empty page.
 */
final class SettingsPage {

	public const SLUG = 'publms-settings';

	/**
	 * Constructor.
	 *
	 * @param Features $features Feature availability.
	 */
	public function __construct( private readonly Features $features ) {
	}

	/**
	 * Add the page to the menu.
	 *
	 * @param Menu $menu Menu.
	 */
	public function add_page( Menu $menu ): void {
		$menu->add_deferred(
			fn(): AdminPage => new AdminPage(
				self::SLUG,
				__( 'WPInterface LMS settings', 'wpinterface-lms' ),
				__( 'Settings', 'wpinterface-lms' ),
				Capabilities::MANAGE_LMS,
				80,
				array( $this, 'render' ),
				array( $this, 'load' )
			)
		);
	}

	/**
	 * Page URL.
	 */
	public static function url(): string {
		return Menu::url( self::SLUG );
	}

	/**
	 * Enqueue the app.
	 */
	public function load(): void {
		if ( ! Scripts::enqueue( 'admin/app' ) ) {
			return;
		}
		Scripts::enqueue_style( 'admin/app', array( 'wp-components' ) );
		wp_add_inline_script(
			Scripts::handle( 'admin/app' ),
			'window.publmsAdmin=' . (string) wp_json_encode( $this->boot_data(), JSON_HEX_TAG | JSON_HEX_AMP ) . ';',
			'before'
		);

		/**
		 * Fires when the admin app is enqueued, so Pro adds its bundle after it.
		 *
		 * @since 0.1.0
		 */
		do_action( 'publms_admin_app_enqueued' );
	}

	/**
	 * What the app needs before its first request.
	 *
	 * @return array<string, mixed>
	 */
	public function boot_data(): array {
		$data = array(
			'version'   => PUBLMS_VERSION,
			'edition'   => $this->features->edition(),
			'restRoot'  => esc_url_raw( rest_url( RestController::NAMESPACE ) ),
			'features'  => $this->features->report(),
			'statusUrl' => StatusPage::url(),
			'labels'    => self::labels(),
		);

		/**
		 * Filter the data the admin app starts with.
		 *
		 * @since 0.1.0
		 * @param array<string, mixed> $data Boot data.
		 */
		return (array) apply_filters( 'publms_admin_app_data', $data );
	}

	/**
	 * The page.
	 */
	public function render(): void {
		if ( ! current_user_can( Capabilities::MANAGE_LMS ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to view this page.', 'wpinterface-lms' ), '', array( 'response' => 403 ) );
		}
		echo '<div class="wrap publms-admin"><h1>' . esc_html__( 'WPInterface LMS settings', 'wpinterface-lms' ) . '</h1>';
		if ( null === Scripts::asset( 'admin/app' ) ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'The admin app is not built. Run `npm install && npm run build` in the plugin folder.', 'wpinterface-lms' ) . '</p></div>';
		}
		echo '<div id="publms-admin-app"></div></div>';
	}

	/**
	 * Labels for the core settings' fields and choices (Pro adds its own).
	 *
	 * @return array<string, string>
	 */
	public static function labels(): array {
		return array(
			'courses_per_page'                   => __( 'Courses per page', 'wpinterface-lms' ),
			'instructor_registration'            => __( 'Let visitors apply to become instructors', 'wpinterface-lms' ),
			'instructor_review'                  => __( 'Review instructors’ courses before they go live', 'wpinterface-lms' ),
			'public_profiles'                    => __( 'Public instructor profiles', 'wpinterface-lms' ),
			'complete_mode'                      => __( 'How lessons are completed', 'wpinterface-lms' ),
			'manual'                             => __( 'The student presses “Mark complete”', 'wpinterface-lms' ),
			'automatic'                          => __( 'Automatically, when the student opens the lesson', 'wpinterface-lms' ),
			'allow_retake'                       => __( 'Let students retake a completed course', 'wpinterface-lms' ),
			'activity_retention_days'            => __( 'Keep the activity history for this many days', 'wpinterface-lms' ),
			'reviews_moderation'                 => __( 'Hold new course reviews until someone approves them', 'wpinterface-lms' ),
			'from_name'                          => __( 'Sender name (empty: WordPress’s default)', 'wpinterface-lms' ),
			'from_email'                         => __( 'Sender email address (empty: WordPress’s default)', 'wpinterface-lms' ),
			'enrolled'                           => __( 'Email students when they enroll', 'wpinterface-lms' ),
			'completed'                          => __( 'Email students when they complete a course', 'wpinterface-lms' ),
			'graded'                             => __( 'Email students when their work is graded', 'wpinterface-lms' ),
			'qa'                                 => __( 'Email about new questions and answers', 'wpinterface-lms' ),
			'instructor'                         => __( 'Email about instructor applications', 'wpinterface-lms' ),
			'announcement'                       => __( 'Email course announcements to enrolled students', 'wpinterface-lms' ),
			'order_receipt'                      => __( 'Email buyers their receipt or payment instructions', 'wpinterface-lms' ),
			'order_refunded'                     => __( 'Email buyers when an order is refunded', 'wpinterface-lms' ),
			'order_admin'                        => __( 'Email the store about new orders', 'wpinterface-lms' ),
			'reminder'                           => __( 'Remind students who stopped learning', 'wpinterface-lms' ),
			'reminder_days'                      => __( 'Send a reminder after this many days without progress', 'wpinterface-lms' ),
			'reminder_max'                       => __( 'Reminders per course, at most', 'wpinterface-lms' ),
			'unlocked'                           => __( 'Email students when scheduled lessons open (one email a day at most)', 'wpinterface-lms' ),
			'delete_data_on_uninstall'           => __( 'Delete all data on uninstall', 'wpinterface-lms' ),
			'keep_certificates_of_deleted_users' => __( 'Keep the certificates of deleted accounts, so their codes still verify', 'wpinterface-lms' ),
			'debug_logging'                      => __( 'Write debug messages to the log', 'wpinterface-lms' ),
		);
	}
}
