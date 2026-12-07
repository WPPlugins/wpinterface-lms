<?php
/**
 * Coupon rules.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Commerce\Coupons;

use PublicLMS\Commerce\Money;
use PublicLMS\Commerce\Store;
use PublicLMS\Content\PostTypes;

defined( 'ABSPATH' ) || exit;

/**
 * Plan M4: whether a code works for a cart, and cleaning what managers type into the coupon
 * form. Guessing is slowed down: ten wrong codes in ten minutes from one visitor locks the form
 * for the rest of that time.
 */
final class CouponService {

	public const MAX_FAILURES = 10;

	/**
	 * Constructor.
	 *
	 * @param CouponRepository $coupons Coupons.
	 * @param Store            $store   Store settings.
	 */
	public function __construct(
		private readonly CouponRepository $coupons,
		private readonly Store $store
	) {
	}

	/**
	 * The coupon for a code if it can be used on a cart.
	 *
	 * @param string    $code       Code.
	 * @param list<int> $course_ids Courses in the cart.
	 * @param int       $subtotal   Cart subtotal.
	 * @param int       $user_id    Customer (0 when not known yet).
	 * @return Coupon|\WP_Error
	 */
	public function validate( string $code, array $course_ids, int $subtotal, int $user_id ) {
		$invalid = new \WP_Error( 'publms_coupon_invalid', __( 'That coupon code is not valid.', 'wpinterface-lms' ), array( 'status' => 400 ) );
		$coupon  = $this->coupons->find( $code );
		if ( null === $coupon || Coupon::ACTIVE !== $coupon->status ) {
			return $invalid;
		}
		$now = current_time( 'mysql', true );
		if ( null !== $coupon->starts_at && $now < $coupon->starts_at ) {
			return $invalid;
		}
		if ( null !== $coupon->expires_at && $now > $coupon->expires_at ) {
			return new \WP_Error( 'publms_coupon_expired', __( 'That coupon has expired.', 'wpinterface-lms' ), array( 'status' => 400 ) );
		}
		if ( $coupon->usage_limit > 0 && $coupon->used >= $coupon->usage_limit ) {
			return new \WP_Error( 'publms_coupon_used_up', __( 'That coupon has been used up.', 'wpinterface-lms' ), array( 'status' => 400 ) );
		}
		if ( $user_id > 0 && $coupon->per_user_limit > 0 && $this->coupons->uses_by( $coupon, $user_id ) >= $coupon->per_user_limit ) {
			return new \WP_Error( 'publms_coupon_used', __( 'You have already used that coupon.', 'wpinterface-lms' ), array( 'status' => 400 ) );
		}
		if ( $coupon->min_subtotal > 0 && $subtotal < $coupon->min_subtotal ) {
			return new \WP_Error(
				'publms_coupon_minimum',
				/* translators: %s: amount. */
				sprintf( __( 'That coupon needs an order of at least %s.', 'wpinterface-lms' ), $this->store->format( $coupon->min_subtotal ) ),
				array( 'status' => 400 )
			);
		}
		$applies = array_filter( $course_ids, array( $coupon, 'applies_to' ) );
		if ( array() === $applies ) {
			return new \WP_Error( 'publms_coupon_courses', __( 'That coupon does not apply to the courses in your cart.', 'wpinterface-lms' ), array( 'status' => 400 ) );
		}
		return $coupon;
	}

	/**
	 * Whether this visitor has guessed too many codes lately.
	 */
	public function locked(): bool {
		return (int) get_transient( self::throttle_key() ) >= self::MAX_FAILURES;
	}

	/**
	 * Count a wrong code.
	 */
	public function failed(): void {
		$key = self::throttle_key();
		set_transient( $key, (int) get_transient( $key ) + 1, 10 * MINUTE_IN_SECONDS );
	}

