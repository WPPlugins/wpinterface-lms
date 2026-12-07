<?php
/**
 * /wp-json/wpinterface-lms/v1/courses/{id}/curriculum.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Content\RestApi;

use PublicLMS\Content\CourseRepository;
use PublicLMS\Content\Curriculum;
use PublicLMS\Content\Grading\GraderRegistry;
use PublicLMS\Content\ItemType;
use PublicLMS\Content\Meta;
use PublicLMS\Content\PostTypes;
use PublicLMS\Core\Features\Features;
use PublicLMS\RestApi\RestController;

defined( 'ABSPATH' ) || exit;

/**
 * The builder's routes (plan Section 5.4): the tree with everything the builder needs to
 * start, sections and items (create, update, remove), and the order. Every write takes the
 * curriculum version the client holds and answers 409 when the course changed meanwhile.
 */
final class CurriculumController extends RestController {

	/**
	 * Constructor.
	 *
	 * @param CourseRepository $courses    Courses.
	 * @param Curriculum       $curriculum Curriculum.
	 * @param GraderRegistry   $graders    Question types.
	 * @param Features         $features   Feature availability.
	 */
	public function __construct(
		private readonly CourseRepository $courses,
		private readonly Curriculum $curriculum,
		private readonly GraderRegistry $graders,
		private readonly Features $features
	) {
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		$base    = '/courses/(?P<id>\d+)/curriculum';
		$version = array(
			'version' => array(
				'type'    => 'integer',
				'default' => 0,
			),
		);
		register_rest_route(
			self::NAMESPACE,
			$base,
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'show' ),
					'permission_callback' => array( $this, 'can_edit' ),
					'args'                => array(
						'context' => array(
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_key',
							'default'           => 'view',
						),
					),
				),
				array(
					'methods'             => 'PUT',
					'callback'            => array( $this, 'reorder' ),
					'permission_callback' => array( $this, 'can_edit' ),
					'args'                => $version + array(
						'sections' => array(
							'type'     => 'array',
							'required' => true,
						),
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			$base . '/sections',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'create_section' ),
				'permission_callback' => array( $this, 'can_edit' ),
				'args'                => $version + array(
					'title'    => array(
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'default'           => '',
					),
					'position' => array( 'type' => 'integer' ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			$base . '/items',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'create_item' ),
				'permission_callback' => array( $this, 'can_edit' ),
				'args'                => $version + array(
					'section'  => array(
						'type'     => 'integer',
						'required' => true,
					),
					'type'     => array(
						'type'     => 'string',
						'required' => true,
						'enum'     => array_map( static fn( ItemType $t ): string => $t->value, ItemType::cases() ),
					),
					'title'    => array(
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'default'           => '',
					),
					'position' => array( 'type' => 'integer' ),
					'content'  => array( 'type' => 'string' ),
					'preview'  => array( 'type' => 'boolean' ),
					'settings' => array( 'type' => 'object' ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			$base . '/posts/(?P<post_id>\d+)',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'show_post' ),
					'permission_callback' => array( $this, 'can_edit' ),
				),
				array(
					'methods'             => \WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_post' ),
					'permission_callback' => array( $this, 'can_edit' ),
					'args'                => $version,
				),
				array(
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'remove_post' ),
					'permission_callback' => array( $this, 'can_edit' ),
					'args'                => $version + array(
						'with_items' => array(
							'type'    => 'boolean',
							'default' => false,
						),
					),
				),
			)
		);
	}

	/**
	 * Whether the user may edit the course in the request.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return bool|\WP_Error
	 */
	public function can_edit( \WP_REST_Request $request ) {
		$id = (int) $request['id'];
		if ( PostTypes::COURSE !== get_post_type( $id ) || 'trash' === get_post_status( $id ) ) {
			return self::not_found( __( 'Course not found.', 'wpinterface-lms' ) );
		}
		return current_user_can( 'edit_post', $id ) ? true : self::forbidden();
	}

	/**
	 * GET /courses/{id}/curriculum. With context=builder, everything the builder starts with.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function show( \WP_REST_Request $request ): \WP_REST_Response {
		$id   = (int) $request['id'];
		$tree = $this->curriculum->tree( $id );
		if ( 'builder' !== $request['context'] ) {
			return self::private_response( $tree );
		}
		$course = $this->courses->find( $id );
		$data   = array(
			'course'         => null === $course ? null : $course->to_array(),
			'curriculum'     => $tree,
			'question_types' => $this->graders->types(),
			'item_types'     => array_map(
				static fn( ItemType $t ): array => array(
					'value' => $t->value,
					'label' => $t->label(),
				),
				ItemType::cases()
			),
			'schema'         => Meta::schema(),
			'features'       => $this->features->report(),
			'can_publish'    => \PublicLMS\Content\PublishingPolicy::may_publish(),
			'edit_base'      => admin_url( 'post.php?action=edit&post=' ),
		);

		/**
		 * Filter what the builder starts with. Pro adds banks and import/export.
		 *
		 * @since 0.2.0
		 * @param array<string, mixed> $data      Boot data.
		 * @param int                  $course_id Course id.
		 */
		return self::private_response( (array) apply_filters( 'publms_builder_data', $data, $id ) );
	}

	/**
	 * PUT /courses/{id}/curriculum: the order.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function reorder( \WP_REST_Request $request ) {
		$id       = (int) $request['id'];
		$conflict = $this->conflict( $id, (int) $request['version'] );
		if ( null !== $conflict ) {
			return $conflict;
		}
		$order = array();
		foreach ( (array) $request['sections'] as $section ) {
			if ( ! is_array( $section ) ) {
				continue;
			}
			$order[] = array(
				'id'    => (int) ( $section['id'] ?? 0 ),
				'items' => array_map( 'intval', (array) ( $section['items'] ?? array() ) ),
			);
		}
		$result = Curriculum::quietly( fn() => $this->curriculum->reorder( $id, $order ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return self::private_response( $this->curriculum->tree( $id ) );
	}

	/**
	 * POST /courses/{id}/curriculum/sections.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function create_section( \WP_REST_Request $request ) {
		$id       = (int) $request['id'];
		$conflict = $this->conflict( $id, (int) $request['version'] );
		if ( null !== $conflict ) {
			return $conflict;
		}
		$section = $this->curriculum->create_section( $id, (string) $request['title'], $request->has_param( 'position' ) ? (int) $request['position'] : null );
		if ( is_wp_error( $section ) ) {
			return $section;
		}
		$response = self::private_response( array( 'id' => $section ) + $this->curriculum->tree( $id ) );
		$response->set_status( 201 );
		return $response;
	}

	/**
	 * POST /courses/{id}/curriculum/items.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function create_item( \WP_REST_Request $request ) {
		$id       = (int) $request['id'];
		$conflict = $this->conflict( $id, (int) $request['version'] );
		if ( null !== $conflict ) {
			return $conflict;
		}
		$type  = ItemType::from_value( $request['type'] );
		$extra = array();
		foreach ( array( 'content', 'preview', 'settings' ) as $key ) {
			if ( $request->has_param( $key ) ) {
				$extra[ $key ] = $request->get_param( $key );
			}
		}
		$item = $this->curriculum->create_item( $id, (int) $request['section'], $type ?? ItemType::Lesson, (string) $request['title'], $request->has_param( 'position' ) ? (int) $request['position'] : null, $extra );
		if ( is_wp_error( $item ) ) {
			return $item;
		}
		$response = self::private_response( array( 'id' => $item ) + $this->curriculum->tree( $id ) );
		$response->set_status( 201 );
		return $response;
	}

	/**
	 * GET /courses/{id}/curriculum/posts/{post_id}: a section's or item's details and settings.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function show_post( \WP_REST_Request $request ) {
		$id      = (int) $request['id'];
		$post_id = (int) $request['post_id'];
		if ( ! $this->curriculum->belongs( $id, $post_id ) ) {
			return self::not_found( __( 'Not part of this course.', 'wpinterface-lms' ) );
		}
		return self::private_response( $this->post_data( $post_id ) );
	}

	/**
	 * PUT/PATCH /courses/{id}/curriculum/posts/{post_id}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function update_post( \WP_REST_Request $request ) {
		$id       = (int) $request['id'];
		$conflict = $this->conflict( $id, (int) $request['version'] );
		if ( null !== $conflict ) {
			return $conflict;
		}
		$data = array();
		foreach ( array( 'title', 'status', 'preview', 'content', 'settings' ) as $key ) {
			if ( $request->has_param( $key ) ) {
				$data[ $key ] = $request->get_param( $key );
			}
		}
		$result = $this->curriculum->update_post( $id, (int) $request['post_id'], $data );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return self::private_response( $this->post_data( (int) $request['post_id'] ) + array( 'curriculum' => $this->curriculum->tree( $id ) ) );
	}

	/**
	 * DELETE /courses/{id}/curriculum/posts/{post_id}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function remove_post( \WP_REST_Request $request ) {
		// Assistants edit, never delete (adoption plan R10).
		if ( \PublicLMS\People\Assistants::only( get_current_user_id() ) ) {
			return self::forbidden();
		}
		$id       = (int) $request['id'];
		$conflict = $this->conflict( $id, (int) $request['version'] );
		if ( null !== $conflict ) {
			return $conflict;
		}
		$result = $this->curriculum->remove( $id, (int) $request['post_id'], (bool) $request['with_items'] );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return self::private_response( $this->curriculum->tree( $id ) );
	}

	/**
	 * A 409 when the client's version is stale, else null.
	 *
	 * @param int $course_id Course id.
	 * @param int $version   Client version.
	 */
	private function conflict( int $course_id, int $version ): ?\WP_Error {
		if ( $this->curriculum->is_current( $course_id, $version ) ) {
			return null;
		}
		return new \WP_Error(
			'publms_conflict',
			__( 'This course changed since you opened it. Reload to see the latest version.', 'wpinterface-lms' ),
			array(
				'status'  => 409,
				'version' => $this->curriculum->version( $course_id ),
			)
		);
	}

	/**
	 * A section's or item's details.
	 *
	 * @param int $post_id Post id.
	 * @return array<string, mixed>
	 */
	private function post_data( int $post_id ): array {
		$post = get_post( $post_id );
		if ( null === $post ) {
			return array();
		}
		$type = ItemType::from_post_type( (string) $post->post_type );
		return array(
			'id'        => (int) $post->ID,
			'type'      => null === $type ? 'section' : $type->value,
			'title'     => (string) $post->post_title,
			'status'    => (string) $post->post_status,
			'content'   => (string) $post->post_content,
			'preview'   => (bool) get_post_meta( $post->ID, Meta::PREVIEW, true ),
			'section'   => (int) get_post_meta( $post->ID, Meta::SECTION_ID, true ),
			'settings'  => Meta::settings( (int) $post->ID ),
			'edit_link' => (string) get_edit_post_link( (int) $post->ID, 'raw' ),
			'link'      => (string) get_permalink( (int) $post->ID ),
			'modified'  => (string) $post->post_modified_gmt,
		);
	}
}
