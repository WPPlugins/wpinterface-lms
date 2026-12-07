<?php
/**
 * Announcements for staff.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Learning\RestApi;

use PublicLMS\Learning\Extras\Announcements;
use PublicLMS\Learning\StaffScope;
use PublicLMS\RestApi\RestController;

defined( 'ABSPATH' ) || exit;

/**
 * GET and POST /announcements, DELETE /announcements/{id}. Instructors see and post to their own
 * courses; managers to every course.
 */
final class AnnouncementsController extends RestController {

	/**
	 * Constructor.
	 *
	 * @param Announcements $announcements Announcements.
	 */
	public function __construct( private readonly Announcements $announcements ) {
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		$staff = static fn() => StaffScope::is_staff( get_current_user_id() ) ? true : self::forbidden();
		register_rest_route(
			self::NAMESPACE,
			'/announcements',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'index' ),
					'permission_callback' => $staff,
					'args'                => self::pagination_args() + array(
						'course' => array(
							'type'    => 'integer',
							'default' => 0,
						),
					),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create' ),
					'permission_callback' => $staff,
					'args'                => array(
						'course'  => array(
							'type'     => 'integer',
							'required' => true,
						),
						'title'   => array(
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_text_field',
							'required'          => true,
						),
						'content' => array(
							'type'    => 'string',
							'default' => '',
						),
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/announcements/(?P<id>\d+)',
			array(
				'methods'             => \WP_REST_Server::DELETABLE,
				'callback'            => array( $this, 'delete' ),
				'permission_callback' => $staff,
			)
		);
	}

	/**
	 * GET /announcements.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function index( \WP_REST_Request $request ): \WP_REST_Response {
		$scope  = StaffScope::courses( get_current_user_id() );
		$course = (int) $request['course'];
		if ( $course > 0 ) {
			$scope = null === $scope || in_array( $course, $scope, true ) ? array( $course ) : array();
		}
		$per_page = (int) $request['per_page'];
		$result   = $this->announcements->query( $scope, (int) $request['page'], $per_page );
		$response = self::collection( $result['items'], $result['total'], $per_page );
		$response->header( 'Cache-Control', 'no-store, private' );
		return $response;
	}

	/**
	 * POST /announcements.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function create( \WP_REST_Request $request ) {
		$result = $this->announcements->create( get_current_user_id(), (int) $request['course'], (string) $request['title'], (string) $request['content'] );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$response = self::private_response( $result );
		$response->set_status( 201 );
		return $response;
	}

	/**
	 * DELETE /announcements/{id}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function delete( \WP_REST_Request $request ) {
		$result = $this->announcements->delete( get_current_user_id(), (int) $request['id'] );
		return is_wp_error( $result ) ? $result : self::private_response( array( 'deleted' => true ) );
	}
}
