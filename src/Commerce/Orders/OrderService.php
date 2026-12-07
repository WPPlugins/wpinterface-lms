<?php
/**
 * What happens to orders.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Commerce\Orders;

use PublicLMS\Commerce\Calculator;
use PublicLMS\Commerce\Coupons\Coupon;
use PublicLMS\Commerce\Coupons\CouponRepository;
use PublicLMS\Commerce\Coupons\CouponService;
use PublicLMS\Commerce\Gateways\Gateways;
use PublicLMS\Commerce\Gateways\PaymentGateway;
use PublicLMS\Commerce\Products;
use PublicLMS\Commerce\Store;
use PublicLMS\Content\PostTypes;
use PublicLMS\Core\Logger;
use PublicLMS\Learning\EnrollmentService;
use PublicLMS\Learning\Rules\CourseRules;

defined( 'ABSPATH' ) || exit;

/**
 * Plan M3: pricing a cart, creating orders, and moving them through their statuses (ADR 0001,
 * decision 6). Completing an order enrolls the buyer in each course; a full refund cancels those
 * enrollments; a partial refund keeps them. Every payment event goes through apply(), which is
 * safe to call twice with the same event.
 */
final class OrderService {

	/**
	 * Products.
	 *
	 * @var Products
	 */
	private Products $products;

	/**
	 * Constructor.
	 *
	 * @param OrderRepository   $orders      Orders.
	 * @param Store             $store       Store settings.
	 * @param CouponService     $coupons     Coupon rules.
	 * @param CouponRepository  $coupon_repo Coupons.
	 * @param Gateways          $gateways    Gateways.
	 * @param EnrollmentService $enrollment  Enrollment.
	 * @param Logger            $logger      Log.
	 * @param CourseRules|null  $rules       Course rules (prerequisites, enrollment window).
	 * @param Products|null     $products    Products (made from the store when not given).
	 */
	public function __construct(
		private readonly OrderRepository $orders,
		private readonly Store $store,
		private readonly CouponService $coupons,
		private readonly CouponRepository $coupon_repo,
		private readonly Gateways $gateways,
		private readonly EnrollmentService $enrollment,
		private readonly Logger $logger,
		private readonly ?CourseRules $rules = null,
		?Products $products = null
	) {
		$this->products = $products ?? new Products( $store );
	}

