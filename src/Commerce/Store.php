<?php
/**
 * Store settings.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Commerce;

use PublicLMS\Content\Meta;
use PublicLMS\Content\PostTypes;
use PublicLMS\Core\Settings\Field;
use PublicLMS\Core\Settings\FieldType;
use PublicLMS\Core\Settings\Options;
use PublicLMS\Core\Settings\Section;

defined( 'ABSPATH' ) || exit;

/**
 * The store section of the settings (currency, how prices look, tax) and the prices of
 * courses. One currency per site; Pro's multi-currency (M7) builds on it.
 */
final class Store {

	public const SECTION = 'store';

	/**
	 * Constructor.
	 *
	 * @param Options $options Settings.
	 */
	public function __construct( private readonly Options $options ) {
	}

	/**
	 * The store's settings section.
	 */
	public static function section(): Section {
		$currencies = array_keys( Currencies::all() );
		return new Section(
			self::SECTION,
			array(
				new Field( 'currency', FieldType::SELECT, 'USD', array_combine( $currencies, $currencies ) ),
				new Field(
					'currency_position',
					FieldType::SELECT,
					'left',
					array(
						'left'        => 'left',
						'right'       => 'right',
						'left_space'  => 'left_space',
						'right_space' => 'right_space',
					)
				),
				new Field( 'thousands_separator', FieldType::TEXT, ',', array(), null, null, null, static fn( $v ): string => mb_substr( (string) $v, 0, 2 ) ),
				new Field( 'decimal_separator', FieldType::TEXT, '.', array(), null, null, null, static fn( $v ): string => '' === (string) $v ? '.' : mb_substr( (string) $v, 0, 2 ) ),
				// Tax (ADR 0001, decision 10): one rate, or a rate per country ("DE 19" per line).
				new Field( 'tax_enabled', FieldType::BOOLEAN, false ),
				new Field( 'prices_include_tax', FieldType::BOOLEAN, false ),
				new Field( 'tax_label', FieldType::TEXT, '' ),
				new Field( 'tax_rate', FieldType::TEXT, '0', array(), null, null, null, static fn( $v ): string => self::clean_rate( (string) $v ) ),
				new Field( 'tax_rates', FieldType::TEXTAREA, '', array(), null, null, null, static fn( $v ): string => self::clean_rates( (string) $v ) ),
				// Visitors check out by giving a name and email; an account is made for them.
				new Field( 'guest_checkout', FieldType::BOOLEAN, true ),
				// Who hears about new orders ('' for the site's admin email).
				new Field( 'order_email', FieldType::EMAIL, '' ),
			),
			'checkout'
		);
	}

	/**
	 * The store currency.
	 */
	public function currency(): string {
		$code = strtoupper( (string) $this->options->get( self::SECTION, 'currency' ) );
		return Currencies::exists( $code ) ? $code : 'USD';
	}

	/**
	 * The currency a visitor pays in: the store currency unless Pro's price zones say otherwise.
	 *
	 * @param list<int|string> $refs The products being bought, when known.
	 */
	public function sale_currency( array $refs = array() ): string {
		/**
		 * Filters the currency a visitor pays in (Pro: price zones, plan M7).
		 *
		 * @since 0.7.0
		 * @param string           $currency Currency code.
		 * @param list<int|string> $refs     Products being bought, when known.
		 */
		$code = strtoupper( (string) apply_filters( 'publms_sale_currency', $this->currency(), $refs ) );
		return Currencies::exists( $code ) ? $code : $this->currency();
	}

	/**
	 * An amount in the store currency, in another currency.
	 *
	 * @param int                  $minor   Amount in the store currency.
	 * @param string               $to      Currency.
	 * @param array<string, mixed> $context What it prices: type and id of the product.
	 */
	public function convert( int $minor, string $to, array $context = array() ): int {
		if ( strtoupper( $to ) === $this->currency() ) {
			return $minor;
		}

		/**
		 * Filters an amount converted from the store currency (Pro: rates and fixed prices per zone).
		 *
		 * @since 0.7.0
		 * @param int                  $minor   Amount in the store currency's minor unit.
		 * @param string               $from    Store currency.
		 * @param string               $to      Currency.
		 * @param array<string, mixed> $context Product type and id.
		 */
		return max( 0, (int) apply_filters( 'publms_convert_amount', $minor, $this->currency(), strtoupper( $to ), $context ) );
	}

	/**
	 * A store-currency amount as a visitor sees it: in the currency they pay in.
	 *
	 * @param int                  $minor   Amount in the store currency.
	 * @param array<string, mixed> $context Product type and id.
	 */
	public function display( int $minor, array $context = array() ): string {
		$currency = $this->sale_currency();
		return $this->format( $this->convert( $minor, $currency, $context ), $currency );
	}

	/**
	 * Amount for people, in the store currency unless given.
	 *
	 * @param int         $minor    Amount.
	 * @param string|null $currency Currency.
	 */
	public function format( int $minor, ?string $currency = null ): string {
		return Money::format(
			$minor,
			$currency ?? $this->currency(),
			array(
				'position'  => (string) $this->options->get( self::SECTION, 'currency_position' ),
				'thousands' => (string) $this->options->get( self::SECTION, 'thousands_separator' ),
				'decimal'   => (string) $this->options->get( self::SECTION, 'decimal_separator' ),
			)
		);
	}

	/**
	 * Whether tax is charged.
	 */
	public function tax_enabled(): bool {
		return (bool) $this->options->get( self::SECTION, 'tax_enabled' );
	}

