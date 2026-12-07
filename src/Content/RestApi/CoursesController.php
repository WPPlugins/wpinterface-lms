<?php
/**
 * /wp-json/wpinterface-lms/v1/courses.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Content\RestApi;

use PublicLMS\Content\CourseDuplicator;
use PublicLMS\Content\CourseRepository;
use PublicLMS\Content\Curriculum;
use PublicLMS\Content\Meta;
use PublicLMS\Content\PostTypes;
use PublicLMS\RestApi\RestController;

defined( 'ABSPATH' ) || exit;

/**
 * Courses for the list screen, the builder and agents: list, read, create, update, trash and
 * duplicate. Reading a course needs edit rights on it (the public course API is WordPress's
 * own /wp/v2/publms-courses).
 */
final class CoursesController extends RestController {

	/**
	 * Constructor.
	 *
	 * @param CourseRepository $courses    Courses.
	 * @param Curriculum       $curriculum Curriculum.
	 * @param CourseDuplicator $duplicator Duplication.
	 */
	public function __construct(
		private readonly CourseRepository $courses,
		private readonly Curriculum $curriculum,
		private readonly CourseDuplicator $duplicator
	) {
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		register_rest_route(
			self::NAMESPACE,
			'/courses',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'index' ),
					'permission_callback' => self::requires( 'edit_publms_courses' ),
					'args'                => self::pagination_args() + array(
						'search'   => array(
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_text_field',
						),
						'status'   => array(
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_key',
						),
						'author'   => array( 'type' => 'integer' ),
						'category' => array(
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_title',
						),
						'level'    => array(
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_title',
						),
						'orderby'  => array(
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_key',
						),
						'order'    => array(
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_key',
						),
					),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create' ),
					'permission_callback' => array( self::class, 'can_create' ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/courses/(?P<id>\d+)',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'show' ),
					'permission_callback' => array( $this, 'can_edit' ),
				),
				array(
					'methods'             => \WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update' ),
					'permission_callback' => array( $this, 'can_edit' ),
				),
				array(
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete' ),
					'permission_callback' => array( $this, 'can_delete' ),
					'args'                => array(
						'force' => array(
							'type'    => 'boolean',
							'default' => false,
						),
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/courses/(?P<id>\d+)/duplicate',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'duplicate' ),
				'permission_callback' => fn( \WP_REST_Request $request ) => true === self::can_create() ? $this->can_edit( $request ) : self::forbidden(),
				'args'                => array(
					'title' => array(
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'default'           => '',
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/courses/counts',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => fn(): \WP_REST_Response => self::private_response( $this->courses->counts() ),
				'permission_callback' => self::requires( 'edit_publms_courses' ),
			)
		);
	}

	/**
	 * Whether the user may start a course: teachers and managers; not assistants, who work in
	 * other people's courses (adoption plan R10).
	 *
	 * @return true|\WP_Error
	 */
	public static function can_create() {
		if ( ! current_user_can( \PublicLMS\Content\PostTypes::CREATE_CAP ) ) {
			return self::forbidden();
		}
		return true;
	}

	/**
	 * Whether the user may edit the course in the request.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return bool|\WP_Error
	 */
	public function can_edit( \WP_REST_Request $request ) {
		$id = (int) $request['id'];
		if ( PostTypes::COURSE !== get_post_type( $id ) ) {
			return self::not_found( __( 'Course not found.', 'wpinterface-lms' ) );
		}
		return current_user_can( 'edit_post', $id ) ? true : self::forbidden();
	}

	/**
	 * Whether the user may delete the course in the request.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return bool|\WP_Error
	 */
	public function can_delete( \WP_REST_Request $request ) {
		$id = (int) $request['id'];
		if ( PostTypes::COURSE !== get_post_type( $id ) ) {
			return self::not_found( __( 'Course not found.', 'wpinterface-lms' ) );
		}
		return current_user_can( 'delete_post', $id ) ? true : self::forbidden();
	}

	/**
	 * GET /courses.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function index( \WP_REST_Request $request ): \WP_REST_Response {
		$args = array();
		foreach ( array( 'search', 'status', 'author', 'category', 'level', 'orderby', 'order', 'page', 'per_page' ) as $key ) {
			if ( null !== $request->get_param( $key ) && '' !== $request->get_param( $key ) ) {
				$args[ $key ] = $request->get_param( $key );
			}
		}
		// Instructors without rights over others' courses see their own, assistants (and Pro's
		// co-instructors) the courses they work in.
		if ( ! current_user_can( 'edit_others_publms_courses' ) ) {
			$scope = \PublicLMS\Learning\StaffScope::courses( get_current_user_id() );
			if ( \PublicLMS\People\Assistants::only( get_current_user_id() ) ) {
				unset( $args['author'] );
				$args['ids'] = array() === (array) $scope ? array( 0 ) : (array) $scope;
			} else {
				$args['author'] = get_current_user_id();
			}
		}
		$result = $this->courses->query( $args );
		$items  = array();
		foreach ( $result['items'] as $course ) {
			$items[] = $course->to_array() + array( 'counts' => $this->curriculum->counts( $course->id ) );
		}
		return self::collection( $items, $result['total'], (int) ( $args['per_page'] ?? 20 ) );
	}

	/**
	 * GET /courses/{id}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function show( \WP_REST_Request $request ) {
		$course = $this->courses->find( (int) $request['id'] );
		if ( null === $course ) {
			return self::not_found( __( 'Course not found.', 'wpinterface-lms' ) );
		}
		return self::private_response( $course->to_array() + array( 'counts' => $this->curriculum->counts( $course->id ) ) );
	}

	/**
	 * POST /courses.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function create( \WP_REST_Request $request ) {
		$data = $this->data( $request );
		if ( isset( $data['author'] ) && get_current_user_id() !== (int) $data['author'] && ! current_user_can( 'edit_others_publms_courses' ) ) {
			unset( $data['author'] );
		}
		if ( isset( $data['status'] ) && in_array( $data['status'], array( 'publish', 'future' ), true ) && ! \PublicLMS\Content\PublishingPolicy::may_publish() ) {
			return self::forbidden();
		}
		$course = $this->courses->create( $data );
		if ( is_wp_error( $course ) ) {
			return $course;
		}
		$response = self::private_response( $course->to_array() + array( 'counts' => $this->curriculum->counts( $course->id ) ) );
		$response->set_status( 201 );
		return $response;
	}

	/**
	 * PUT/PATCH /courses/{id}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function update( \WP_REST_Request $request ) {
		$data = $this->data( $request );
		if ( isset( $data['author'] ) && ! current_user_can( 'edit_others_publms_courses' ) ) {
			unset( $data['author'] );
		}
		if ( isset( $data['status'] ) && in_array( $data['status'], array( 'publish', 'future' ), true ) && ! \PublicLMS\Content\PublishingPolicy::may_publish() ) {
			return self::forbidden();
		}
		$course = $this->courses->update( (int) $request['id'], $data );
		if ( is_wp_error( $course ) ) {
			return $course;
		}
		return self::private_response( $course->to_array() + array( 'counts' => $this->curriculum->counts( $course->id ) ) );
	}

	/**
	 * DELETE /courses/{id}.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function delete( \WP_REST_Request $request ): \WP_REST_Response {
		$deleted = $this->courses->delete( (int) $request['id'], (bool) $request['force'] );
		return self::private_response( array( 'deleted' => $deleted ) );
	}

	/**
	 * POST /courses/{id}/duplicate.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function duplicate( \WP_REST_Request $request ) {
		if ( ! current_user_can( 'edit_publms_courses' ) ) {
			return self::forbidden();
		}
		$copy = $this->duplicator->duplicate( (int) $request['id'], (string) $request['title'] );
		if ( is_wp_error( $copy ) ) {
			return $copy;
		}
		$course   = $this->courses->find( $copy );
		$response = self::private_response( null === $course ? array( 'id' => $copy ) : $course->to_array() + array( 'counts' => $this->curriculum->counts( $copy ) ) );
		$response->set_status( 201 );
		return $response;
	}

	/**
	 * The writable fields of a request.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array<string, mixed>
	 */
	private function data( \WP_REST_Request $request ): array {
		$data = array();
		foreach ( array( 'title', 'status', 'excerpt', 'content', 'author', 'settings', 'categories', 'level', 'tags' ) as $key ) {
			if ( $request->has_param( $key ) ) {
				$data[ $key ] = $request->get_param( $key );
			}
		}
		if ( isset( $data['settings'] ) && ! is_array( $data['settings'] ) ) {
			unset( $data['settings'] );
		}
		return $data;
	}

	/**
	 * The settings schema, for the builder's course settings panel.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function settings_schema(): array {
		return Meta::schema();
	}
}