	/**
	 * Products that can be bought, with their prices, and why others were dropped. References
	 * are "type:id" strings, or bare course ids (ADR 0004, decision 1).
	 *
	 * @param list<int|string> $refs     Products.
	 * @param int              $user_id  Buyer (0 for a visitor).
	 * @param string           $currency Currency to price in ('' for the store's).
	 * @return array{lines: list<array{ref: string, type: string, object_id: int, course_id: int, name: string, price: int, regular: int, base_price: int, courses: list<int>, quantity: int}>, dropped: array<string, string>}
	 */
	public function lines( array $refs, int $user_id, string $currency = '' ): array {
		$currency = '' === $currency ? $this->store->currency() : $currency;
		$lines    = array();
		$dropped  = array();
		$seen     = array();
		foreach ( $refs as $ref ) {
			$parsed = Products::parse( $ref );
			if ( null === $parsed ) {
				continue;
			}
			$key = Products::ref( $parsed['type'], $parsed['id'], $parsed['qty'] );
			if ( isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;
			$product      = $this->products->get( $key );
			if ( null === $product ) {
				$dropped[ $key ] = __( 'is no longer for sale', 'wpinterface-lms' );
				continue;
			}
			$reason = $this->unavailable( $product, $user_id );
			if ( '' !== $reason ) {
				$dropped[ $key ] = $reason;
				continue;
			}
			$context = array(
				'type' => $product['type'],
				'id'   => $product['id'],
				'qty'  => (int) $product['qty'],
			);
			$lines[] = array(
				'ref'        => $key,
				'type'       => $product['type'],
				'object_id'  => $product['id'],
				'course_id'  => Products::COURSE === $product['type'] ? $product['id'] : 0,
				'name'       => $product['name'],
				'price'      => $this->store->convert( (int) $product['price'], $currency, $context ),
				'regular'    => $this->store->convert( (int) $product['regular'], $currency, $context ),
				'base_price' => (int) $product['price'],
				'courses'    => $product['courses'],
				'quantity'   => (int) $product['qty'],
			);
		}//end foreach
		return array(
			'lines'   => $lines,
			'dropped' => $dropped,
		);
	}

	/**
	 * Why a buyer cannot buy a product now, or ''.
	 *
	 * @param array<string, mixed> $product Product.
	 * @param int                  $user_id Buyer.
	 */
	private function unavailable( array $product, int $user_id ): string {
		$courses = (array) $product['courses'];
		if ( Products::COURSE === $product['type'] ) {
			$course   = (int) $product['id'];
			$existing = $user_id > 0 ? $this->enrollment->find( $user_id, $course ) : null;
			if ( null !== $existing && $existing->grants_access() ) {
				return __( 'is already yours', 'wpinterface-lms' );
			}
			$joinable = null === $this->rules ? true : $this->rules->can_join( $user_id, $course );
			if ( is_wp_error( $joinable ) ) {
				$reasons = array(
					'publms_prerequisites' => __( 'needs other courses completed first', 'wpinterface-lms' ),
					'publms_coming_soon'   => __( 'is not open yet', 'wpinterface-lms' ),
				);
				return $reasons[ $joinable->get_error_code() ] ?? __( 'is no longer open for enrollment', 'wpinterface-lms' );
			}
		} elseif ( $user_id > 0 && array() !== $courses ) {
			$owned = 0;
			foreach ( $courses as $course ) {
				$existing = $this->enrollment->find( $user_id, (int) $course );
				$owned   += null !== $existing && $existing->grants_access() ? 1 : 0;
			}
			if ( count( $courses ) === $owned ) {
				return __( 'is already yours', 'wpinterface-lms' );
			}
		}//end if

		/**
		 * Filters why a buyer cannot buy a product ('' when they can).
		 *
		 * @since 0.7.0
		 * @param string               $reason  Reason, or ''.
		 * @param array<string, mixed> $product Product.
		 * @param int                  $user_id Buyer.
		 */
		return (string) apply_filters( 'publms_product_unavailable', '', $product, $user_id );
	}

	/**
	 * Totals for a cart.
	 *
	 * @param list<int|string> $refs        Products (course ids or "type:id").
	 * @param string           $coupon_code Coupon code, or ''.
	 * @param string           $country     Buyer's country, or ''.
	 * @param int              $user_id     Buyer.
	 * @return array{totals: array<string, mixed>, lines: list<array<string, mixed>>, dropped: array<string, string>, coupon: Coupon|null, coupon_error: \WP_Error|null, currency: string}
	 */
	public function quote( array $refs, string $coupon_code, string $country, int $user_id ): array {
		$currency = $this->store->sale_currency( $refs );
		$found    = $this->lines( $refs, $user_id, $currency );
		$coupon   = null;
		$error    = null;
		if ( '' !== $coupon_code && array() !== $found['lines'] ) {
			// Coupons are set in the store currency: check them against the store-currency subtotal.
			$result = $this->coupons->validate(
				$coupon_code,
				array_map( static fn( array $l ): int => $l['course_id'], $found['lines'] ),
				(int) array_sum( array_map( static fn( array $l ): int => $l['base_price'], $found['lines'] ) ),
				$user_id
			);
			if ( is_wp_error( $result ) ) {
				$error = $result;
			} else {
				$coupon = $result;
				if ( Coupon::FIXED === $coupon->type && $currency !== $this->store->currency() ) {
					$coupon = new Coupon( $coupon->id, $coupon->code, $coupon->type, $this->store->convert( $coupon->amount, $currency, array( 'type' => 'coupon' ) ), $coupon->course_ids, $this->store->convert( $coupon->min_subtotal, $currency, array( 'type' => 'coupon' ) ), $coupon->usage_limit, $coupon->per_user_limit, $coupon->used, $coupon->starts_at, $coupon->expires_at, $coupon->status );
				}
			}
		}
		$totals = Calculator::totals(
			array_map(
				static fn( array $l ): array => array(
					'course_id' => $l['course_id'],
					'name'      => $l['name'],
					'price'     => $l['price'],
				),
				$found['lines']
			),
			$coupon,
			$this->store->tax_rate( $country ),
			$this->store->prices_include_tax()
		);
		return array(
			'totals'       => $totals,
			'lines'        => $found['lines'],
			'dropped'      => $found['dropped'],
			'coupon'       => $coupon,
			'coupon_error' => $error,
			'currency'     => $currency,
		);
	}

	/**
	 * Create a pending order from a cart.
	 *
	 * @param int                  $user_id     Buyer.
	 * @param list<int|string>     $refs        Products (course ids or "type:id").
	 * @param string               $coupon_code Coupon code.
	 * @param string               $country     Country.
	 * @param string               $gateway     Gateway id ('' when nothing is due).
	 * @param array<string, mixed> $extra       More order columns (Pro: subscription_id, data).
	 * @return Order|\WP_Error
	 */
	public function create( int $user_id, array $refs, string $coupon_code, string $country, string $gateway, array $extra = array() ) {
		$user = get_userdata( $user_id );
		if ( false === $user ) {
			return new \WP_Error( 'publms_no_user', __( 'Log in to buy courses.', 'wpinterface-lms' ), array( 'status' => 401 ) );
		}
		$quote = $this->quote( $refs, $coupon_code, $country, $user_id );
		if ( array() === $quote['lines'] ) {
			return new \WP_Error( 'publms_cart_empty', __( 'Your cart has no courses to buy.', 'wpinterface-lms' ), array( 'status' => 400 ) );
		}
		if ( null !== $quote['coupon_error'] ) {
			return $quote['coupon_error'];
		}
		$totals   = $quote['totals'];
		$currency = $quote['currency'];
		$method   = null;
		if ( $totals['total'] > 0 ) {
			$method = $this->gateways->available( $currency )[ $gateway ] ?? null;
			if ( null === $method ) {
				return new \WP_Error( 'publms_gateway', __( 'Choose how to pay.', 'wpinterface-lms' ), array( 'status' => 400 ) );
			}
		}
		$items = array();
		foreach ( $totals['lines'] as $i => $line ) {
			$items[] = array(
				'course_id' => $line['course_id'],
				'item_type' => (string) $quote['lines'][ $i ]['type'],
				'object_id' => (int) $quote['lines'][ $i ]['object_id'],
				'quantity'  => (int) $quote['lines'][ $i ]['quantity'],
				'name'      => mb_substr( wp_strip_all_tags( $line['name'] ), 0, 255 ),
				'price'     => $line['price'],
				'discount'  => $line['discount'],
				'tax'       => $line['tax'],
				'total'     => $line['total'],
			);
		}
		$order = $this->orders->insert(
			array(
				'user_id'            => $user_id,
				'status'             => Order::PENDING,
				'currency'           => $currency,
				'subtotal'           => $totals['subtotal'],
				'discount'           => $totals['discount'],
				'tax'                => $totals['tax'],
				'total'              => $totals['total'],
				'prices_include_tax' => $totals['include'] ? 1 : 0,
				'tax_rate'           => $totals['rate'],
				'country'            => strtoupper( substr( $country, 0, 2 ) ),
				'coupon_code'        => null === $quote['coupon'] ? '' : $quote['coupon']->code,
				'gateway'            => null === $method ? '' : $method->id(),
				'mode'               => null === $method ? 'live' : $method->mode(),
				'billing_name'       => mb_substr( (string) $user->display_name, 0, 200 ),
				'billing_email'      => (string) $user->user_email,
			) + array_intersect_key( $extra, array_flip( array( 'subscription_id', 'data' ) ) ),
			$items
		);
		if ( null === $order ) {
			return new \WP_Error( 'publms_db', __( 'The order could not be saved. Try again.', 'wpinterface-lms' ), array( 'status' => 500 ) );
		}

		/**
		 * Fires when an order is created, before payment.
		 *
		 * @since 0.5.0
		 * @param Order $order Order.
		 */
		do_action( 'publms_order_created', $order );
		return $order;
	}

	/**
	 * Start paying: free orders complete now, offline orders go on hold, the rest return a URL.
	 *
	 * @param Order                                 $order Order.
	 * @param array{return: string, cancel: string} $urls  Return URLs.
	 * @return string|\WP_Error Where to send the buyer ('' for the receipt).
	 */
	public function pay( Order $order, array $urls ) {
		if ( $order->total <= 0 ) {
			$this->complete( $order, '', '', 0 );
			return '';
		}
		$gateway = $this->gateways->get( $order->gateway );
		if ( null === $gateway ) {
			return new \WP_Error( 'publms_gateway', __( 'Choose how to pay.', 'wpinterface-lms' ), array( 'status' => 400 ) );
		}
		$items  = array_map(
			static fn( array $i ): array => array(
				'course_id' => $i['course_id'],
				'name'      => $i['name'],
				'total'     => $i['total'],
			),
			$this->orders->items( $order->id )
		);
		$result = $gateway->start( $order, $urls, $items );
		if ( is_wp_error( $result ) ) {
			$this->orders->update( $order->id, array( 'status' => Order::FAILED ) );
			$this->note( $order, $result->get_error_message() );
			return $result;
		}
		if ( isset( $result['ref'] ) ) {
			$this->orders->update( $order->id, array( 'gateway_ref' => substr( (string) $result['ref'], 0, 191 ) ) );
		}
		if ( Order::ON_HOLD === ( $result['status'] ?? '' ) ) {
			$this->hold( $order );
			return '';
		}
		return (string) ( $result['redirect'] ?? '' );
	}

	/**
	 * Wait for an offline payment.
	 *
	 * @param Order $order Order.
	 */
	public function hold( Order $order ): void {
		if ( $this->orders->transition( $order->id, array( Order::PENDING ), Order::ON_HOLD ) ) {
			$this->changed( $order->id, Order::ON_HOLD );
		}
	}

	/**
	 * Apply an event from a gateway: a payment, a refund, or a failure.
	 *
	 * @param PaymentGateway                                                                                                     $gateway Gateway.
	 * @param array{type: string, order_id: int, ref: string, amount: int, currency: string, charge?: string, checkout?: string} $event   Event.
	 */
	public function apply( PaymentGateway $gateway, array $event ): ?Order {
		if ( 'refunded' === $event['type'] ) {
			$order = $this->orders->find_by_charge( $gateway->id(), (string) ( $event['charge'] ?? '' ) );
			if ( null === $order ) {
				return null;
			}
			$this->record_refund( $order, $gateway->id(), $event['ref'], $event['amount'], __( 'Refunded at the payment service.', 'wpinterface-lms' ) );
			return $this->orders->get( $order->id );
		}
		$order = $this->orders->get( $event['order_id'] );
		if ( null === $order || $order->gateway !== $gateway->id() ) {
			return null;
		}
		// An event naming a checkout must name this order's checkout: another id belongs to some
		// other attempt, and an order whose payment never started has none.
		if ( '' !== ( $event['checkout'] ?? '' ) && $event['checkout'] !== $order->gateway_ref ) {
			return null;
		}
		if ( 'failed' === $event['type'] ) {
			if ( $this->orders->transition( $order->id, array( Order::PENDING ), Order::FAILED ) ) {
				$this->note( $order, __( 'The payment service reported the payment failed.', 'wpinterface-lms' ) );
				$this->changed( $order->id, Order::FAILED );
			}
			return $this->orders->get( $order->id );
		}
		if ( 'paid' !== $event['type'] ) {
			return $order;
		}
		if ( $event['amount'] !== $order->total || strtoupper( $event['currency'] ) !== $order->currency ) {
			// Paid, but not what was asked: keep the money on record and let a person decide.
			$this->orders->add_transaction( $order, $gateway->id(), 'charge', $event['ref'], $event['amount'], array( 'mismatch' => true ) );
			if ( $this->orders->transition( $order->id, array( Order::PENDING, Order::FAILED ), Order::ON_HOLD ) ) {
				$this->note( $order, __( 'The amount paid does not match the order. Check the payment, then mark the order paid or refund it.', 'wpinterface-lms' ) );
				$this->logger->warning( sprintf( 'Order %d: paid %d %s, expected %d %s.', $order->id, $event['amount'], $event['currency'], $order->total, $order->currency ) );
			}
			return $this->orders->get( $order->id );
		}
		$this->complete( $order, $gateway->id(), $event['ref'], $event['amount'] );
		return $this->orders->get( $order->id );
	}

	/**
	 * Limits are checked when an order is placed and a use is counted when it is paid, so two
	 * unpaid orders can both pass the check. After counting, tell the owner when a paid order
	 * went over a limit. The buyer has paid and keeps the course; the order says what happened.
	 *
	 * @param Order  $order Paid order.
	 * @param string $code  Coupon code.
	 */
	private function check_coupon_limits( Order $order, string $code ): void {
		$coupon = $this->coupon_repo->find( $code );
		if ( null === $coupon ) {
			return;
		}
		$over_total = $coupon->usage_limit > 0 && $coupon->used > $coupon->usage_limit;
		$over_buyer = $coupon->per_user_limit > 0 && $order->user_id > 0 && $this->coupon_repo->uses_by( $coupon, $order->user_id ) > $coupon->per_user_limit;
		if ( ! $over_total && ! $over_buyer ) {
			return;
		}
		$this->note(
			$order,
			$over_total
				/* translators: 1: coupon code, 2: uses allowed. */
				? sprintf( __( 'Coupon %1$s was used beyond its limit of %2$d uses: another order with it was paid first. The buyer paid the discounted price and is enrolled.', 'wpinterface-lms' ), $coupon->code, $coupon->usage_limit )
				/* translators: 1: coupon code, 2: uses allowed per customer. */
				: sprintf( __( 'Coupon %1$s was used beyond its limit of %2$d uses per customer. The buyer paid the discounted price and is enrolled.', 'wpinterface-lms' ), $coupon->code, $coupon->per_user_limit )
		);
		$this->logger->warning( sprintf( 'Order %d: coupon %s went over its %s limit.', $order->id, $coupon->code, $over_total ? 'total' : 'per-customer' ) );

		/**
		 * Fires when a paid order used a coupon beyond one of its limits.
		 *
		 * @since 1.0.0
		 * @param Order  $order Order.
		 * @param string $code  Coupon code.
		 * @param string $limit "total" or "customer".
		 */
		do_action( 'publms_coupon_over_limit', $order, $coupon->code, $over_total ? 'total' : 'customer' );
	}

	/**
	 * Mark an order paid: enroll the buyer, count the coupon, send the receipt. Only the first
	 * call for an order does anything.
	 *
	 * @param Order  $order   Order.
	 * @param string $gateway Gateway that took the money ('' for none).
	 * @param string $ref     Charge reference ('' for none).
	 * @param int    $amount  Amount charged.
	 * @param string $note    Note for staff.
	 */
	public function complete( Order $order, string $gateway, string $ref, int $amount, string $note = '' ): bool {
		if ( '' !== $ref ) {
			$this->orders->add_transaction( $order, $gateway, 'charge', $ref, $amount );
		}
		if ( ! $this->orders->transition( $order->id, array( Order::PENDING, Order::ON_HOLD, Order::FAILED, Order::CANCELLED ), Order::COMPLETED, current_time( 'mysql', true ) ) ) {
			return false;
		}
		if ( '' !== $note ) {
			$this->note( $order, $note );
		}
		foreach ( $this->orders->items( $order->id ) as $item ) {
			/**
			 * Deliver an order line yourself (Pro: bundles, gifts, plans). Return true when
			 * handled; course lines not handled here enroll the buyer.
			 *
			 * @since 0.7.0
			 * @param bool                 $handled Whether the line is delivered.
			 * @param Order                $order   Order.
			 * @param array<string, mixed> $item    Line: item_type, object_id, course_id, name, totals.
			 */
			if ( (bool) apply_filters( 'publms_fulfil_item', false, $order, $item ) || Products::COURSE !== $item['item_type'] ) {
				continue;
			}
			$result = $this->enrollment->enroll( $order->user_id, $item['course_id'], EnrollmentService::SOURCE_ORDER, $order->id );
			if ( is_wp_error( $result ) ) {
				/* translators: 1: course title, 2: reason. */
				$this->note( $order, sprintf( __( 'Could not enroll the buyer in %1$s: %2$s', 'wpinterface-lms' ), $item['name'], $result->get_error_message() ) );
			}
		}
		if ( '' !== $order->coupon_code ) {
			$coupon = $this->coupon_repo->find( $order->coupon_code );
			if ( null !== $coupon ) {
				$this->coupon_repo->record_use( $coupon, $order->id, $order->user_id );
				$this->check_coupon_limits( $order, $coupon->code );
			}
		}
		$this->changed( $order->id, Order::COMPLETED );
		return true;
	}

	/**
	 * Cancel an unpaid order.
	 *
	 * @param Order  $order Order.
	 * @param string $note  Why.
	 */
	public function cancel( Order $order, string $note = '' ): bool {
		if ( ! $this->orders->transition( $order->id, array( Order::PENDING, Order::ON_HOLD, Order::FAILED ), Order::CANCELLED ) ) {
			return false;
		}
		if ( '' !== $note ) {
			$this->note( $order, $note );
		}
		$this->changed( $order->id, Order::CANCELLED );
		return true;
	}

	/**
	 * Refund some or all of a paid order, through the payment service when asked.
	 *
	 * @param Order  $order       Order.
	 * @param int    $amount      Amount.
	 * @param string $reason      Reason.
	 * @param bool   $via_gateway Send the money back through the payment service.
	 * @return Order|\WP_Error
	 */
	public function refund( Order $order, int $amount, string $reason, bool $via_gateway ) {
		if ( $amount <= 0 || $amount > $order->refundable() ) {
			return new \WP_Error(
				'publms_refund_amount',
				/* translators: %s: amount. */
				sprintf( __( 'Refund an amount up to %s.', 'wpinterface-lms' ), $this->store->format( $order->refundable(), $order->currency ) ),
				array( 'status' => 400 )
			);
		}
		$gateway = $this->gateways->get( $order->gateway );
		$ref     = 'manual-' . $order->id . '-' . ( $order->refunded + $amount );
		if ( $via_gateway ) {
			$charge = $this->orders->charge_ref( $order->id );
			if ( null === $gateway || ! $gateway->supports_refunds() || '' === $charge ) {
				return new \WP_Error( 'publms_refund_gateway', __( 'This order cannot be refunded through its payment method. Return the money yourself, then record the refund without the payment service.', 'wpinterface-lms' ), array( 'status' => 400 ) );
			}
			$result = $gateway->refund( $order, $charge, $amount, $reason );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			$ref = $result;
		}
		$this->record_refund( $order, $via_gateway && null !== $gateway ? $gateway->id() : 'manual', $ref, $amount, $reason );
		return $this->orders->get( $order->id ) ?? $order;
	}

	/**
	 * Record a refund once: the refunded amount, the status, and on a full refund the end of
	 * the enrollments the order gave.
	 *
	 * @param Order  $order   Order.
	 * @param string $gateway Gateway.
	 * @param string $ref     Refund reference.
	 * @param int    $amount  Amount.
	 * @param string $reason  Reason.
	 */
	private function record_refund( Order $order, string $gateway, string $ref, int $amount, string $reason ): void {
		if ( ! $this->orders->add_transaction( $order, $gateway, 'refund', $ref, $amount, array( 'reason' => $reason ) ) ) {
			return;
		}
		$after = $this->orders->add_refunded( $order->id, $amount );
		if ( null === $after ) {
			return;
		}
		$full = $after->refunded >= $after->total;
		$this->orders->transition( $order->id, array( Order::COMPLETED, Order::PARTIAL ), $full ? Order::REFUNDED : Order::PARTIAL );
		$this->note(
			$after,
			trim(
				/* translators: 1: amount, 2: reason. */
				sprintf( __( 'Refunded %1$s. %2$s', 'wpinterface-lms' ), $this->store->format( $amount, $order->currency ), $reason )
			)
		);
		if ( $full ) {
			$this->enrollment->cancel_source( EnrollmentService::SOURCE_ORDER, $order->id, 'refund' );
		}
		$fresh = $this->orders->get( $order->id );
		if ( null !== $fresh ) {
			/**
			 * Fires after a refund is recorded.
			 *
			 * @since 0.5.0
			 * @param Order  $order  Order after the refund.
			 * @param int    $amount Amount refunded now.
			 * @param string $reason Reason.
			 */
			do_action( 'publms_order_refunded', $fresh, $amount, $reason );
		}
	}

	/**
	 * Cancel orders nobody paid for in two days. Runs daily.
	 */
	public function cancel_stale(): void {
		foreach ( $this->orders->stale_pending( gmdate( 'Y-m-d H:i:s', time() - 2 * DAY_IN_SECONDS ) ) as $id ) {
			$order = $this->orders->get( $id );
			if ( null !== $order ) {
				$this->cancel( $order, __( 'Cancelled: not paid within two days.', 'wpinterface-lms' ) );
			}
		}
	}

	/**
	 * Add a line to an order's staff notes.
	 *
	 * @param Order  $order Order.
	 * @param string $text  Note.
	 */
	public function note( Order $order, string $text ): void {
		$current = $this->orders->get( $order->id );
		$notes   = null === $current ? '' : $current->note;
		$line    = '[' . current_time( 'mysql', true ) . ' UTC] ' . sanitize_text_field( $text );
		$this->orders->update( $order->id, array( 'note' => '' === $notes ? $line : $notes . "\n" . $line ) );
	}

	/**
	 * Announce a status change.
	 *
	 * @param int    $order_id Order.
	 * @param string $status   New status.
	 */
	private function changed( int $order_id, string $status ): void {
		$order = $this->orders->get( $order_id );
		if ( null === $order ) {
			return;
		}

		/**
		 * Fires when an order changes status. The more specific publms_order_{status} fires too,
		 * e.g. publms_order_completed.
		 *
		 * @since 0.5.0
		 * @param Order  $order  Order.
		 * @param string $status New status.
		 */
		do_action( 'publms_order_status_changed', $order, $status );

		/**
		 * Fires when an order reaches a status (completed, on-hold, failed, cancelled).
		 *
		 * @since 0.5.0
		 * @param Order $order Order.
		 */
		do_action( 'publms_order_' . str_replace( '-', '_', $status ), $order );
	}

	/**
	 * The repository.
	 */
	public function orders(): OrderRepository {
		return $this->orders;
	}
}
