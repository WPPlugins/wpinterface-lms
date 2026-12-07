<?php
/**
 * Orders for staff.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Commerce\RestApi;

use PublicLMS\Commerce\Gateways\Gateways;
use PublicLMS\Commerce\Money;
use PublicLMS\Commerce\Orders\Order;
use PublicLMS\Commerce\Orders\OrderService;
use PublicLMS\Commerce\Store;
use PublicLMS\Core\Capabilities;
use PublicLMS\RestApi\RestController;

defined( 'ABSPATH' ) || exit;

/**
 * For people who manage courses (managers and administrators):
 *
 * - GET /orders (status, search, page, per_page);
 * - GET /orders/{id}: lines, money movements and notes;
 * - POST /orders/{id}/complete: mark an offline or stuck order paid;
 * - POST /orders/{id}/cancel: cancel an unpaid order;
 * - POST /orders/{id}/refund (amount as a decimal, reason, gateway): refund through the payment
 *   service, or record a refund made by hand.
 */
final class OrdersController extends RestController {

	/**
	 * Constructor.
	 *
	 * @param OrderService $orders   Orders.
	 * @param Store        $store    Store.
	 * @param Gateways     $gateways Gateways.
	 */
	public function __construct(
		private readonly OrderService $orders,
		private readonly Store $store,
		private readonly Gateways $gateways
	) {
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		$manage = self::requires( Capabilities::MANAGE_COURSES );
		register_rest_route(
			self::NAMESPACE,
			'/orders',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'index' ),
				'permission_callback' => $manage,
				'args'                => self::pagination_args() + array(
					'status' => array(
						'type'    => 'string',
						'default' => '',
						'enum'    => array( '', Order::PENDING, Order::ON_HOLD, Order::COMPLETED, Order::FAILED, Order::CANCELLED, Order::REFUNDED, Order::PARTIAL ),
					),
					'search' => array(
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'default'           => '',
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/orders/(?P<id>\d+)',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'show' ),
				'permission_callback' => $manage,
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/orders/(?P<id>\d+)/complete',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'complete' ),
				'permission_callback' => $manage,
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/orders/(?P<id>\d+)/cancel',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'cancel' ),
				'permission_callback' => $manage,
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/orders/(?P<id>\d+)/refund',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'refund' ),
				'permission_callback' => $manage,
				'args'                => array(
					'amount'  => array(
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'required'          => true,
					),
					'reason'  => array(
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_textarea_field',
						'default'           => '',
					),
					'gateway' => array(
						'type'    => 'boolean',
						'default' => true,
					),
				),
			)
		);
	}

