<?php
/**
 * Payment gateway contract.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Commerce\Gateways;

use PublicLMS\Commerce\Orders\Order;

defined( 'ABSPATH' ) || exit;

/**
 * A way to pay (ADR 0001, decision 7). The free edition ships Offline, Stripe and PayPal; Pro and
 * add-ons add more through the publms_payment_gateways filter.
 *
 * Every outcome a gateway reports is an event array: type (paid, refunded or failed), order_id,
 * ref (the payment service's id for the charge or refund), amount and currency. OrderService
 * applies events, and the transactions table's unique key makes repeats harmless.
 *
 * @phpstan-type Event array{type: string, order_id: int, ref: string, amount: int, currency: string, charge?: string}
 */
interface PaymentGateway {

	/**
	 * Id: lower case letters, digits, dashes.
	 */
	public function id(): string;

	/**
	 * Name buyers see.
	 */
	public function title(): string;

	/**
	 * Line under the name at checkout.
	 */
	public function description(): string;

	/**
	 * Whether buyers can pay this way now, in this currency.
	 *
	 * @param string $currency ISO 4217 code.
	 */
	public function is_available( string $currency ): bool;

	/**
	 * Mode: test or live.
	 */
	public function mode(): string;

	/**
	 * Start paying for an order.
	 *
	 * @param Order                                                 $order Order (pending).
	 * @param array{return: string, cancel: string}                 $urls  Where the payment service sends the buyer back.
	 * @param list<array{course_id: int, name: string, total: int}> $items Lines.
	 * @return array{redirect?: string, status?: string, ref?: string}|\WP_Error A URL to send the buyer to,
	 *         or a status for the order (on-hold); ref is the payment service's checkout id.
	 */
	public function start( Order $order, array $urls, array $items );

	/**
	 * Check a buyer who came back from the payment service.
	 *
	 * @param Order                 $order Order.
	 * @param array<string, string> $query Query arguments of the return URL.
	 * @return array{type: string, order_id: int, ref: string, amount: int, currency: string}|\WP_Error|null
	 *         A paid event, an error, or null when payment is not confirmed yet.
	 */
	public function confirm( Order $order, array $query );

	/**
	 * Verify and read a webhook.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return list<array{type: string, order_id: int, ref: string, amount: int, currency: string, charge?: string}>|\WP_Error
	 */
	public function webhook( \WP_REST_Request $request );

	/**
	 * Whether refunds can be sent through the payment service.
	 */
	public function supports_refunds(): bool;

	/**
	 * Refund through the payment service.
	 *
	 * @param Order  $order  Order.
	 * @param string $charge The charge's reference.
	 * @param int    $amount Amount.
	 * @param string $reason Reason.
	 * @return string|\WP_Error The refund's reference.
	 */
	public function refund( Order $order, string $charge, int $amount, string $reason );

	/**
	 * Settings shown on LMS → Payments.
	 *
	 * @return list<array{id: string, label: string, type: string, help?: string, choices?: array<string, string>, default?: mixed}>
	 *         Types: toggle, text, textarea, secret, select.
	 */
	public function fields(): array;
}