	/**
	 * Whether entered prices already contain tax.
	 */
	public function prices_include_tax(): bool {
		return $this->tax_enabled() && (bool) $this->options->get( self::SECTION, 'prices_include_tax' );
	}

	/**
	 * The name of the tax on receipts.
	 */
	public function tax_label(): string {
		$label = (string) $this->options->get( self::SECTION, 'tax_label' );
		return '' !== $label ? $label : __( 'Tax', 'wpinterface-lms' );
	}

	/**
	 * Rates per country in basis points.
	 *
	 * @return array<string, int>
	 */
	public function country_rates(): array {
		return self::parse_rates( (string) $this->options->get( self::SECTION, 'tax_rates' ) );
	}

	/**
	 * Whether checkout must ask for a country: tax varies by country.
	 */
	public function needs_country(): bool {
		return $this->tax_enabled() && array() !== $this->country_rates();
	}

	/**
	 * The tax rate for a buyer, in basis points.
	 *
	 * @param string $country ISO 3166 code, or ''.
	 */
	public function tax_rate( string $country ): int {
		if ( ! $this->tax_enabled() ) {
			return 0;
		}
		$rates = $this->country_rates();
		return $rates[ strtoupper( $country ) ] ?? Money::basis_points( (string) $this->options->get( self::SECTION, 'tax_rate' ) );
	}

	/**
	 * Whether visitors may check out by giving a name and email.
	 */
	public function guest_checkout(): bool {
		return (bool) $this->options->get( self::SECTION, 'guest_checkout' );
	}

	/**
	 * Where new-order notices go: the setting, or the site's admin email.
	 */
	public function order_email(): string {
		$email = sanitize_email( (string) $this->options->get( self::SECTION, 'order_email' ) );
		return '' !== $email ? $email : (string) get_option( 'admin_email' );
	}

	/**
	 * Settings for the gateways and receipts.
	 *
	 * @return array{currency: string, tax_label: string, include: bool}
	 */
	public function summary(): array {
		return array(
			'currency'  => $this->currency(),
			'tax_label' => $this->tax_label(),
			'include'   => $this->prices_include_tax(),
		);
	}

	/**
	 * A course's prices in minor units, or null when the course is not sold here.
	 *
	 * @param int $course_id Course.
	 * @return array{regular: int, sale: int|null, price: int}|null
	 */
	public function course_price( int $course_id ): ?array {
		if ( PostTypes::COURSE !== get_post_type( $course_id ) ) {
			return null;
		}
		$settings = Meta::settings( $course_id );
		if ( 'paid' !== ( $settings['enrollment_mode'] ?? '' ) ) {
			return null;
		}
		$currency = $this->currency();
		$regular  = Money::parse( (string) ( $settings['price'] ?? '' ), $currency );
		$sale     = '' !== (string) ( $settings['sale_price'] ?? '' ) ? Money::parse( (string) $settings['sale_price'], $currency ) : null;
		if ( null !== $sale && $sale >= $regular ) {
			$sale = null;
		}
		$prices = array(
			'regular' => $regular,
			'sale'    => $sale,
			'price'   => $sale ?? $regular,
		);

		/**
		 * Filter a course's price in the store currency's minor unit.
		 *
		 * @since 0.5.0
		 * @param array{regular: int, sale: int|null, price: int} $prices    Prices.
		 * @param int                                             $course_id Course.
		 */
		$prices = (array) apply_filters( 'publms_course_prices', $prices, $course_id );
		return array(
			'regular' => max( 0, (int) ( $prices['regular'] ?? 0 ) ),
			'sale'    => isset( $prices['sale'] ) ? max( 0, (int) $prices['sale'] ) : null,
			'price'   => max( 0, (int) ( $prices['price'] ?? 0 ) ),
		);
	}

	/**
	 * A rate setting: a percentage between 0 and 100 with up to two decimals.
	 *
	 * @param string $value Raw.
	 */
	public static function clean_rate( string $value ): string {
		$value = trim( str_replace( array( '%', ',' ), array( '', '.' ), $value ) );
		if ( 1 !== preg_match( '/^\d{1,3}(?:\.\d{1,2})?\z/', $value ) || Money::basis_points( $value ) > 10000 ) {
			return '0';
		}
		return $value;
	}

	/**
	 * The per-country rates setting, with bad lines dropped.
	 *
	 * @param string $value Raw.
	 */
	public static function clean_rates( string $value ): string {
		$lines = array();
		foreach ( self::parse_rates( $value ) as $country => $bp ) {
			$lines[] = $country . ' ' . Money::decimal( $bp, 'USD' );
		}
		return implode( "\n", $lines );
	}

	/**
	 * Rates per country from lines like "DE 19" or "FR: 20%".
	 *
	 * @param string $value Setting.
	 * @return array<string, int> Basis points by country.
	 */
	public static function parse_rates( string $value ): array {
		$rates = array();
		foreach ( preg_split( '/\r\n|\r|\n/', $value ) ?: array() as $line ) {
			if ( 1 === preg_match( '/^\s*([A-Za-z]{2})\s*[:=,]?\s*(\d{1,3}(?:[.,]\d{1,2})?)\s*%?\s*$/', $line, $m ) ) {
				$rate = '0' === self::clean_rate( $m[2] ) && '0' !== trim( $m[2] ) ? null : Money::basis_points( self::clean_rate( $m[2] ) );
				if ( null !== $rate ) {
					$rates[ strtoupper( $m[1] ) ] = $rate;
				}
			}
		}
		return $rates;
	}
}
