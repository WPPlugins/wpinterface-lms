<?php
/**
 * Reviews and Q&A routes.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Learning\RestApi;

use PublicLMS\Learning\Community\QuestionService;
use PublicLMS\Learning\Community\ReviewService;
use PublicLMS\RestApi\RestController;

defined( 'ABSPATH' ) || exit;

/**
 * - GET /courses/{id}/reviews (public), POST (enrolled students).
 * - GET, POST /courses/{id}/questions (people who can learn the course).
 * - POST /questions/{id}/answers and /questions/{id}/resolve.
 */
final class CommunityController extends RestController {

	/**
	 * Constructor.
	 *
	 * @param ReviewService   $reviews   Reviews.
	 * @param QuestionService $questions Q&A.
	 */
	public function __construct(
		private readonly ReviewService $reviews,
		private readonly QuestionService $questions
	) {
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		register_rest_route(
			self::NAMESPACE,
			'/courses/(?P<id>\d+)/reviews',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'reviews' ),
					// Published reviews are public, as on the course page.
					'permission_callback' => '__return_true',
					'args'                => self::pagination_args(),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'review' ),
					'permission_callback' => fn( \WP_REST_Request $r ) => $this->reviews->may_review( get_current_user_id(), (int) $r['id'] ),
					'args'                => array(
						'rating' => array(
							'type'     => 'integer',
							'required' => true,
							'minimum'  => 1,
							'maximum'  => 5,
						),
						'text'   => array(
							'type'    => 'string',
							'default' => '',
						),
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/courses/(?P<id>\d+)/questions',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => fn( \WP_REST_Request $r ) => $this->respond( $this->questions->list( get_current_user_id(), (int) $r['id'], (int) $r['item'] ) ),
					'permission_callback' => fn( \WP_REST_Request $r ) => $this->questions->may_discuss( get_current_user_id(), (int) $r['id'] ),
					'args'                => array(
						'item' => array(
							'type'    => 'integer',
							'default' => 0,
						),
					),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => fn( \WP_REST_Request $r ) => $this->respond( $this->questions->ask( get_current_user_id(), (int) $r['id'], (string) $r['text'], (int) $r['item'] ), 201 ),
					'permission_callback' => fn( \WP_REST_Request $r ) => $this->questions->may_discuss( get_current_user_id(), (int) $r['id'] ),
					'args'                => array(
						'text' => array(
							'type'     => 'string',
							'required' => true,
						),
						'item' => array(
							'type'    => 'integer',
							'default' => 0,
						),
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/questions/(?P<id>\d+)/answers',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => fn( \WP_REST_Request $r ) => $this->respond( $this->questions->answer( get_current_user_id(), (int) $r['id'], (string) $r['text'] ), 201 ),
				'permission_callback' => fn( \WP_REST_Request $r ) => $this->questions->may_answer( get_current_user_id(), (int) $r['id'] ),
				'args'                => array(
					'text' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/questions/(?P<id>\d+)/resolve',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => fn( \WP_REST_Request $r ) => $this->respond( $this->questions->resolve( get_current_user_id(), (int) $r['id'], (bool) ( $r['resolved'] ?? true ) ) ),
				'permission_callback' => fn( \WP_REST_Request $r ) => $this->questions->may_resolve( get_current_user_id(), (int) $r['id'] ),
			)
		);
	}

	/**
	 * GET /courses/{id}/reviews.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function reviews( \WP_REST_Request $request ): \WP_REST_Response {
		$course   = (int) $request['id'];
		$per_page = (int) $request['per_page'];
		if ( 'publish' !== get_post_status( $course ) || post_password_required( $course ) ) {
			return self::collection( array(), 0, $per_page );
		}
		$list     = $this->reviews->list( $course, (int) $request['page'], $per_page );
		$response = self::collection( $list['items'], $list['total'], $per_page );
		$response->header( 'X-Publms-Rating', (string) wp_json_encode( $this->reviews->summary( $course ) ) );
		return $response;
	}

	/**
	 * POST /courses/{id}/reviews.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function review( \WP_REST_Request $request ) {
		return $this->respond( $this->reviews->submit( get_current_user_id(), (int) $request['id'], (int) $request['rating'], (string) $request['text'] ), 201 );
	}

	/**
	 * A result or its error as a response.
	 *
	 * @param mixed $result Result.
	 * @param int   $status Status for a success.
	 * @return \WP_REST_Response|\WP_Error
	 */
	private function respond( $result, int $status = 200 ) {
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$response = self::private_response( $result );
		$response->set_status( $status );
		return $response;
	}
}
