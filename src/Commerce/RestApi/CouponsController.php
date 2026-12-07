<?php
/**
 * Coupons for staff.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Commerce\RestApi;

use PublicLMS\Commerce\Coupons\Coupon;
use PublicLMS\Commerce\Coupons\CouponRepository;
use PublicLMS\Commerce\Coupons\CouponService;
use PublicLMS\Core\Capabilities;
use PublicLMS\RestApi\RestController;

defined( 'ABSPATH' ) || exit;

/**
 * GET and POST /coupons; GET, PUT and DELETE /coupons/{id}. For people who manage courses.
 */
final class CouponsController extends RestController {

	/**
	 * Constructor.
	 *
	 * @param CouponRepository $coupons Coupons.
	 * @param CouponService    $service Rules.
	 */
	public function __construct(
		private readonly CouponRepository $coupons,
		private readonly CouponService $service
	) {
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		$manage = self::requires( Capabilities::MANAGE_COURSES );
		register_rest_route(
			self::NAMESPACE,
			'/coupons',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'index' ),
					'permission_callback' => $manage,
					'args'                => self::pagination_args() + array(
						'search' => array(
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_text_field',
							'default'           => '',
						),
					),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create' ),
					'permission_callback' => $manage,
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/coupons/(?P<id>\d+)',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'show' ),
					'permission_callback' => $manage,
				),
				array(
					'methods'             => \WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update' ),
					'permission_callback' => $manage,
				),
				array(
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete' ),
					'permission_callback' => $manage,
				),
			)
		);
	}

	/**
	 * GET /coupons.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function index( \WP_REST_Request $request ): \WP_REST_Response {
		$per_page = (int) $request['per_page'];
		$result   = $this->coupons->query( sanitize_text_field( (string) $request['search'] ), (int) $request['page'], $per_page );
		$response = self::collection( array_map( array( $this->service, 'to_array' ), $result['items'] ), $result['total'], $per_page );
		$response->header( 'Cache-Control', 'no-store, private' );
		return $response;
	}

	/**
	 * GET /coupons/{id}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function show( \WP_REST_Request $request ) {
		$coupon = $this->coupons->get( (int) $request['id'] );
		return null === $coupon ? self::not_found( __( 'Coupon not found.', 'wpinterface-lms' ) ) : self::private_response( $this->service->to_array( $coupon ) );
	}

	/**
	 * POST /coupons.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function create( \WP_REST_Request $request ) {
		$fields = $this->service->clean( (array) $request->get_json_params() + (array) $request->get_body_params() );
		if ( is_wp_error( $fields ) ) {
			return $fields;
		}
		$id = $this->coupons->insert( $fields );
		if ( $id <= 0 ) {
			return self::taken();
		}
		$coupon   = $this->coupons->get( $id );
		$response = self::private_response( null === $coupon ? array() : $this->service->to_array( $coupon ) );
		$response->set_status( 201 );
		return $response;
	}

	/**
	 * PUT /coupons/{id}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function update( \WP_REST_Request $request ) {
		$before = $this->coupons->get( (int) $request['id'] );
		if ( null === $before ) {
			return self::not_found( __( 'Coupon not found.', 'wpinterface-lms' ) );
		}
		$fields = $this->service->clean( (array) $request->get_json_params() + (array) $request->get_body_params(), $before );
		if ( is_wp_error( $fields ) ) {
			return $fields;
		}
		if ( ! $this->coupons->update( $before->id, $fields ) ) {
			return self::taken();
		}
		$coupon = $this->coupons->get( $before->id );
		return self::private_response( $coupon instanceof Coupon ? $this->service->to_array( $coupon ) : array() );
	}

	/**
	 * DELETE /coupons/{id}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function delete( \WP_REST_Request $request ) {
		$coupon = $this->coupons->get( (int) $request['id'] );
		if ( null === $coupon ) {
			return self::not_found( __( 'Coupon not found.', 'wpinterface-lms' ) );
		}
		$this->coupons->delete( $coupon->id );
		return self::private_response(
			array(
				'deleted' => true,
				'id'      => $coupon->id,
			)
		);
	}

	/**
	 * The error for a code already in use.
	 */
	private static function taken(): \WP_Error {
		return new \WP_Error( 'publms_coupon_taken', __( 'Another coupon already uses that code.', 'wpinterface-lms' ), array( 'status' => 409 ) );
	}
}
