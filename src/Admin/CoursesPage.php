<?php
/**
 * LMS → Courses.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Admin;

use PublicLMS\Content\PostTypes;
use PublicLMS\Core\Features\Features;
use PublicLMS\Core\Scripts;
use PublicLMS\Core\Terms;

defined( 'ABSPATH' ) || exit;

/**
 * The courses list as a DataViews app (assets/src/admin/courses): search, filters, sorting,
 * pagination and the actions (builder, edit, duplicate, trash) through the REST API. The
 * classic edit.php list stays reachable for bulk edit and quick edit.
 */
final class CoursesPage {

	// The menu's own slug: Courses is the page the LMS menu opens, so WordPress adds no
	// separate entry named after the menu.
	public const SLUG = Menu::SLUG;

	/**
	 * Constructor.
	 *
	 * @param Features $features Feature availability.
	 */
	public function __construct( private readonly Features $features ) {
	}

	/**
	 * Add the page to the menu as its first entry.
	 *
	 * @param Menu $menu Menu.
	 */
	public function add_page( Menu $menu ): void {
		$menu->add_deferred(
			fn(): AdminPage => new AdminPage(
				self::SLUG,
				Terms::label( Terms::COURSE, Terms::PLURAL ),
				Terms::label( Terms::COURSE, Terms::PLURAL ),
				'edit_publms_courses',
				5,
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
		if ( ! Scripts::enqueue( 'admin/courses' ) ) {
			return;
		}
		Scripts::enqueue_style( 'admin/courses', array( 'wp-components' ) );
		wp_add_inline_script(
			Scripts::handle( 'admin/courses' ),
			'window.publmsCourses=' . (string) wp_json_encode(
				array(
					'restRoot'   => esc_url_raw( rest_url( \PublicLMS\RestApi\RestController::NAMESPACE ) ),
					'builderUrl' => Menu::url( BuilderPage::SLUG ),
					'newUrl'     => admin_url( 'post-new.php?post_type=' . PostTypes::COURSE ),
					'classicUrl' => admin_url( 'edit.php?post_type=' . PostTypes::COURSE ),
					'canPublish' => \PublicLMS\Content\PublishingPolicy::may_publish(),
					'canOthers'  => current_user_can( 'edit_others_publms_courses' ),
					// Teaching assistants neither start, copy nor remove courses (adoption plan R10).
					'canCreate'  => current_user_can( PostTypes::CREATE_CAP ),
					'canDelete'  => ! \PublicLMS\People\Assistants::only( get_current_user_id() ),
					'edition'    => $this->features->edition(),
					'features'   => $this->features->report(),
				),
				JSON_HEX_TAG | JSON_HEX_AMP
			) . ';',
			'before'
		);
	}

	/**
	 * The page.
	 */
	public function render(): void {
		echo '<div class="wrap publms-admin publms-courses"><h1 class="wp-heading-inline">' . esc_html( Terms::label( Terms::COURSE, Terms::PLURAL ) ) . '</h1> ';
		if ( current_user_can( PostTypes::CREATE_CAP ) ) {
			echo '<a href="' . esc_url( admin_url( 'post-new.php?post_type=' . PostTypes::COURSE ) ) . '" class="page-title-action">' . esc_html__( 'Add New Course', 'wpinterface-lms' ) . '</a>';
		}
		echo '<hr class="wp-header-end">';
		if ( null === Scripts::asset( 'admin/courses' ) ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'The courses screen is not built. Run `npm install && npm run build` in the plugin folder.', 'wpinterface-lms' ) . '</p></div>';
		}
		echo '<div id="publms-courses"></div></div>';
	}
}
