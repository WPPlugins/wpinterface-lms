<?php
/**
 * A discount code.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Commerce\Coupons;

defined( 'ABSPATH' ) || exit;

/**
 * One row of the coupons table. A percentage is in basis points (10% = 1000); a fixed amount is
 * in the store currency's minor unit.
 */
final class Coupon {

	public const PERCENT = 'percent';
	public const FIXED   = 'fixed';

	public const ACTIVE   = 'active';
	public const DISABLED = 'disabled';

	/**
	 * Constructor.
	 *
	 * @param int         $id             Id.
	 * @param string      $code           Code, upper case.
	 * @param string      $type           percent or fixed.
	 * @param int         $amount         Basis points or minor units.
	 * @param list<int>   $course_ids     Courses it applies to; empty for any.
	 * @param int         $min_subtotal   Smallest subtotal it works on.
	 * @param int         $usage_limit    Paid orders allowed in all (0: no limit).
	 * @param int         $per_user_limit Paid orders allowed per customer (0: no limit).
	 * @param int         $used           Paid orders that used it.
	 * @param string|null $starts_at      GMT start.
	 * @param string|null $expires_at     GMT end.
	 * @param string      $status         active or disabled.
	 */
	public function __construct(
		public readonly int $id,
		public readonly string $code,
		public readonly string $type,
		public readonly int $amount,
		public readonly array $course_ids,
		public readonly int $min_subtotal,
		public readonly int $usage_limit,
		public readonly int $per_user_limit,
		public readonly int $used,
		public readonly ?string $starts_at,
		public readonly ?string $expires_at,
		public readonly string $status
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
			(string) $row['code'],
			self::FIXED === $row['type'] ? self::FIXED : self::PERCENT,
			(int) $row['amount'],
			self::ids( (string) ( $row['course_ids'] ?? '' ) ),
			(int) $row['min_subtotal'],
			(int) $row['usage_limit'],
			(int) $row['per_user_limit'],
			(int) $row['used'],
			empty( $row['starts_at'] ) ? null : (string) $row['starts_at'],
			empty( $row['expires_at'] ) ? null : (string) $row['expires_at'],
			self::DISABLED === $row['status'] ? self::DISABLED : self::ACTIVE
		);
	}

	/**
	 * Course ids from the stored list.
	 *
	 * @param string $stored Comma-separated ids.
	 * @return list<int>
	 */
	public static function ids( string $stored ): array {
		return array_values( array_unique( array_filter( array_map( 'intval', explode( ',', $stored ) ) ) ) );
	}

	/**
	 * Whether the code discounts a course.
	 *
	 * @param int $course_id Course.
	 */
	public function applies_to( int $course_id ): bool {
		return array() === $this->course_ids || in_array( $course_id, $this->course_ids, true );
	}

	/**
	 * A normalised code: trimmed, upper case, letters, digits, dashes and underscores.
	 *
	 * @param string $code Code.
	 */
	public static function normalise( string $code ): string {
		return substr( (string) preg_replace( '/[^A-Z0-9_-]/', '', strtoupper( trim( $code ) ) ), 0, 50 );
	}
}
