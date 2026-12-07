<?php
/**
 * Enrollment and progress routes.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Learning\RestApi;

use PublicLMS\Content\PostTypes;
use PublicLMS\Core\Capabilities;
use PublicLMS\Learning\Certificates\CertificateService;
use PublicLMS\Learning\Enrollment;
use PublicLMS\Learning\EnrollmentRepository;
use PublicLMS\Learning\EnrollmentService;
use PublicLMS\Learning\LessonService;
use PublicLMS\Learning\ProgressService;
use PublicLMS\RestApi\RestController;

defined( 'ABSPATH' ) || exit;

/**
 * - POST /courses/{id}/enroll and /courses/{id}/retake: the current user.
 * - GET /courses/{id}/progress: the current user's place in a course.
 * - POST /items/{id}/complete: mark a lesson complete.
 * - GET /me/courses: the current user's courses, for the dashboard.
 * - GET, POST /enrollments and DELETE /enrollments/{id}: staff enroll and remove students.
 * - GET /certificates/{code}: public verification.
 */
final class EnrollmentController extends RestController {

	/**
	 * Constructor.
	 *
	 * @param EnrollmentService    $service      Enrollment.
	 * @param EnrollmentRepository $enrollments  Enrollments.
	 * @param ProgressService      $progress     Progress.
	 * @param LessonService        $lessons      Lessons.
	 * @param CertificateService   $certificates Certificates.
	 */
	public function __construct(
		private readonly EnrollmentService $service,
		private readonly EnrollmentRepository $enrollments,
		private readonly ProgressService $progress,
		private readonly LessonService $lessons,
		private readonly CertificateService $certificates
	) {
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		// Routes about the current user's own enrollments and progress.
		$logged_in = static fn() => is_user_logged_in() ? true : self::forbidden();
		register_rest_route(
			self::NAMESPACE,
			'/courses/(?P<id>\d+)/enroll',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => fn( \WP_REST_Request $r ) => $this->respond( $this->service->self_enroll( get_current_user_id(), (int) $r['id'] ), 201 ),
				'permission_callback' => fn( \WP_REST_Request $r ) => $this->service->may_self_enroll( get_current_user_id(), (int) $r['id'] ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/courses/(?P<id>\d+)/retake',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => fn( \WP_REST_Request $r ) => $this->respond( $this->service->retake( get_current_user_id(), (int) $r['id'] ) ),
				'permission_callback' => fn( \WP_REST_Request $r ) => $this->service->may_retake( get_current_user_id(), (int) $r['id'] ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/courses/(?P<id>\d+)/progress',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'progress' ),
				'permission_callback' => array( $this, 'can_read_progress' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/items/(?P<id>\d+)/complete',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'complete' ),
				'permission_callback' => fn( \WP_REST_Request $r ) => $this->lessons->may_complete( get_current_user_id(), (int) $r['id'] ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/me/courses',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'my_courses' ),
				'permission_callback' => $logged_in,
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/enrollments',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'index' ),
					'permission_callback' => array( $this, 'can_manage_course' ),
					'args'                => self::pagination_args() + array(
						'course' => array(
							'type'     => 'integer',
							'required' => true,
						),
						'status' => array(
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_key',
							'default'           => '',
						),
					),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create' ),
					'permission_callback' => array( $this, 'can_manage_course' ),
					'args'                => array(
						'course' => array(
							'type'     => 'integer',
							'required' => true,
						),
						'user'   => array( 'type' => 'integer' ),
						'email'  => array(
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_email',
						),
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/enrollments/(?P<id>\d+)',
			array(
				'methods'             => \WP_REST_Server::DELETABLE,
				'callback'            => array( $this, 'cancel' ),
				'permission_callback' => array( $this, 'can_manage_enrollment' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/certificates/(?P<code>[A-Za-z0-9-]{4,40})',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'certificate' ),
				// Certificate verification is public: anyone holding a code may check it.
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Staff of the course in the request may list and enroll its students.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return bool|\WP_Error
	 */
	public function can_manage_course( \WP_REST_Request $request ) {
		$course = (int) $request['course'];
		if ( PostTypes::COURSE !== get_post_type( $course ) ) {
			return self::not_found( __( 'Course not found.', 'wpinterface-lms' ) );
		}
		return current_user_can( Capabilities::ENROLL_OTHERS ) || current_user_can( 'edit_post', $course ) ? true : self::forbidden();
	}

	/**
	 * Staff of the enrollment's course may remove it.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return bool|\WP_Error
	 */
	public function can_manage_enrollment( \WP_REST_Request $request ) {
		$enrollment = $this->enrollments->get( (int) $request['id'] );
		if ( null === $enrollment ) {
			return self::not_found( __( 'Enrollment not found.', 'wpinterface-lms' ) );
		}
		return current_user_can( Capabilities::ENROLL_OTHERS ) || current_user_can( 'edit_post', $enrollment->course_id ) ? true : self::forbidden();
	}

	/**
	 * Whether the current user may read their progress in a course: one that is published, one
	 * they are enrolled in, or one they may edit. An unpublished course's outline stays hidden.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return true|\WP_Error
	 */
	public function can_read_progress( \WP_REST_Request $request ) {
		$course = (int) $request['id'];
		$user   = get_current_user_id();
		if ( $user <= 0 ) {
			return self::forbidden();
		}
		if ( PostTypes::COURSE !== get_post_type( $course ) ) {
			return self::not_found( __( 'Course not found.', 'wpinterface-lms' ) );
		}
		$readable = 'publish' === get_post_status( $course ) || null !== $this->enrollments->find( $user, $course ) || current_user_can( 'edit_post', $course );
		return $readable ? true : self::forbidden();
	}

	/**
	 * GET /courses/{id}/progress.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function progress( \WP_REST_Request $request ): \WP_REST_Response {
		$course     = (int) $request['id'];
		$enrollment = $this->enrollments->find( get_current_user_id(), $course );
		return self::private_response(
			array(
				'enrollment' => null === $enrollment ? null : $enrollment->to_array(),
			) + $this->progress->summary( $enrollment, $course )
		);
	}

	/**
	 * POST /items/{id}/complete.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function complete( \WP_REST_Request $request ) {
		$result = $this->lessons->complete( get_current_user_id(), (int) $request['id'] );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return self::private_response(
			array(
				'enrollment' => $result->to_array(),
			) + $this->progress->summary( $result, $result->course_id )
		);
	}

	/**
	 * GET /me/courses.
	 */
	public function my_courses(): \WP_REST_Response {
		$items = array();
		foreach ( $this->enrollments->for_user( get_current_user_id(), array( Enrollment::ACTIVE, Enrollment::COMPLETED ) ) as $enrollment ) {
			if ( 'publish' !== get_post_status( $enrollment->course_id ) ) {
				continue;
			}
			$certificate = $this->certificates->for_enrollment( $enrollment->user_id, $enrollment->course_id );
			$items[]     = $enrollment->to_array() + array(
				'title'       => get_the_title( $enrollment->course_id ),
				'link'        => (string) get_permalink( $enrollment->course_id ),
				'image'       => (string) get_the_post_thumbnail_url( $enrollment->course_id, 'medium' ),
				'certificate' => null === $certificate ? null : $certificate['url'],
			);
		}
		return self::private_response( $items );
	}

	/**
	 * GET /enrollments.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function index( \WP_REST_Request $request ): \WP_REST_Response {
		$per_page = (int) $request['per_page'];
		$result   = $this->enrollments->query( (int) $request['course'], sanitize_key( (string) $request['status'] ), (int) $request['page'], $per_page );
		$items    = array();
		cache_users( array_map( static fn( $enrollment ): int => (int) $enrollment->user_id, $result['items'] ) );
		foreach ( $result['items'] as $enrollment ) {
			$user    = get_userdata( $enrollment->user_id );
			$items[] = $enrollment->to_array() + array(
				'name'  => false === $user ? '' : $user->display_name,
				'email' => false === $user ? '' : $user->user_email,
			);
		}
		return self::collection( $items, $result['total'], $per_page );
	}

	/**
	 * POST /enrollments: enroll a user by id or email.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function create( \WP_REST_Request $request ) {
		$user_id = (int) $request['user'];
		if ( $user_id <= 0 && '' !== (string) $request['email'] ) {
			$user    = get_user_by( 'email', sanitize_email( (string) $request['email'] ) );
			$user_id = false === $user ? 0 : (int) $user->ID;
		}
		return $this->respond( $this->service->enroll( $user_id, (int) $request['course'], EnrollmentService::SOURCE_MANUAL ), 201 );
	}

	/**
	 * DELETE /enrollments/{id}.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function cancel( \WP_REST_Request $request ): \WP_REST_Response {
		$enrollment = $this->enrollments->get( (int) $request['id'] );
		return self::private_response( null === $enrollment ? array() : $this->service->cancel( $enrollment )->to_array() );
	}

	/**
	 * GET /certificates/{code}: whether a code is real, with what it certifies.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function certificate( \WP_REST_Request $request ) {
		$certificate = $this->certificates->find( (string) $request['code'] );
		if ( null === $certificate ) {
			return self::not_found( __( 'No certificate has this code.', 'wpinterface-lms' ) );
		}
		unset( $certificate['user_id'], $certificate['id'] );
		return rest_ensure_response( $certificate );
	}

	/**
	 * An enrollment or its error as a response.
	 *
	 * @param Enrollment|\WP_Error $result Result.
	 * @param int                  $status Status for a success.
	 * @return \WP_REST_Response|\WP_Error
	 */
	private function respond( $result, int $status = 200 ) {
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$response = self::private_response( $result->to_array() + $this->progress->summary( $result, $result->course_id ) );
		$response->set_status( $status );
		return $response;
	}
}