	/**
	 * Throttle key: the user, or a hash of the visitor's address.
	 */
	private static function throttle_key(): string {
		$user = get_current_user_id();
		$ip   = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['REMOTE_ADDR'] ) ) : '';
		return 'publms_coupon_tries_' . ( $user > 0 ? 'u' . $user : md5( $ip . wp_salt( 'nonce' ) ) );
	}

	/**
	 * Clean coupon fields from the admin form.
	 *
	 * @param array<string, mixed> $input  Raw fields: code, type, amount (a percentage or a
	 *                                     decimal amount), course_ids, min_subtotal, usage_limit,
	 *                                     per_user_limit, starts_at and expires_at (Y-m-d, site
	 *                                     time), status.
	 * @param Coupon|null          $before The coupon being edited.
	 * @return array<string, mixed>|\WP_Error Columns.
	 */
	public function clean( array $input, ?Coupon $before = null ) {
		$currency = $this->store->currency();
		$code     = Coupon::normalise( (string) ( $input['code'] ?? ( $before->code ?? '' ) ) );
		if ( '' === $code ) {
			return new \WP_Error( 'publms_coupon_code', __( 'Give the coupon a code: letters, digits, dashes or underscores.', 'wpinterface-lms' ), array( 'status' => 400 ) );
		}
		$type = (string) ( $input['type'] ?? ( $before->type ?? Coupon::PERCENT ) );
		$type = Coupon::FIXED === $type ? Coupon::FIXED : Coupon::PERCENT;
		if ( array_key_exists( 'amount', $input ) ) {
			$amount = Coupon::PERCENT === $type ? Money::basis_points( (string) $input['amount'] ) : Money::parse( (string) $input['amount'], $currency );
		} else {
			$amount = $before->amount ?? 0;
		}
		if ( $amount <= 0 || ( Coupon::PERCENT === $type && $amount > 10000 ) ) {
			return new \WP_Error( 'publms_coupon_amount', __( 'Enter a discount: a percentage up to 100, or an amount above zero.', 'wpinterface-lms' ), array( 'status' => 400 ) );
		}
		$courses = array_key_exists( 'course_ids', $input ) ? array_map( 'intval', (array) $input['course_ids'] ) : ( $before->course_ids ?? array() );
		$courses = array_values( array_filter( array_unique( $courses ), static fn( int $id ): bool => PostTypes::COURSE === get_post_type( $id ) ) );
		$dates   = array();
		foreach ( array( 'starts_at', 'expires_at' ) as $key ) {
			if ( ! array_key_exists( $key, $input ) ) {
				$dates[ $key ] = null === $before ? null : $before->{$key};
				continue;
			}
			$dates[ $key ] = self::gmt_date( (string) $input[ $key ], 'expires_at' === $key );
		}
		if ( null !== $dates['starts_at'] && null !== $dates['expires_at'] && $dates['expires_at'] < $dates['starts_at'] ) {
			return new \WP_Error( 'publms_coupon_dates', __( 'The coupon ends before it starts.', 'wpinterface-lms' ), array( 'status' => 400 ) );
		}
		$int = static fn( string $key, int $fallback ): int => array_key_exists( $key, $input ) ? max( 0, (int) $input[ $key ] ) : $fallback;
		return array(
			'code'           => $code,
			'type'           => $type,
			'amount'         => $amount,
			'course_ids'     => implode( ',', $courses ),
			'min_subtotal'   => array_key_exists( 'min_subtotal', $input ) ? Money::parse( (string) $input['min_subtotal'], $currency ) : ( $before->min_subtotal ?? 0 ),
			'usage_limit'    => $int( 'usage_limit', $before->usage_limit ?? 0 ),
			'per_user_limit' => $int( 'per_user_limit', $before->per_user_limit ?? 0 ),
			'starts_at'      => $dates['starts_at'],
			'expires_at'     => $dates['expires_at'],
			'status'         => Coupon::DISABLED === ( $input['status'] ?? ( $before->status ?? Coupon::ACTIVE ) ) ? Coupon::DISABLED : Coupon::ACTIVE,
		);
	}

	/**
	 * A coupon for the REST API.
	 *
	 * @param Coupon $coupon Coupon.
	 * @return array<string, mixed>
	 */
	public function to_array( Coupon $coupon ): array {
		$currency = $this->store->currency();
		return array(
			'id'             => $coupon->id,
			'code'           => $coupon->code,
			'type'           => $coupon->type,
			'amount'         => Coupon::PERCENT === $coupon->type ? Money::decimal( $coupon->amount, 'USD' ) : Money::decimal( $coupon->amount, $currency ),
			'amount_label'   => Coupon::PERCENT === $coupon->type ? rtrim( rtrim( Money::decimal( $coupon->amount, 'USD' ), '0' ), '.' ) . '%' : $this->store->format( $coupon->amount ),
			'course_ids'     => $coupon->course_ids,
			'courses'        => array_map( static fn( int $id ): string => get_the_title( $id ), $coupon->course_ids ),
			'min_subtotal'   => $coupon->min_subtotal > 0 ? Money::decimal( $coupon->min_subtotal, $currency ) : '',
			'usage_limit'    => $coupon->usage_limit,
			'per_user_limit' => $coupon->per_user_limit,
			'used'           => $coupon->used,
			'starts_at'      => null === $coupon->starts_at ? '' : get_date_from_gmt( $coupon->starts_at, 'Y-m-d' ),
			'expires_at'     => null === $coupon->expires_at ? '' : get_date_from_gmt( $coupon->expires_at, 'Y-m-d' ),
			'status'         => $coupon->status,
		);
	}

	/**
	 * A site-time date (Y-m-d) as a GMT datetime: the start of the day, or its end.
	 *
	 * @param string $date Date.
	 * @param bool   $end  End of the day.
	 */
	private static function gmt_date( string $date, bool $end ): ?string {
		$date = trim( $date );
		if ( 1 !== preg_match( '/^\d{4}-\d{2}-\d{2}\z/', $date ) ) {
			return null;
		}
		return get_gmt_from_date( $date . ( $end ? ' 23:59:59' : ' 00:00:00' ) );
	}
}
