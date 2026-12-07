<?php
/**
 * Order totals.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Commerce;

use PublicLMS\Commerce\Coupons\Coupon;

defined( 'ABSPATH' ) || exit;

/**
 * Works out what an order costs, from course prices alone (ADR 0001): the coupon's discount is
 * spread over the lines it applies to in proportion to their prices, then tax is worked out per
 * line and rounded half up. Line totals always add up to the order total. No WordPress calls,
 * so it is unit-tested with vectors (tests/vectors/money.json).
 */
final class Calculator {

	/**
	 * Totals for some lines.
	 *
	 * @param list<array{course_id: int, name: string, price: int}> $lines   Lines, prices in minor units.
	 * @param Coupon|null                                           $coupon  A valid coupon, or null.
	 * @param int                                                   $rate    Tax rate in basis points.
	 * @param bool                                                  $inclusive Whether prices include tax.
	 * @return array{lines: list<array{course_id: int, name: string, price: int, discount: int, tax: int, total: int}>, subtotal: int, discount: int, tax: int, total: int, rate: int, include: bool}
	 */
	public static function totals( array $lines, ?Coupon $coupon, int $rate, bool $inclusive ): array {
		$prices   = array_map( static fn( array $line ): int => max( 0, $line['price'] ), $lines );
		$eligible = array();
		foreach ( $lines as $i => $line ) {
			$eligible[ $i ] = null !== $coupon && $coupon->applies_to( $line['course_id'] ) ? $prices[ $i ] : 0;
		}
		$base     = array_sum( $eligible );
		$discount = 0;
		if ( null !== $coupon && $base > 0 ) {
			$discount = Coupon::PERCENT === $coupon->type ? Money::percent( $base, min( 10000, $coupon->amount ) ) : min( $coupon->amount, $base );
		}
		$shares = Money::allocate( $discount, array_values( $eligible ) );

		$out    = array();
		$totals = array(
			'subtotal' => 0,
			'discount' => 0,
			'tax'      => 0,
			'total'    => 0,
		);
		foreach ( array_values( $lines ) as $i => $line ) {
			$after = $prices[ $i ] - ( $shares[ $i ] ?? 0 );
			if ( $inclusive ) {
				$tax   = Money::included_tax( $after, $rate );
				$total = $after;
			} else {
				$tax   = $rate > 0 ? Money::percent( $after, $rate ) : 0;
				$total = $after + $tax;
			}
			$out[]               = array(
				'course_id' => $line['course_id'],
				'name'      => $line['name'],
				'price'     => $prices[ $i ],
				'discount'  => $shares[ $i ] ?? 0,
				'tax'       => $tax,
				'total'     => $total,
			);
			$totals['subtotal'] += $prices[ $i ];
			$totals['discount'] += $shares[ $i ] ?? 0;
			$totals['tax']      += $tax;
			$totals['total']    += $total;
		}//end foreach
		return array(
			'lines'    => $out,
			'subtotal' => $totals['subtotal'],
			'discount' => $totals['discount'],
			'tax'      => $totals['tax'],
			'total'    => $totals['total'],
			'rate'     => $rate,
			'include'  => $inclusive,
		);
	}
}