	/**
	 * GET /orders.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function index( \WP_REST_Request $request ): \WP_REST_Response {
		$per_page = (int) $request['per_page'];
		$result   = $this->orders->orders()->query( (string) $request['status'], sanitize_text_field( (string) $request['search'] ), (int) $request['page'], $per_page );
		$response = self::collection( array_map( array( $this, 'row' ), $result['items'] ), $result['total'], $per_page );
		$response->header( 'Cache-Control', 'no-store, private' );
		return $response;
	}

	/**
	 * GET /orders/{id}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function show( \WP_REST_Request $request ) {
		$order = $this->find( $request );
		return $order instanceof Order ? self::private_response( $this->detail( $order ) ) : $order;
	}

	/**
	 * POST /orders/{id}/complete.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function complete( \WP_REST_Request $request ) {
		$order = $this->find( $request );
		if ( ! $order instanceof Order ) {
			return $order;
		}
		$user = wp_get_current_user();
		/* translators: %s: staff member's name. */
		$note = sprintf( __( 'Marked paid by %s.', 'wpinterface-lms' ), $user->display_name );
		/**
		 * Filters the payment methods whose orders are paid outside the site, so marking them paid
		 * records a manual payment (Pro adds "Pay by invoice").
		 *
		 * @since 0.7.0
		 * @param list<string> $gateways Gateway ids.
		 */
		$manual = (array) apply_filters( 'publms_manual_gateways', array( 'offline' ) );
		$ref    = in_array( $order->gateway, $manual, true ) ? 'manual-' . $order->id : '';
		if ( ! $this->orders->complete( $order, $order->gateway, $ref, $order->total, $note ) ) {
			return self::bad_request( 'order_status', __( 'Only an unpaid order can be marked paid.', 'wpinterface-lms' ) );
		}
		return $this->show( $request );
	}

	/**
	 * POST /orders/{id}/cancel.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function cancel( \WP_REST_Request $request ) {
		$order = $this->find( $request );
		if ( ! $order instanceof Order ) {
			return $order;
		}
		/* translators: %s: staff member's name. */
		if ( ! $this->orders->cancel( $order, sprintf( __( 'Cancelled by %s.', 'wpinterface-lms' ), wp_get_current_user()->display_name ) ) ) {
			return self::bad_request( 'order_status', __( 'Only an unpaid order can be cancelled. Refund a paid one instead.', 'wpinterface-lms' ) );
		}
		return $this->show( $request );
	}

	/**
	 * POST /orders/{id}/refund.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function refund( \WP_REST_Request $request ) {
		$order = $this->find( $request );
		if ( ! $order instanceof Order ) {
			return $order;
		}
		$amount = Money::parse( (string) $request['amount'], $order->currency );
		$result = $this->orders->refund( $order, $amount, sanitize_text_field( (string) $request['reason'] ), (bool) $request['gateway'] );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return $this->show( $request );
	}

	/**
	 * The order of a request.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return Order|\WP_Error
	 */
	private function find( \WP_REST_Request $request ) {
		$order = $this->orders->orders()->get( (int) $request['id'] );
		return null === $order ? self::not_found( __( 'Order not found.', 'wpinterface-lms' ) ) : $order;
	}

	/**
	 * An order in a list.
	 *
	 * @param Order $order Order.
	 * @return array<string, mixed>
	 */
	public function row( Order $order ): array {
		$gateway = $this->gateways->get( $order->gateway );
		$items   = $this->orders->orders()->items( $order->id );
		return array(
			'id'         => $order->id,
			'number'     => $order->number(),
			'status'     => $order->status,
			'name'       => $order->billing_name,
			'email'      => $order->billing_email,
			'user_id'    => $order->user_id,
			'avatar'     => (string) get_avatar_url( $order->user_id, array( 'size' => 64 ) ),
			'courses'    => implode( ', ', array_map( static fn( array $i ): string => $i['name'], $items ) ),
			'total'      => $this->store->format( $order->total, $order->currency ),
			'gateway'    => null === $gateway ? $order->gateway : $gateway->title(),
			'test'       => 'test' === $order->mode && '' !== $order->gateway,
			'created_at' => mysql_to_rfc3339( $order->created_at ),
		);
	}

	/**
	 * An order in full.
	 *
	 * @param Order $order Order.
	 * @return array<string, mixed>
	 */
	private function detail( Order $order ): array {
		$fmt     = fn( int $minor ): string => $this->store->format( $minor, $order->currency );
		$gateway = $this->gateways->get( $order->gateway );
		$items   = array();
		foreach ( $this->orders->orders()->items( $order->id ) as $item ) {
			$items[] = array(
				'course_id' => $item['course_id'],
				'item_type' => $item['item_type'],
				'object_id' => $item['object_id'],
				'name'      => $item['name'],
				'price'     => $fmt( $item['price'] ),
				'discount'  => $item['discount'] > 0 ? $fmt( $item['discount'] ) : '',
				'tax'       => $item['tax'] > 0 ? $fmt( $item['tax'] ) : '',
				'total'     => $fmt( $item['total'] ),
			);
		}
		$moves = array();
		foreach ( $this->orders->orders()->transactions( $order->id ) as $row ) {
			$moves[] = array(
				'type'       => $row['type'],
				'gateway'    => $row['gateway'],
				'ref'        => $row['ref'],
				'amount'     => $fmt( $row['amount'] ),
				'created_at' => mysql_to_rfc3339( $row['created_at'] ),
			);
		}
		return $this->row( $order ) + array(
			'items'          => $items,
			'subtotal'       => $fmt( $order->subtotal ),
			'discount'       => $order->discount > 0 ? $fmt( $order->discount ) : '',
			'coupon'         => $order->coupon_code,
			'tax'            => $order->tax > 0 ? $fmt( $order->tax ) : '',
			'tax_included'   => $order->prices_include_tax,
			'refunded'       => $order->refunded > 0 ? $fmt( $order->refunded ) : '',
			'refundable'     => Money::decimal( $order->refundable(), $order->currency ),
			'can_refund'     => $order->refundable() > 0,
			'gateway_refund' => null !== $gateway && $gateway->supports_refunds() && '' !== $this->orders->orders()->charge_ref( $order->id ),
			'can_complete'   => in_array( $order->status, array( Order::PENDING, Order::ON_HOLD, Order::FAILED, Order::CANCELLED ), true ),
			'can_cancel'     => in_array( $order->status, array( Order::PENDING, Order::ON_HOLD, Order::FAILED ), true ),
			'country'        => $order->country,
			'paid_at'        => null === $order->paid_at ? '' : mysql_to_rfc3339( $order->paid_at ),
			'transactions'   => $moves,
			'notes'          => '' === $order->note ? array() : explode( "\n", $order->note ),
			'student_url'    => admin_url( 'admin.php?page=publms-enrollments&user=' . $order->user_id ),
			'links'          => \PublicLMS\Commerce\Checkout::links( $order ),
			'details'        => self::details( $order ),
		);
	}

	/**
	 * More about an order, in titled groups of rows (Pro: answers to checkout questions).
	 *
	 * @param Order $order Order.
	 * @return list<array{title: string, rows: list<array{label: string, value: string}>}>
	 */
	private static function details( Order $order ): array {
		/**
		 * Filters more details shown on an order in LMS → Orders, as titled groups of rows.
		 *
		 * @since 1.0.0
		 * @param list<array{title: string, rows: list<array{label: string, value: string}>}> $groups Groups so far.
		 * @param Order                                                                        $order  Order.
		 */
		$groups = apply_filters( 'publms_order_details', array(), $order );
		$clean  = array();
		foreach ( is_array( $groups ) ? $groups : array() as $group ) {
			$rows = array();
			foreach ( (array) ( $group['rows'] ?? array() ) as $row ) {
				if ( is_array( $row ) && is_scalar( $row['label'] ?? null ) && is_scalar( $row['value'] ?? null ) ) {
					$rows[] = array(
						'label' => (string) $row['label'],
						'value' => (string) $row['value'],
					);
				}
			}
			if ( is_array( $group ) && array() !== $rows ) {
				$clean[] = array(
					'title' => is_scalar( $group['title'] ?? null ) ? (string) $group['title'] : '',
					'rows'  => $rows,
				);
			}
		}
		return $clean;
	}
}
