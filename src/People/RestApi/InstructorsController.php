<?php
/**
 * Instructor applications.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\People\RestApi;

use PublicLMS\Core\Capabilities;
use PublicLMS\People\InstructorService;
use PublicLMS\RestApi\RestController;

defined( 'ABSPATH' ) || exit;

/**
 * - GET /instructors: applicants and instructors (people who manage the LMS).
 * - POST /instructors/{id}/approve, /decline, /revoke.
 * - GET, POST /me/instructor-application: the current user's application.
 */
final class InstructorsController extends RestController {

	/**
	 * Constructor.
	 *
	 * @param InstructorService $service Instructors.
	 */
	public function __construct( private readonly InstructorService $service ) {
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		$manage = self::requires( Capabilities::MANAGE_LMS );
		register_rest_route(
			self::NAMESPACE,
			'/instructors',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'index' ),
				'permission_callback' => $manage,
				'args'                => self::pagination_args() + array(
					'status' => array(
						'type'    => 'string',
						'default' => '',
						'enum'    => array( '', InstructorService::PENDING, InstructorService::APPROVED, InstructorService::DECLINED ),
					),
					'search' => array(
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'default'           => '',
					),
				),
			)
		);
		foreach ( array( 'approve', 'decline', 'revoke' ) as $action ) {
			register_rest_route(
				self::NAMESPACE,
				'/instructors/(?P<id>\d+)/' . $action,
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => fn( \WP_REST_Request $r ) => $this->decide( $action, $r ),
					'permission_callback' => $manage,
					'args'                => array(
						'note' => array(
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_textarea_field',
							'default'           => '',
						),
					),
				)
			);
		}
		register_rest_route(
			self::NAMESPACE,
			'/me/instructor-application',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => fn() => self::private_response(
						array(
							'open'   => $this->service->open(),
							'status' => $this->service->status( get_current_user_id() ),
						)
					),
					'permission_callback' => static fn() => is_user_logged_in() ? true : self::forbidden(),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'apply' ),
					'permission_callback' => static fn() => is_user_logged_in() ? true : self::forbidden(),
					'args'                => array(
						'message' => array(
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_textarea_field',
							'required'          => true,
						),
					),
				),
			)
		);
	}

	/**
	 * GET /instructors.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function index( \WP_REST_Request $request ): \WP_REST_Response {
		$per_page = (int) $request['per_page'];
		$result   = $this->service->list( (string) $request['status'], sanitize_text_field( (string) $request['search'] ), (int) $request['page'], $per_page );
		$response = self::collection( $result['items'], $result['total'], $per_page );
		$response->header( 'Cache-Control', 'no-store, private' );
		return $response;
	}

	/**
	 * Approve, decline or revoke.
	 *
	 * @param string           $action  Action.
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	private function decide( string $action, \WP_REST_Request $request ) {
		$user_id = (int) $request['id'];
		$user    = get_userdata( $user_id );
		if ( false === $user ) {
			return self::not_found( __( 'That user does not exist.', 'wpinterface-lms' ) );
		}
		if ( 'revoke' === $action && user_can( $user_id, 'manage_options' ) ) {
			return self::bad_request( 'administrator', __( 'Administrators keep their powers; change their role in Users instead.', 'wpinterface-lms' ) );
		}
		$result = match ( $action ) {
			'approve' => $this->service->approve( $user_id, get_current_user_id() ),
			'decline' => $this->service->decline( $user_id, get_current_user_id(), (string) $request['note'] ),
			default => true,
		};
		if ( 'revoke' === $action ) {
			$this->service->revoke( $user_id );
		}
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		clean_user_cache( $user_id );
		$fresh = get_userdata( $user_id );
		return self::private_response( false === $fresh ? array() : $this->service->shape( $fresh ) );
	}

	/**
	 * POST /me/instructor-application.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function apply( \WP_REST_Request $request ) {
		$result = $this->service->apply( get_current_user_id(), (string) $request['message'] );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$response = self::private_response( array( 'status' => InstructorService::PENDING ) );
		$response->set_status( 201 );
		return $response;
	}
}
