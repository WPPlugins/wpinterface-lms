<?php
/**
 * The plugin's roles.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Student, instructor and manager roles (plan Section 5.3). Capabilities::add() grants the
 * plugin's capabilities to them once they exist.
 */
final class Roles {

	public const STUDENT    = 'publms_student';
	public const INSTRUCTOR = 'publms_instructor';
	public const MANAGER    = 'publms_manager';
	// Adoption plan R10 (1.0.0): helps the instructors they are linked to; sees reports only.
	public const ASSISTANT = 'publms_assistant';
	public const VIEWER    = 'publms_viewer';

	/**
	 * Every role the plugin defines.
	 *
	 * @return list<string>
	 */
	public static function all(): array {
		return array( self::STUDENT, self::INSTRUCTOR, self::MANAGER, self::ASSISTANT, self::VIEWER );
	}

	/**
	 * Display names, translated, with the site's own words (Terms). Call on or after init.
	 *
	 * @return array<string, string>
	 */
	public static function labels(): array {
		return array(
			self::STUDENT    => Terms::label( Terms::STUDENT ),
			self::INSTRUCTOR => Terms::label( Terms::INSTRUCTOR ),
			self::MANAGER    => __( 'LMS Manager', 'wpinterface-lms' ),
			self::ASSISTANT  => __( 'Teaching assistant', 'wpinterface-lms' ),
			self::VIEWER     => __( 'LMS Viewer', 'wpinterface-lms' ),
		);
	}

	/**
	 * Attach the hooks that show the site's own words as role names.
	 */
	public static function hooks(): void {
		add_action( 'init', static fn() => self::rename( wp_roles() ), 20 );
		// The roles object is rebuilt on switch_to_blog() and for_site().
		add_action( 'wp_roles_init', array( self::class, 'rename' ) );
		add_filter( 'editable_roles', array( self::class, 'rename_editable' ) );
	}

	/**
	 * Names the site renamed (Terms), by role.
	 *
	 * @return array<string, string>
	 */
	private static function renamed(): array {
		// Translations are not ready before init.
		if ( ! did_action( 'init' ) ) {
			return array();
		}
		$names = array();
		foreach ( array(
			self::STUDENT    => Terms::STUDENT,
			self::INSTRUCTOR => Terms::INSTRUCTOR,
		) as $role => $noun ) {
			if ( Terms::renamed( $noun ) ) {
				$names[ $role ] = Terms::label( $noun );
			}
		}
		return $names;
	}

	/**
	 * Show renamed roles under the site's words (Users screen, role filters). Only the names in
	 * memory change: the stored roles keep theirs, so turning the words off restores them.
	 *
	 * @param \WP_Roles $roles Roles object.
	 */
	public static function rename( \WP_Roles $roles ): void {
		foreach ( self::renamed() as $role => $name ) {
			if ( isset( $roles->role_names[ $role ] ) ) {
				$roles->role_names[ $role ] = $name;
			}
		}
	}

	/**
	 * The same for the role dropdowns, which read the stored roles.
	 *
	 * @param mixed $roles Editable roles.
	 * @return array<string, mixed>
	 */
	public static function rename_editable( $roles ): array {
		$roles = (array) $roles;
		foreach ( self::renamed() as $role => $name ) {
			if ( isset( $roles[ $role ] ) && is_array( $roles[ $role ] ) ) {
				$roles[ $role ]['name'] = $name;
			}
		}
		return $roles;
	}

	/**
	 * WordPress capabilities each role starts with, besides the plugin's own (Capabilities::map()).
	 *
	 * @return array<string, array<string, bool>>
	 */
	public static function base_caps(): array {
		return array(
			self::STUDENT    => array( 'read' => true ),
			self::INSTRUCTOR => array(
				'read'         => true,
				'upload_files' => true,
			),
			self::MANAGER    => array(
				'read'         => true,
				'upload_files' => true,
				'list_users'   => true,
			),
			self::ASSISTANT  => array(
				'read'         => true,
				'upload_files' => true,
			),
			self::VIEWER     => array( 'read' => true ),
		);
	}

	/**
	 * Create the roles that do not exist yet. Runs on install and upgrade.
	 */
	public static function add(): void {
		// Role names are stored untranslated-safe: WordPress keeps the display name it got at
		// creation, so they are added with English names and translated where listed.
		$names = array(
			self::STUDENT    => 'Student',
			self::INSTRUCTOR => 'Instructor',
			self::MANAGER    => 'LMS Manager',
			self::ASSISTANT  => 'Teaching assistant',
			self::VIEWER     => 'LMS Viewer',
		);
		foreach ( self::base_caps() as $role => $caps ) {
			if ( null === get_role( $role ) ) {
				add_role( $role, $names[ $role ], $caps );
			}
		}
	}

	/**
	 * Remove the roles. Users who only had one of them fall back to no role.
	 */
	public static function remove(): void {
		foreach ( self::all() as $role ) {
			remove_role( $role );
		}
	}

	/**
	 * Whether a user teaches: has the instructor role or the teach capability.
	 *
	 * @param int $user_id User id.
	 */
	public static function is_instructor( int $user_id ): bool {
		return user_can( $user_id, Capabilities::TEACH );
	}
}
