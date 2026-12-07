<?php
/**
 * Content abilities.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Content;

defined( 'ABSPATH' ) || exit;

/**
 * Abilities API registrations for courses (plan D4): list, create, read a curriculum and add
 * to it, so agents and WP-CLI can build courses.
 */
final class ContentAbilities {

	/**
	 * Constructor.
	 *
	 * @param CourseRepository $courses    Courses.
	 * @param Curriculum       $curriculum Curriculum.
	 */
	public function __construct(
		private readonly CourseRepository $courses,
		private readonly Curriculum $curriculum
	) {
	}

	/**
	 * Attach hooks.
	 */
	public function hooks(): void {
		add_action( 'publms_register_abilities', array( $this, 'register' ) );
	}

	/**
	 * Register the abilities.
	 *
	 * @param string $category The plugin's ability category.
	 */
	public function register( string $category ): void {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}
		$course_schema = array(
			'type'       => 'object',
			'properties' => array(
				'id'     => array( 'type' => 'integer' ),
				'title'  => array( 'type' => 'string' ),
				'status' => array( 'type' => 'string' ),
				'link'   => array( 'type' => 'string' ),
			),
		);
		wp_register_ability(
			$category . '/list-courses',
			array(
				'label'               => __( 'List courses', 'wpinterface-lms' ),
				'description'         => __( 'List courses the current user may edit, with an optional search.', 'wpinterface-lms' ),
				'category'            => $category,
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'search'   => array( 'type' => 'string' ),
						'status'   => array( 'type' => 'string' ),
						'per_page' => array( 'type' => 'integer' ),
					),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'total' => array( 'type' => 'integer' ),
						'items' => array(
							'type'  => 'array',
							'items' => $course_schema,
						),
					),
				),
				'execute_callback'    => function ( $input ): array {
					$input = is_array( $input ) ? $input : array();
					$args  = array(
						'search'   => sanitize_text_field( (string) ( $input['search'] ?? '' ) ),
						'per_page' => absint( $input['per_page'] ?? 20 ),
					);
					if ( isset( $input['status'] ) && '' !== $input['status'] ) {
						$args['status'] = sanitize_key( (string) $input['status'] );
					}
					if ( ! current_user_can( 'edit_others_publms_courses' ) ) {
						$args['author'] = get_current_user_id();
					}
					$result = $this->courses->query( $args );
					return array(
						'total' => $result['total'],
						'items' => array_map( static fn( Course $c ): array => $c->to_array(), $result['items'] ),
					);
				},
				'permission_callback' => static fn(): bool => current_user_can( 'edit_publms_courses' ),
				'meta'                => array(
					'annotations'  => array(
						'readonly'    => true,
						'idempotent'  => true,
						'destructive' => false,
					),
					'show_in_rest' => true,
				),
			)
		);
		wp_register_ability(
			$category . '/create-course',
			array(
				'label'               => __( 'Create a course', 'wpinterface-lms' ),
				'description'         => __( 'Create a draft course with a title, an optional description and optional sections with lessons.', 'wpinterface-lms' ),
				'category'            => $category,
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'title' ),
					'properties' => array(
						'title'    => array( 'type' => 'string' ),
						'excerpt'  => array( 'type' => 'string' ),
						'content'  => array( 'type' => 'string' ),
						'sections' => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'properties' => array(
									'title' => array( 'type' => 'string' ),
									'items' => array(
										'type'  => 'array',
										'items' => array(
											'type'       => 'object',
											'properties' => array(
												'type'  => array(
													'type' => 'string',
													'enum' => array( 'lesson', 'quiz', 'assignment' ),
												),
												'title' => array( 'type' => 'string' ),
											),
										),
									),
								),
							),
						),
					),
				),
				'output_schema'       => $course_schema,
				'execute_callback'    => function ( $input ) {
					$input = is_array( $input ) ? $input : array();
					// Always a draft of the current user's, as from the course list.
					$course = $this->courses->create(
						array(
							'title'   => sanitize_text_field( (string) ( $input['title'] ?? '' ) ),
							'excerpt' => sanitize_textarea_field( (string) ( $input['excerpt'] ?? '' ) ),
							'content' => wp_kses_post( (string) ( $input['content'] ?? '' ) ),
							'status'  => 'draft',
							'author'  => get_current_user_id(),
						)
					);
					if ( is_wp_error( $course ) ) {
						return $course;
					}
					foreach ( (array) ( $input['sections'] ?? array() ) as $section ) {
						if ( ! is_array( $section ) ) {
							continue;
						}
						$section_id = $this->curriculum->create_section( $course->id, (string) ( $section['title'] ?? '' ) );
						if ( is_wp_error( $section_id ) ) {
							continue;
						}
						foreach ( (array) ( $section['items'] ?? array() ) as $item ) {
							if ( is_array( $item ) ) {
								$this->curriculum->create_item( $course->id, $section_id, ItemType::from_value( $item['type'] ?? '' ) ?? ItemType::Lesson, (string) ( $item['title'] ?? '' ) );
							}
						}
					}
					$course = $this->courses->find( $course->id );
					return null === $course ? array() : $course->to_array();
				},
				'permission_callback' => static fn(): bool => current_user_can( PostTypes::CREATE_CAP ),
				'meta'                => array(
					'annotations'  => array(
						'readonly'    => false,
						'idempotent'  => false,
						'destructive' => false,
					),
					'show_in_rest' => true,
				),
			)
		);
		wp_register_ability(
			$category . '/get-curriculum',
			array(
				'label'               => __( 'Get a curriculum', 'wpinterface-lms' ),
				'description'         => __( 'The sections and items of a course, in order.', 'wpinterface-lms' ),
				'category'            => $category,
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'course_id' ),
					'properties' => array( 'course_id' => array( 'type' => 'integer' ) ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'version'  => array( 'type' => 'integer' ),
						'sections' => array( 'type' => 'array' ),
					),
				),
				'execute_callback'    => function ( $input ) {
					$id = (int) ( is_array( $input ) ? ( $input['course_id'] ?? 0 ) : 0 );
					if ( null === $this->courses->find( $id ) ) {
						return new \WP_Error( 'publms_not_found', __( 'Course not found.', 'wpinterface-lms' ) );
					}
					$editor = current_user_can( 'edit_post', $id );
					if ( ! $editor && 'publish' !== get_post_status( $id ) ) {
						return new \WP_Error( 'publms_forbidden', __( 'Sorry, you are not allowed to do that.', 'wpinterface-lms' ) );
					}
					$tree = $this->curriculum->cached( $id );
					if ( ! $editor ) {
						// Readers see what the course page shows: published items only.
						foreach ( $tree['sections'] as $i => $section ) {
							$tree['sections'][ $i ]['items'] = array_values( array_filter( (array) ( $section['items'] ?? array() ), static fn( $item ): bool => is_array( $item ) && 'publish' === ( $item['status'] ?? '' ) ) );
						}
					}
					return $tree;
				},
				// A published course, or one the user may edit.
				'permission_callback' => static function ( $input ): bool {
					$id = (int) ( is_array( $input ) ? ( $input['course_id'] ?? 0 ) : 0 );
					return is_user_logged_in() && PostTypes::COURSE === get_post_type( $id ) && ( 'publish' === get_post_status( $id ) || current_user_can( 'edit_post', $id ) );
				},
				'meta'                => array(
					'annotations'  => array(
						'readonly'    => true,
						'idempotent'  => true,
						'destructive' => false,
					),
					'show_in_rest' => true,
				),
			)
		);
	}
}
