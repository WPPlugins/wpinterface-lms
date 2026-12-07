<?php
/**
 * The plugin's post types.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Content;

use PublicLMS\Core\Terms;

defined( 'ABSPATH' ) || exit;

/**
 * Courses are public with an archive and a block template. Lessons, quizzes and assignments have
 * their own URLs under the course (the learning area renders them) but no archive. Sections
 * are private: they order the curriculum and never render alone.
 *
 * Every type shares the capability type "publms_course" (Capabilities::post_type_caps()), so an
 * instructor who may edit a course may edit its content.
 */
final class PostTypes {

	public const COURSE     = 'publms_course';
	public const CREATE_CAP = 'publms_create_courses';
	public const SECTION    = 'publms_section';
	public const LESSON     = 'publms_lesson';
	public const QUIZ       = 'publms_quiz';
	public const ASSIGNMENT = 'publms_assignment';

	public const CAPABILITY_TYPE = array( 'publms_course', 'publms_courses' );

	/**
	 * Every post type.
	 *
	 * @return list<string>
	 */
	public static function all(): array {
		return array( self::COURSE, self::SECTION, self::LESSON, self::QUIZ, self::ASSIGNMENT );
	}

	/**
	 * Curriculum item types: what a section contains.
	 *
	 * @return list<string>
	 */
	public static function items(): array {
		return array( self::LESSON, self::QUIZ, self::ASSIGNMENT );
	}

	/**
	 * Register the post types. Hooked to init.
	 */
	public function register(): void {
		/**
		 * Filter the course archive slug.
		 *
		 * @since 0.1.0
		 * @param string $slug Slug, "courses" by default.
		 */
		$base = sanitize_title( (string) apply_filters( 'publms_course_slug', 'courses' ) );
		$base = '' === $base ? 'courses' : $base;

		register_post_type(
			self::COURSE,
			array(
				'labels'              => $this->labels( __( 'Course', 'wpinterface-lms' ), __( 'Courses', 'wpinterface-lms' ), Terms::COURSE ),
				'description'         => __( 'Courses students enroll in.', 'wpinterface-lms' ),
				'public'              => true,
				'show_ui'             => true,
				'show_in_menu'        => false,
				'show_in_rest'        => true,
				'rest_base'           => 'publms-courses',
				'menu_icon'           => 'dashicons-welcome-learn-more',
				'has_archive'         => $base,
				'rewrite'             => array(
					'slug'       => $base,
					'with_front' => false,
				),
				'capability_type'     => self::CAPABILITY_TYPE,
				// Starting a course is its own capability (granted to everyone who edits courses,
				// except teaching assistants, who work in other people's: adoption plan R10).
				'capabilities'        => array( 'create_posts' => self::CREATE_CAP ),
				'map_meta_cap'        => true,
				'hierarchical'        => false,
				'supports'            => array( 'title', 'editor', 'excerpt', 'thumbnail', 'author', 'revisions', 'custom-fields' ),
				'taxonomies'          => array( Taxonomies::CATEGORY, Taxonomies::TAG, Taxonomies::LEVEL ),
				'template'            => array(),
				'exclude_from_search' => false,
			)
		);

		register_post_type(
			self::SECTION,
			array(
				'labels'              => $this->labels( __( 'Section', 'wpinterface-lms' ), __( 'Sections', 'wpinterface-lms' ) ),
				'description'         => __( 'A chapter of a course.', 'wpinterface-lms' ),
				'public'              => false,
				'show_ui'             => false,
				'show_in_rest'        => true,
				'rest_base'           => 'publms-sections',
				'capability_type'     => self::CAPABILITY_TYPE,
				'map_meta_cap'        => true,
				'hierarchical'        => false,
				'supports'            => array( 'title', 'editor', 'page-attributes', 'custom-fields' ),
				'rewrite'             => false,
				'query_var'           => false,
				'exclude_from_search' => true,
			)
		);

		$items = array(
			self::LESSON     => array(
				'singular' => __( 'Lesson', 'wpinterface-lms' ),
				'plural'   => __( 'Lessons', 'wpinterface-lms' ),
				'term'     => Terms::LESSON,
				'slug'     => 'lesson',
				'rest'     => 'publms-lessons',
				'supports' => array( 'title', 'editor', 'thumbnail', 'author', 'revisions', 'page-attributes', 'custom-fields' ),
			),
			self::QUIZ       => array(
				'singular' => __( 'Quiz', 'wpinterface-lms' ),
				'plural'   => __( 'Quizzes', 'wpinterface-lms' ),
				'term'     => '',
				'slug'     => 'quiz',
				'rest'     => 'publms-quizzes',
				'supports' => array( 'title', 'editor', 'author', 'revisions', 'page-attributes', 'custom-fields' ),
			),
			self::ASSIGNMENT => array(
				'singular' => __( 'Assignment', 'wpinterface-lms' ),
				'plural'   => __( 'Assignments', 'wpinterface-lms' ),
				'term'     => '',
				'slug'     => 'assignment',
				'rest'     => 'publms-assignments',
				'supports' => array( 'title', 'editor', 'author', 'revisions', 'page-attributes', 'custom-fields' ),
			),
		);
		foreach ( $items as $type => $item ) {
			register_post_type(
				$type,
				array(
					'labels'              => $this->labels( $item['singular'], $item['plural'], $item['term'] ),
					'public'              => true,
					'show_ui'             => true,
					'show_in_menu'        => false,
					'show_in_nav_menus'   => false,
					'show_in_rest'        => true,
					'rest_base'           => $item['rest'],
					'has_archive'         => false,
					'rewrite'             => array(
						'slug'       => $base . '/' . $item['slug'],
						'with_front' => false,
					),
					'capability_type'     => self::CAPABILITY_TYPE,
					'map_meta_cap'        => true,
					'hierarchical'        => false,
					'supports'            => $item['supports'],
					'exclude_from_search' => true,
				)
			);
			// The course type's own rules (registered first) would read /courses/lesson/{slug}/ as
			// an attachment of a course called "lesson"; this rule wins for items.
			add_rewrite_rule( '^' . preg_quote( $base, '#' ) . '/' . $item['slug'] . '/([^/]+)/?$', 'index.php?' . $type . '=$matches[1]', 'top' );
		}//end foreach

		self::register_meta();
	}

