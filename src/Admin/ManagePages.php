<?php
/**
 * The staff screens.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Admin;

use PublicLMS\Core\Capabilities;
use PublicLMS\Core\Features\Features;
use PublicLMS\Core\Scripts;
use PublicLMS\Core\Terms;
use PublicLMS\Learning\StaffQueries;
use PublicLMS\Learning\StaffScope;
use PublicLMS\People\InstructorService;
use PublicLMS\Plugin;
use PublicLMS\RestApi\RestController;

defined( 'ABSPATH' ) || exit;

/**
 * Plan A1, A2 and A4: LMS → Students, Enrollments, Grading, Questions, Reviews, Instructors,
 * Orders, Coupons, Payments, Tools, and the setup wizard. One React bundle (assets/src/admin/manage) draws every screen
 * from the REST API; the page tells it which.
 */
final class ManagePages {

	/**
	 * Screens: slug suffix, title, capability, menu position, whether hidden.
	 */
	private const SCREENS = array(
		// Reports: managers, and LMS Viewers (adoption plan R10).
		'overview'      => array( 'Overview', Capabilities::VIEW_REPORTS, 15, false ),
		'students'      => array( 'Students', 'edit_publms_courses', 20, false ),
		'enrollments'   => array( 'Enrollments', 'edit_publms_courses', 21, false ),
		'grading'       => array( 'Grading', Capabilities::GRADE, 22, false ),
		'questions'     => array( 'Questions', 'edit_publms_courses', 23, false ),
		'reviews'       => array( 'Reviews', 'edit_publms_courses', 24, false ),
		'instructors'   => array( 'Instructors', Capabilities::MANAGE_LMS, 25, false ),
		'announcements' => array( 'Announcements', 'edit_publms_courses', 26, false ),
		'certificates'  => array( 'Certificates', Capabilities::MANAGE_COURSES, 27, false ),
		'orders'        => array( 'Orders', Capabilities::MANAGE_COURSES, 30, false ),
		'coupons'       => array( 'Coupons', Capabilities::MANAGE_COURSES, 31, false ),
		'emails'        => array( 'Emails', Capabilities::MANAGE_LMS, 78, false ),
		'payments'      => array( 'Payments', Capabilities::MANAGE_LMS, 79, false ),
		'tools'         => array( 'Tools', Capabilities::MANAGE_LMS, 90, false ),
		'setup'         => array( 'Setup', Capabilities::MANAGE_LMS, 99, true ),
	);

	/**
	 * Constructor.
	 *
	 * @param Features $features Feature availability.
	 */
	public function __construct( private readonly Features $features ) {
	}

	/**
	 * Every screen: the built-in ones and those Pro adds, as [title, capability, menu position,
	 * hidden, script] (script: an extra bundle that draws the screen).
	 *
	 * @return array<string, array{0: string, 1: string, 2: int, 3: bool, 4?: string}>
	 */
	public static function screens(): array {
		/**
		 * Filters the LMS screens drawn by the admin app. Pro adds its own, with the script that
		 * draws them.
		 *
		 * @since 0.7.0
		 * @param array<string, array{0: string, 1: string, 2: int, 3: bool, 4?: string}> $screens Extra screens by slug suffix.
		 */
		$extra = (array) apply_filters( 'publms_manage_screens', array() );
		return self::SCREENS + array_filter( $extra, static fn( $row ): bool => is_array( $row ) && isset( $row[0], $row[1], $row[2] ) );
	}

	/**
	 * Slug of a screen.
	 *
	 * @param string $screen Screen.
	 */
	public static function slug( string $screen ): string {
		return 'publms-' . $screen;
	}

	/**
	 * Add the screens to the menu.
	 *
	 * @param Menu $menu Menu.
	 */
	public function add_pages( Menu $menu ): void {
		$this->add_screens( $menu, self::SCREENS );
		// Screens other modules add (Pro) are known once every module has booted: add them just
		// before the menu is built (Menu::register() runs at admin_menu priority 9).
		add_action(
			'admin_menu',
			function () use ( $menu ): void {
				$this->add_screens( $menu, array_diff_key( self::screens(), self::SCREENS ) );
			},
			8
		);
	}

	/**
	 * Add screens to the menu.
	 *
	 * @param Menu                                                                    $menu    Menu.
	 * @param array<string, array{0: string, 1: string, 2: int, 3: bool, 4?: string}> $screens Screens.
	 */
	private function add_screens( Menu $menu, array $screens ): void {
		foreach ( $screens as $screen => $row ) {
			if ( in_array( $screen, array( 'orders', 'coupons', 'payments' ), true ) && ! $this->features->is_available( 'checkout' ) ) {
				continue;
			}
			$menu->add_deferred(
				fn(): AdminPage => new AdminPage(
					self::slug( $screen ),
					self::title( $screen ),
					self::menu_title( $screen ),
					$row[1],
					$row[2],
					fn() => $this->render( $screen ),
					fn() => $this->load( $screen ),
					(bool) ( $row[3] ?? false )
				)
			);
		}
	}

