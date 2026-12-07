<?php
/**
 * Amounts of money.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Commerce;

defined( 'ABSPATH' ) || exit;

/**
 * Money as integers in the currency's minor unit (ADR 0001): parsing decimals, formatting for
 * people, percentages with half-up rounding, and splitting an amount across lines so the parts
 * always add up. Never a float.
 */
final class Money {

	/**
	 * Currencies with a minor unit other than two digits.
	 */
	private const DECIMALS = array(
		'BIF' => 0,
		'CLP' => 0,
		'DJF' => 0,
		'GNF' => 0,
		'ISK' => 0,
		'JPY' => 0,
		'KMF' => 0,
		'KRW' => 0,
		'PYG' => 0,
		'RWF' => 0,
		'UGX' => 0,
		'VND' => 0,
		'VUV' => 0,
		'XAF' => 0,
		'XOF' => 0,
		'XPF' => 0,
		'BHD' => 3,
		'IQD' => 3,
		'JOD' => 3,
		'KWD' => 3,
		'LYD' => 3,
		'OMR' => 3,
		'TND' => 3,
	);

	/**
	 * Digits after the decimal point.
	 *
	 * @param string $currency ISO 4217 code.
	 */
	public static function decimals( string $currency ): int {
		return self::DECIMALS[ strtoupper( $currency ) ] ?? 2;
	}

	/**
	 * A decimal string ("49.9", "1,234.50") in minor units. Invalid input is 0.
	 *
	 * @param string $amount   Amount.
	 * @param string $currency Currency.
	 */
	public static function parse( string $amount, string $currency ): int {
		$amount = trim( str_replace( array( ',', ' ' ), '', $amount ) );
		if ( 1 !== preg_match( '/^(\d+)(?:\.(\d+))?\z/', $amount, $m ) ) {
			return 0;
		}
		$digits   = self::decimals( $currency );
		$fraction = $m[2] ?? '';
		// Round half up on the first digit past the currency's precision.
		$kept  = substr( str_pad( $fraction, $digits, '0' ), 0, $digits );
		$next  = (int) ( $fraction[ $digits ] ?? '0' );
		$minor = (int) ( $m[1] . $kept );
		return $next >= 5 ? $minor + 1 : $minor;
	}

	/**
	 * Minor units as a plain decimal string ("49.90"), for storage and gateways.
	 *
	 * @param int    $minor    Amount.
	 * @param string $currency Currency.
	 */
	public static function decimal( int $minor, string $currency ): string {
		$digits = self::decimals( $currency );
		$sign   = $minor < 0 ? '-' : '';
		$abs    = (string) abs( $minor );
		if ( 0 === $digits ) {
			return $sign . $abs;
		}
		$abs = str_pad( $abs, $digits + 1, '0', STR_PAD_LEFT );
		return $sign . substr( $abs, 0, -$digits ) . '.' . substr( $abs, -$digits );
	}

	/**
	 * Minor units for people: symbol, separators and position from the settings.
	 *
	 * @param int                  $minor    Amount.
	 * @param string               $currency Currency.
	 * @param array<string, mixed> $format   position (left, right, left_space, right_space),
	 *                                       thousands, decimal.
	 */
	public static function format( int $minor, string $currency, array $format = array() ): string {
		$parts  = explode( '.', self::decimal( abs( $minor ), $currency ) );
		$whole  = implode( (string) ( $format['thousands'] ?? ',' ), str_split( strrev( $parts[0] ), 3 ) );
		$number = strrev( $whole ) . ( isset( $parts[1] ) ? (string) ( $format['decimal'] ?? '.' ) . $parts[1] : '' );
		$symbol = Currencies::symbol( $currency );
		$text   = match ( (string) ( $format['position'] ?? 'left' ) ) {
			'right' => $number . $symbol,
			'left_space' => $symbol . "\u{00A0}" . $number,
			'right_space' => $number . "\u{00A0}" . $symbol,
			default => $symbol . $number,
		};
		return ( $minor < 0 ? '-' : '' ) . $text;
	}

	/**
	 * A percentage of an amount, half up. The rate is in basis points (19% = 1900).
	 *
	 * @param int $minor        Amount.
	 * @param int $basis_points Rate.
	 */
	public static function percent( int $minor, int $basis_points ): int {
		return intdiv( $minor * $basis_points + 5000, 10000 );
	}

	/**
	 * The tax inside a price that already includes it, half up.
	 *
	 * @param int $gross        Price with tax.
	 * @param int $basis_points Rate.
	 */
	public static function included_tax( int $gross, int $basis_points ): int {
		if ( $basis_points <= 0 ) {
			return 0;
		}
		$net = intdiv( $gross * 10000 * 2 + ( 10000 + $basis_points ), ( 10000 + $basis_points ) * 2 );
		return $gross - $net;
	}

	/**
	 * Split an amount across lines in proportion to their weights; the parts always add up to
	 * the amount (the remainder goes to the largest lines first).
	 *
	 * @param int       $amount  Amount to split.
	 * @param list<int> $weights Line weights.
	 * @return list<int>
	 */
	public static function allocate( int $amount, array $weights ): array {
		$total = array_sum( $weights );
		if ( $total <= 0 || $amount <= 0 || array() === $weights ) {
			return array_fill( 0, count( $weights ), 0 );
		}
		$parts = array();
		foreach ( $weights as $weight ) {
			$parts[] = intdiv( $amount * $weight, $total );
		}
		$left  = $amount - array_sum( $parts );
		$order = array_keys( $weights );
		usort( $order, static fn( int $a, int $b ): int => $weights[ $b ] <=> $weights[ $a ] ?: $a <=> $b );
		$count = count( $order );
		for ( $i = 0; $left > 0 && $count > 0; ++$i ) {
			++$parts[ $order[ $i % $count ] ];
			--$left;
		}
		return $parts;
	}

	/**
	 * A rate from a percentage string ("19", "7.25") in basis points.
	 *
	 * @param string $percent Percentage.
	 */
	public static function basis_points( string $percent ): int {
		return self::parse( $percent, 'USD' );
	}
}