	/**
	 * Post meta the builder and the learning area read through REST. Phase 1 adds the
	 * curriculum and item settings; Phase 0 registers the course's core fields.
	 */
	public static function register_meta(): void {
		$fields = array(
			self::COURSE  => array(
				Meta::CURRICULUM_VERSION => 'integer',
			),
			self::SECTION => array(
				Meta::COURSE_ID => 'integer',
			),
		);
		foreach ( self::items() as $item ) {
			$fields[ $item ] = array(
				Meta::COURSE_ID  => 'integer',
				Meta::SECTION_ID => 'integer',
				Meta::PREVIEW    => 'boolean',
			);
		}
		foreach ( array( self::COURSE, self::LESSON, self::QUIZ, self::ASSIGNMENT ) as $type ) {
			register_post_meta(
				$type,
				Meta::settings_key( $type ),
				array(
					'type'              => 'object',
					'single'            => true,
					'default'           => Meta::defaults( $type ),
					'show_in_rest'      => array(
						'schema' => array(
							'type'                 => 'object',
							'additionalProperties' => true,
						),
					),
					'auth_callback'     => static fn( bool $allowed, string $meta_key, int $post_id ): bool => current_user_can( 'edit_post', $post_id ),
					'sanitize_callback' => static fn( $value ) => Meta::sanitize( $type, is_array( $value ) ? $value : array() ),
				)
			);
		}
		foreach ( $fields as $type => $keys ) {
			foreach ( $keys as $key => $meta_type ) {
				register_post_meta(
					$type,
					$key,
					array(
						'type'              => $meta_type,
						'single'            => true,
						'show_in_rest'      => true,
						// Where an item sits (its course and section) and the curriculum version are
						// read-only over REST: only the course builder's own routes, which check the
						// course too, change them.
						'auth_callback'     => static fn( bool $allowed, string $meta_key, int $post_id ): bool => Meta::PREVIEW === $meta_key && current_user_can( 'edit_post', $post_id ),
						'sanitize_callback' => static fn( $value ) => 'integer' === $meta_type ? absint( $value ) : (bool) $value,
					)
				);
			}
		}
	}

	/**
	 * Flush rewrite rules once after an install or upgrade changed them. Hooked late on init.
	 */
	public static function maybe_flush_rewrite(): void {
		// Kept (as 0) rather than deleted, so the check costs no query on later requests.
		if ( \PublicLMS\Core\AutoOption::get( 'publms_flush_rewrite', 0 ) ) {
			update_option( 'publms_flush_rewrite', 0, true );
			flush_rewrite_rules( false );
			return;
		}
		if ( self::rules_lost( get_option( 'rewrite_rules' ) ) && false === get_transient( 'publms_rewrite_repaired' ) ) {
			// At most once an hour, in case something keeps removing them.
			set_transient( 'publms_rewrite_repaired', 1, HOUR_IN_SECONDS );
			flush_rewrite_rules( false );
		}
	}