	/**
	 * Translated title of a screen.
	 *
	 * @param string $screen Screen.
	 */
	private static function title( string $screen ): string {
		return match ( $screen ) {
			'overview' => __( 'Overview', 'wpinterface-lms' ),
			'students' => Terms::label( Terms::STUDENT, Terms::PLURAL ),
			'enrollments' => __( 'Enrollments', 'wpinterface-lms' ),
			'grading' => __( 'Grading', 'wpinterface-lms' ),
			'questions' => __( 'Questions', 'wpinterface-lms' ),
			'reviews' => __( 'Reviews', 'wpinterface-lms' ),
			'instructors' => Terms::label( Terms::INSTRUCTOR, Terms::PLURAL ),
			'announcements' => __( 'Announcements', 'wpinterface-lms' ),
			'certificates' => __( 'Certificates', 'wpinterface-lms' ),
			'orders' => __( 'Orders', 'wpinterface-lms' ),
			'coupons' => __( 'Coupons', 'wpinterface-lms' ),
			'payments' => __( 'Payments', 'wpinterface-lms' ),
			'emails' => __( 'Emails', 'wpinterface-lms' ),
			'tools' => __( 'Tools', 'wpinterface-lms' ),
			'setup' => __( 'Set up WPInterface LMS', 'wpinterface-lms' ),
			default => (string) ( self::screens()[ $screen ][0] ?? $screen ),
		};
	}

	/**
	 * Menu label, with a count of what waits where it matters.
	 *
	 * @param string $screen Screen.
	 */
	private static function menu_title( string $screen ): string {
		$count  = 0;
		$plugin = Plugin::instance();
		if ( null !== $plugin && 'grading' === $screen && $plugin->container()->has( StaffQueries::class ) ) {
			$count = $plugin->container()->get( StaffQueries::class )->waiting( StaffScope::courses( get_current_user_id() ) );
		} elseif ( null !== $plugin && 'orders' === $screen && $plugin->container()->has( \PublicLMS\Commerce\Orders\OrderRepository::class ) ) {
			$count = $plugin->container()->get( \PublicLMS\Commerce\Orders\OrderRepository::class )->query( 'on-hold', '', 1, 1 )['total'];
		} elseif ( null !== $plugin && 'instructors' === $screen && $plugin->container()->has( InstructorService::class ) && current_user_can( Capabilities::MANAGE_LMS ) ) {
			$count = $plugin->container()->get( InstructorService::class )->pending_count();
		}
		$title = self::title( $screen );
		if ( $count > 0 ) {
			$title .= sprintf( ' <span class="awaiting-mod count-%1$d"><span class="pending-count">%2$s</span></span>', $count, esc_html( number_format_i18n( $count ) ) );
		}
		return $title;
	}

	/**
	 * Enqueue the app with what the screen needs.
	 *
	 * @param string $screen Screen.
	 */
	public function load( string $screen ): void {
		if ( ! Scripts::enqueue( 'admin/manage' ) ) {
			return;
		}
		Scripts::enqueue_style( 'admin/manage', array( 'wp-components' ) );
		$extra = (string) ( self::screens()[ $screen ][4] ?? '' );
		if ( '' !== $extra ) {
			Scripts::enqueue( $extra, array( Scripts::handle( 'admin/manage' ) ) );
		}
		/**
		 * Fires when an LMS screen's app is enqueued, so Pro can add to free screens (the AI
		 * feedback draft on Grading).
		 *
		 * @since 0.8.0
		 * @param string $screen Screen.
		 */
		do_action( 'publms_manage_enqueued', $screen );
		if ( 'certificates' === $screen ) {
			// The designer picks logos, signatures and backgrounds from the media library.
			wp_enqueue_media();
		}
		$urls = array();
		foreach ( array_keys( self::screens() ) as $key ) {
			$urls[ $key ] = Menu::url( self::slug( $key ) );
		}
		wp_add_inline_script(
			Scripts::handle( 'admin/manage' ),
			'window.publmsManage=' . (string) wp_json_encode(
				array(
					'screen'     => $screen,
					'restRoot'   => esc_url_raw( rest_url( RestController::NAMESPACE ) ),
					'urls'       => $urls + array(
						'settings' => Menu::url( SettingsPage::SLUG ),
						'status'   => Menu::url( StatusPage::SLUG ),
						'courses'  => Menu::url( CoursesPage::SLUG ),
						'builder'  => Menu::url( BuilderPage::SLUG ),
						'site'     => home_url( '/' ),
						'users'    => admin_url( 'users.php' ),
					),
					'canManage'  => current_user_can( Capabilities::MANAGE_LMS ),
					'canEnroll'  => current_user_can( Capabilities::ENROLL_OTHERS ) || current_user_can( 'edit_publms_courses' ),
					'canOthers'  => current_user_can( 'edit_others_publms_courses' ),
					'edition'    => $this->features->edition(),
					'dateFormat' => (string) get_option( 'date_format' ),
				),
				JSON_HEX_TAG | JSON_HEX_AMP
			) . ';',
			'before'
		);
	}

	/**
	 * The page.
	 *
	 * @param string $screen Screen.
	 */
	public function render( string $screen ): void {
		$row = self::screens()[ $screen ] ?? null;
		if ( null === $row || ! current_user_can( $row[1] ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to view this page.', 'wpinterface-lms' ), '', array( 'response' => 403 ) );
		}
		echo '<div class="wrap publms-admin publms-manage publms-manage--' . esc_attr( $screen ) . '">';
		echo '<h1 class="wp-heading-inline">' . esc_html( self::title( $screen ) ) . '</h1><hr class="wp-header-end">';
		if ( null === Scripts::asset( 'admin/manage' ) ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'This screen is not built. Run `npm install && npm run build` in the plugin folder.', 'wpinterface-lms' ) . '</p></div>';
		}
		echo '<div id="publms-manage" data-screen="' . esc_attr( $screen ) . '"></div></div>';
	}
}
