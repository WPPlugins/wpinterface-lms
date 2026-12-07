<?php
/**
 * An order.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Commerce\Orders;

defined( 'ABSPATH' ) || exit;

/**
 * One row of the orders table (ADR 0001). Amounts are in the minor unit of $currency.
 */
final class Order {

	public const PENDING   = 'pending';
	public const ON_HOLD   = 'on-hold';
	public const COMPLETED = 'completed';
	public const FAILED    = 'failed';
	public const CANCELLED = 'cancelled';
	public const REFUNDED  = 'refunded';
	public const PARTIAL   = 'partially-refunded';

	/**
	 * Statuses in which the buyer has paid.
	 */
	public const PAID = array( self::COMPLETED, self::PARTIAL );

	/**
	 * Constructor.
	 *
	 * @param int         $id                 Id.
	 * @param string      $order_key          Unguessable reference for receipt links.
	 * @param int         $user_id            Buyer.
	 * @param string      $status             Status.
	 * @param string      $currency           ISO 4217 code.
	 * @param int         $subtotal           Prices before the discount.
	 * @param int         $discount           Coupon discount.
	 * @param int         $tax                Tax.
	 * @param int         $total              What the buyer pays.
	 * @param int         $refunded           Refunded so far.
	 * @param bool        $prices_include_tax Whether prices included tax.
	 * @param int         $tax_rate           Basis points.
	 * @param string      $country            Buyer's country for tax.
	 * @param string      $coupon_code        Coupon used.
	 * @param string      $gateway            Payment method.
	 * @param string      $gateway_ref        Payment service's id for the checkout.
	 * @param string      $mode               test or live.
	 * @param string      $billing_name       Name.
	 * @param string      $billing_email      Email.
	 * @param string      $note               Notes for staff.
	 * @param string      $created_at         GMT.
	 * @param string      $updated_at         GMT.
	 * @param string|null $paid_at            GMT.
	 * @param int         $subscription_id    Pro: the subscription this order pays for (0: none).
	 * @param string      $data               Pro: JSON extras (gift, invoice kind, purchase order).
	 */
	public function __construct(
		public readonly int $id,
		public readonly string $order_key,
		public readonly int $user_id,
		public readonly string $status,
		public readonly string $currency,
		public readonly int $subtotal,
		public readonly int $discount,
		public readonly int $tax,
		public readonly int $total,
		public readonly int $refunded,
		public readonly bool $prices_include_tax,
		public readonly int $tax_rate,
		public readonly string $country,
		public readonly string $coupon_code,
		public readonly string $gateway,
		public readonly string $gateway_ref,
		public readonly string $mode,
		public readonly string $billing_name,
		public readonly string $billing_email,
		public readonly string $note,
		public readonly string $created_at,
		public readonly string $updated_at,
		public readonly ?string $paid_at,
		public readonly int $subscription_id = 0,
		public readonly string $data = ''
	) {
	}

	/**
	 * From a database row.
	 *
	 * @param array<string, mixed> $row Row.
	 */
	public static function from_row( array $row ): self {
		return new self(
			(int) $row['id'],
			(string) $row['order_key'],
			(int) $row['user_id'],
			(string) $row['status'],
			(string) $row['currency'],
			(int) $row['subtotal'],
			(int) $row['discount'],
			(int) $row['tax'],
			(int) $row['total'],
			(int) $row['refunded'],
			(bool) $row['prices_include_tax'],
			(int) $row['tax_rate'],
			(string) $row['country'],
			(string) $row['coupon_code'],
			(string) $row['gateway'],
			(string) $row['gateway_ref'],
			(string) $row['mode'],
			(string) $row['billing_name'],
			(string) $row['billing_email'],
			(string) ( $row['note'] ?? '' ),
			(string) $row['created_at'],
			(string) $row['updated_at'],
			empty( $row['paid_at'] ) ? null : (string) $row['paid_at'],
			(int) ( $row['subscription_id'] ?? 0 ),
			(string) ( $row['data'] ?? '' )
		);
	}

	/**
	 * A value from the order's JSON extras.
	 *
	 * @param string $key Key.
	 * @return mixed
	 */
	public function extra( string $key ) {
		$data = json_decode( $this->data, true );
		return is_array( $data ) ? ( $data[ $key ] ?? null ) : null;
	}

	/**
	 * Whether the buyer has paid and not been refunded in full.
	 */
	public function is_paid(): bool {
		return in_array( $this->status, self::PAID, true );
	}

	/**
	 * What can still be refunded.
	 */
	public function refundable(): int {
		return $this->is_paid() ? max( 0, $this->total - $this->refunded ) : 0;
	}

	/**
	 * The order number people see.
	 */
	public function number(): string {
		/**
		 * Filter how order numbers look.
		 *
		 * @since 0.5.0
		 * @param string $number Number.
		 * @param Order  $order  Order.
		 */
		return (string) apply_filters( 'publms_order_number', (string) $this->id, $this );
	}
}