	/**
	 * Whether stored permalink rules have none for courses: they were saved while the plugin was
	 * inactive, for example while another LMS plugin that also uses /courses/ was active. Its
	 * rules stay after it is deactivated, and course pages then open the home page.
	 *
	 * @param mixed $rules The stored rewrite_rules option (already in memory: it is autoloaded).
	 */
	public static function rules_lost( $rules ): bool {
		if ( ! is_array( $rules ) || array() === $rules || '' === (string) get_option( 'permalink_structure' ) ) {
			return false;
		}
		foreach ( $rules as $query ) {
			if ( str_contains( (string) $query, self::COURSE . '=' ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Labels for a post type.
	 *
	 * The standalone names (name, singular_name, all_items, menu_name) use the site's own words
	 * for the type (Terms); the sentences keep the plugin's translated word.
	 *
	 * @param string $singular Singular name.
	 * @param string $plural   Plural name.
	 * @param string $term     Terms noun for the type, or '' when it has none.
	 * @return array<string, string>
	 */
	private function labels( string $singular, string $plural, string $term = '' ): array {
		$name     = '' === $term ? $plural : Terms::label( $term, Terms::PLURAL );
		$one_name = '' === $term ? $singular : Terms::label( $term, Terms::SINGULAR );
		return array(
			'name'               => $name,
			'singular_name'      => $one_name,
			/* translators: %s: singular post type name. */
			'add_new_item'       => sprintf( __( 'Add New %s', 'wpinterface-lms' ), $singular ),
			/* translators: %s: singular post type name. */
			'edit_item'          => sprintf( __( 'Edit %s', 'wpinterface-lms' ), $singular ),
			/* translators: %s: singular post type name. */
			'new_item'           => sprintf( __( 'New %s', 'wpinterface-lms' ), $singular ),
			/* translators: %s: singular post type name. */
			'view_item'          => sprintf( __( 'View %s', 'wpinterface-lms' ), $singular ),
			/* translators: %s: plural post type name. */
			'search_items'       => sprintf( __( 'Search %s', 'wpinterface-lms' ), $plural ),
			/* translators: %s: plural post type name. */
			'not_found'          => sprintf( __( 'No %s found.', 'wpinterface-lms' ), strtolower( $plural ) ),
			/* translators: %s: plural post type name. */
			'not_found_in_trash' => sprintf( __( 'No %s found in Trash.', 'wpinterface-lms' ), strtolower( $plural ) ),
			'all_items'          => $name,
			'menu_name'          => $name,
		);
	}

	/**
	 * Grant "start a course" to everyone who edits courses, except people who only assist.
	 * Hooked on user_has_cap; reads the capabilities WordPress passes, so it never recurses.
	 *
	 * @param mixed $allcaps The user's capabilities.
	 * @return array<string, bool>
	 */
	public static function grant_create( $allcaps ): array {
		$allcaps    = (array) $allcaps;
		$assistant  = ! empty( $allcaps['publms_assist'] ) && empty( $allcaps['publms_teach'] ) && empty( $allcaps['publms_manage_courses'] );
		$can_create = ! empty( $allcaps['edit_publms_courses'] ) && ! $assistant;
		if ( $can_create ) {
			$allcaps[ self::CREATE_CAP ] = true;
		}
		return $allcaps;
	}

	/**
	 * A course's author owns its sections and items, whoever created them. Without this, a course
	 * imported or built by an administrator and then given to an instructor stays half editable:
	 * the builder saves (it checks the course) but the block editor and the lesson's protected
	 * files refuse (they check the item, still authored by the administrator). Hooked on
	 * map_meta_cap; only the "others'" capabilities are mapped, so publishing rules still apply.
	 *
	 * @param mixed  $caps    Required primitive capabilities.
	 * @param string $cap     Capability asked for.
	 * @param int    $user_id User.
	 * @param mixed  $args    The post id first.
	 * @return array<string>
	 */
	public static function course_owner_caps( $caps, $cap, $user_id, $args ): array {
		$caps = (array) $caps;
		if ( ! in_array( $cap, array( 'edit_post', 'read_post', 'delete_post' ), true ) || ! isset( $args[0] ) || (int) $user_id <= 0 ) {
			return $caps;
		}
		$post_id = (int) $args[0];
		$type    = get_post_type( $post_id );
		if ( ! in_array( $type, array_merge( self::items(), array( self::SECTION ) ), true ) ) {
			return $caps;
		}
		$course = (int) get_post_meta( $post_id, Meta::COURSE_ID, true );
		if ( $course <= 0 || self::COURSE !== get_post_type( $course ) || (int) get_post_field( 'post_author', $course ) !== (int) $user_id ) {
			return $caps;
		}
		$own = array(
			'edit_others_publms_courses'    => 'edit_publms_courses',
			'edit_private_publms_courses'   => 'edit_publms_courses',
			'read_private_publms_courses'   => 'read',
			'delete_others_publms_courses'  => 'delete_publms_courses',
			'delete_private_publms_courses' => 'delete_publms_courses',
		);
		return array_values( array_unique( array_map( static fn( string $required ): string => $own[ $required ] ?? $required, $caps ) ) );
	}
}
