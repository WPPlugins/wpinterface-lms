<?php
/**
 * Currencies the store can sell in.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Commerce;

defined( 'ABSPATH' ) || exit;

/**
 * The currencies Stripe and PayPal both accept for card payments, with their symbols. The list
 * is filterable; a currency a gateway cannot take is refused by that gateway at checkout.
 */
final class Currencies {

	/**
	 * Codes and symbols.
	 */
	private const SYMBOLS = array(
		'USD' => '$',
		'EUR' => '€',
		'GBP' => '£',
		'AUD' => 'A$',
		'CAD' => 'C$',
		'NZD' => 'NZ$',
		'JPY' => '¥',
		'CHF' => 'CHF',
		'SEK' => 'kr',
		'NOK' => 'kr',
		'DKK' => 'kr',
		'PLN' => 'zł',
		'CZK' => 'Kč',
		'HUF' => 'Ft',
		'ILS' => '₪',
		'MXN' => 'MX$',
		'BRL' => 'R$',
		'HKD' => 'HK$',
		'SGD' => 'S$',
		'TWD' => 'NT$',
		'THB' => '฿',
		'PHP' => '₱',
		'MYR' => 'RM',
		'INR' => '₹',
		'NPR' => 'Rs',
		'ZAR' => 'R',
		'AED' => 'AED',
		'SAR' => 'SAR',
		'TRY' => '₺',
		'KRW' => '₩',
		'IDR' => 'Rp',
		'NGN' => '₦',
		'KES' => 'KSh',
		'EGP' => 'E£',
		'PKR' => 'Rs',
		'BDT' => '৳',
		'VND' => '₫',
		'CLP' => 'CLP$',
		'COP' => 'COL$',
		'ARS' => 'AR$',
	);

	/**
	 * Every code, filterable.
	 *
	 * @return array<string, string> Symbol by code.
	 */
	public static function all(): array {
		/**
		 * Filter the currencies a site may sell in.
		 *
		 * @since 0.5.0
		 * @param array<string, string> $currencies Symbol by ISO 4217 code.
		 */
		return (array) apply_filters( 'publms_currencies', self::SYMBOLS );
	}

	/**
	 * The symbol of a currency, or its code.
	 *
	 * @param string $code Code.
	 */
	public static function symbol( string $code ): string {
		return (string) ( self::all()[ strtoupper( $code ) ] ?? strtoupper( $code ) );
	}

	/**
	 * Whether a code is known.
	 *
	 * @param string $code Code.
	 */
	public static function exists( string $code ): bool {
		return isset( self::all()[ strtoupper( $code ) ] );
	}
}
