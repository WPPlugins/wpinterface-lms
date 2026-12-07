<?php
/**
 * Plugin capabilities.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Custom capabilities and the roles that get them (plan Sections 4.4 and 5.3).
 *
 * Settings, tools and the license stay with administrators (MANAGE_LMS). Managers run the
 * school: every course, every student, grading, enrollment and reports. Instructors teach their
 * own courses and grade their students. Students learn.
 */
final class Capabilities {

	public const MANAGE_LMS     = 'publms_manage_lms';
	public const MANAGE_COURSES = 'publms_manage_courses';
	public const TEACH          = 'publms_teach';
	public const GRADE          = 'publms_grade';
	public const ENROLL_OTHERS  = 'publms_enroll_others';
	public const VIEW_REPORTS   = 'publms_view_reports';
	public const LEARN          = 'publms_learn';
	// Adoption plan R10: works in the courses of the instructors one is linked to.
	public const ASSIST = 'publms_assist';

	/**
	 * Roles already granted the capabilities. Roles are granted once, so an administrator
	 * who later removes a capability from a role is never overridden.
	 */
	public const GRANTED_OPTION = 'publms_capabilities_granted';

	/**
	 * Every capability the plugin defines, besides the post type capabilities.
	 *
	 * @return list<string>
	 */
	public static function all(): array {
		return array( self::MANAGE_LMS, self::MANAGE_COURSES, self::TEACH, self::GRADE, self::ENROLL_OTHERS, self::VIEW_REPORTS, self::LEARN, self::ASSIST );
	}

	/**
	 * Capabilities of the plugin's post types (capability_type "publms_course", map_meta_cap).
	 *
	 * @param bool $others Include the capabilities over other people's courses.
	 * @return list<string>
	 */
	public static function post_type_caps( bool $others ): array {
		$caps = array(
			'edit_publms_course',
			'read_publms_course',
			'delete_publms_course',
			'edit_publms_courses',
			'publish_publms_courses',
			'delete_publms_courses',
			'edit_published_publms_courses',
			'delete_published_publms_courses',
		);
		if ( $others ) {
			// Reading private courses is for those who manage everyone's: an instructor reads
			// their own private courses as their author.
			array_push( $caps, 'edit_others_publms_courses', 'delete_others_publms_courses', 'read_private_publms_courses', 'edit_private_publms_courses', 'delete_private_publms_courses' );
		}
		return $caps;
	}

	/**
	 * Capabilities granted per role.
	 *
	 * @return array<string, list<string>>
	 */
	public static function map(): array {
		$map = array(
			// Everything except being an assistant, which only limits.
			'administrator'   => array_merge( array_values( array_diff( self::all(), array( self::ASSIST ) ) ), self::post_type_caps( true ) ),
			'editor'          => array_merge( array( self::MANAGE_COURSES, self::GRADE, self::ENROLL_OTHERS, self::VIEW_REPORTS, self::LEARN ), self::post_type_caps( true ) ),
			Roles::MANAGER    => array_merge( array( self::MANAGE_COURSES, self::TEACH, self::GRADE, self::ENROLL_OTHERS, self::VIEW_REPORTS, self::LEARN ), self::post_type_caps( true ) ),
			Roles::INSTRUCTOR => array_merge( array( self::TEACH, self::GRADE, self::LEARN ), self::post_type_caps( false ) ),
			Roles::STUDENT    => array( self::LEARN ),
			// Assistants grade and edit, without publishing or deleting, in the courses of the
			// instructors they are linked to (People\Assistants); viewers read reports.
			Roles::ASSISTANT  => array( self::ASSIST, self::GRADE, self::LEARN, 'edit_publms_courses', 'edit_published_publms_courses' ),
			Roles::VIEWER     => array( self::VIEW_REPORTS, self::LEARN ),
			// Customers and subscribers learn too: a store sells courses to customers.
			'subscriber'      => array( self::LEARN ),
			'customer'        => array( self::LEARN ),
		);

		/**
		 * Filter which roles receive the plugin's capabilities on install.
		 *
		 * @since 0.1.0
		 * @param array<string, list<string>> $map Capabilities keyed by role.
		 */
		return (array) apply_filters( 'publms_role_capabilities', $map );
	}

	/**
	 * Grant capabilities to roles that exist and have not been granted yet. Runs on install
	 * and upgrade, after Roles::add().
	 */
	public static function add(): void {
		$granted = get_option( self::GRANTED_OPTION, array() );
		$granted = is_array( $granted ) ? $granted : array();
		$changed = false;

		foreach ( self::map() as $role_name => $caps ) {
			if ( in_array( $role_name, $granted, true ) ) {
				continue;
			}
			$role = get_role( $role_name );
			if ( null === $role ) {
				continue;
			}
			foreach ( (array) $caps as $cap ) {
				$role->add_cap( (string) $cap );
			}
			$granted[] = $role_name;
			$changed   = true;
		}

		if ( $changed ) {
			update_option( self::GRANTED_OPTION, array_values( array_unique( $granted ) ), false );
		}
	}

	/**
	 * Remove the plugin's capabilities from every role.
	 */
	public static function remove(): void {
		$caps = array_merge( self::all(), self::post_type_caps( true ) );
		foreach ( wp_roles()->role_objects as $role ) {
			foreach ( $caps as $cap ) {
				$role->remove_cap( $cap );
			}
		}
		delete_option( self::GRANTED_OPTION );
	}
}
