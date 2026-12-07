<?php
/**
 * Order emails.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Commerce;

use PublicLMS\Commerce\Gateways\Gateways;
use PublicLMS\Commerce\Gateways\OfflineGateway;
use PublicLMS\Commerce\Orders\Order;
use PublicLMS\Commerce\Orders\OrderRepository;
use PublicLMS\Learning\Emails\Mailer;

defined( 'ABSPATH' ) || exit;

/**
 * The receipt (with payment instructions while an offline order waits), the refund notice, and
 * the new-order notice to the store. Templates: templates/emails/order-*.php.
 */
final class OrderEmails {

	/**
	 * Constructor.
	 *
	 * @param Mailer          $mailer   Mailer.
	 * @param OrderRepository $orders   Orders.
	 * @param Store           $store    Store settings.
	 * @param Gateways        $gateways Gateways.
	 * @param Checkout        $checkout Checkout (receipt links).
	 */
	public function __construct(
		private readonly Mailer $mailer,
		private readonly OrderRepository $orders,
		private readonly Store $store,
		private readonly Gateways $gateways,
		private readonly Checkout $checkout
	) {
	}

	/**
	 * Attach hooks.
	 */
	public function hooks(): void {
		add_action( 'publms_order_completed', array( $this, 'receipt' ) );
		add_action( 'publms_order_on_hold', array( $this, 'receipt' ) );
		add_action( 'publms_order_completed', array( $this, 'store_notice' ), 20 );
		add_action( 'publms_order_on_hold', array( $this, 'store_notice' ), 20 );
		add_action( 'publms_order_refunded', array( $this, 'refunded' ), 10, 2 );
	}

	/**
	 * The buyer's receipt, or their payment instructions.
	 *
	 * @param Order $order Order.
	 */
	public function receipt( Order $order ): void {
		$waiting = Order::ON_HOLD === $order->status;
		$this->mailer->send(
			'order_receipt',
			$order->user_id,
			$waiting
				/* translators: %s: order number. */
				? sprintf( __( 'How to pay for order #%s', 'wpinterface-lms' ), $order->number() )
				/* translators: %s: order number. */
				: sprintf( __( 'Your receipt for order #%s', 'wpinterface-lms' ), $order->number() ),
			$this->vars( $order ) + array(
				'waiting'      => $waiting,
				'instructions' => $waiting && OfflineGateway::ID === $order->gateway ? $this->instructions() : '',
			)
		);
	}

	/**
	 * Tell the store about a new order.
	 *
	 * @param Order $order Order.
	 */
	public function store_notice( Order $order ): void {
		$to = $this->store->order_email();
		$this->mailer->send_to(
			$to,
			'',
			'order_admin',
			/* translators: 1: order number, 2: total. */
			sprintf( __( 'New order #%1$s: %2$s', 'wpinterface-lms' ), $order->number(), $this->store->format( $order->total, $order->currency ) ),
			$this->vars( $order ) + array(
				'buyer'  => $order->billing_name,
				'email'  => $order->billing_email,
				'admin'  => admin_url( 'admin.php?page=publms-orders&order=' . $order->id ),
				'status' => $order->status,
			)
		);
	}

	/**
	 * Tell the buyer about a refund.
	 *
	 * @param Order $order  Order.
	 * @param int   $amount Amount.
	 */
	public function refunded( Order $order, int $amount ): void {
		$this->mailer->send(
			'order_refunded',
			$order->user_id,
			/* translators: %s: order number. */
			sprintf( __( 'Refund for order #%s', 'wpinterface-lms' ), $order->number() ),
			$this->vars( $order ) + array(
				'amount' => $this->store->format( $amount, $order->currency ),
				'full'   => Order::REFUNDED === $order->status,
			)
		);
	}

	/**
	 * Variables every order email has.
	 *
	 * @param Order $order Order.
	 * @return array<string, mixed>
	 */
	private function vars( Order $order ): array {
		$items = array();
		foreach ( $this->orders->items( $order->id ) as $item ) {
			$items[] = array(
				'name'  => $item['name'],
				'total' => $this->store->format( $item['total'], $order->currency ),
				'url'   => Products::url( $item['item_type'], $item['object_id'] ),
			);
		}
		$gateway = $this->gateways->get( $order->gateway );
		return array(
			'number'   => $order->number(),
			'items'    => $items,
			'subtotal' => $this->store->format( $order->subtotal, $order->currency ),
			'discount' => $order->discount > 0 ? $this->store->format( $order->discount, $order->currency ) : '',
			'coupon'   => $order->coupon_code,
			'tax'      => $order->tax > 0 ? $this->store->format( $order->tax, $order->currency ) : '',
			'tax_note' => $order->prices_include_tax && $order->tax > 0,
			'tax_name' => $this->store->tax_label(),
			'total'    => $this->store->format( $order->total, $order->currency ),
			'method'   => null === $gateway ? '' : $gateway->title(),
			'url'      => $this->checkout->receipt_url( $order ),
		);
	}

	/**
	 * Offline payment instructions.
	 */
	private function instructions(): string {
		$gateway = $this->gateways->get( OfflineGateway::ID );
		return $gateway instanceof OfflineGateway ? $gateway->instructions() : '';
	}
}
