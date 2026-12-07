<?php
/**
 * The cart.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Commerce;

defined( 'ABSPATH' ) || exit;

/**
 * Course ids and a coupon code, nothing else (ADR 0001, decision 3): prices are worked out again
 * at every step, so changing the cart can never change a price. A signed-in buyer's cart lives in
 * their user meta; a visitor's in a cookie signed with the site's salt. Signing in moves the
 * visitor's cart into the account.
 */
final class Cart {

	public const META   = '_publms_cart';
	public const COOKIE = 'publms_cart';
	public const MAX    = 50;

	/**
	 * The cart read during this request.
	 *
	 * @var array{courses: list<int>, items: list<string>, coupon: string}|null
	 */
	private ?array $state = null;

	/**
	 * Attach hooks.
	 */
	public function hooks(): void {
		add_action( 'wp_login', array( $this, 'merge_on_login' ), 10, 2 );
	}

	/**
	 * Course ids in the cart.
	 *
	 * @return list<int>
	 */
	public function courses(): array {
		return $this->read()['courses'];
	}

	/**
	 * Products in the cart that are not courses, as references "type:id".
	 *
	 * @return list<string>
	 */
	public function items(): array {
		return $this->read()['items'];
	}

	/**
	 * Everything in the cart as product references: courses first, then other products.
	 *
	 * @return list<string>
	 */
	public function refs(): array {
		$state = $this->read();
		return array_merge( array_map( static fn( int $id ): string => Products::ref( Products::COURSE, $id ), $state['courses'] ), $state['items'] );
	}

	/**
	 * Add a product that is not a course (ADR 0004).
	 *
	 * @param string $ref Reference "type:id".
	 */
	public function add_item( string $ref ): void {
		$parsed = Products::parse( $ref );
		if ( null === $parsed ) {
			return;
		}
		if ( Products::COURSE === $parsed['type'] ) {
			$this->add( $parsed['id'] );
			return;
		}
		$state = $this->read();
		$ref   = Products::ref( $parsed['type'], $parsed['id'], $parsed['qty'] );
		// The same product with another quantity replaces it.
		$state['items'] = array_values( array_filter( $state['items'], static fn( string $old ): bool => ! str_starts_with( $old . ':', $parsed['type'] . ':' . $parsed['id'] . ':' ) ) );
		if ( ! in_array( $ref, $state['items'], true ) && count( $state['courses'] ) + count( $state['items'] ) < self::MAX ) {
			$state['items'][] = $ref;
			$this->write( $state );
		}
	}

	/**
	 * Remove a product by reference.
	 *
	 * @param string $ref Reference.
	 */
	public function remove_item( string $ref ): void {
		$parsed = Products::parse( $ref );
		if ( null === $parsed ) {
			return;
		}
		if ( Products::COURSE === $parsed['type'] ) {
			$this->remove( $parsed['id'] );
			return;
		}
		$state          = $this->read();
		$state['items'] = array_values( array_diff( $state['items'], array( Products::ref( $parsed['type'], $parsed['id'], $parsed['qty'] ) ) ) );
		$this->write( $state );
	}

	/**
	 * Whether a product is in the cart.
	 *
	 * @param string $ref Reference.
	 */
	public function has_item( string $ref ): bool {
		$parsed = Products::parse( $ref );
		if ( null === $parsed ) {
			return false;
		}
		return Products::COURSE === $parsed['type'] ? $this->has( $parsed['id'] ) : in_array( Products::ref( $parsed['type'], $parsed['id'], $parsed['qty'] ), $this->read()['items'], true );
	}

	/**
	 * The coupon code entered, or ''.
	 */
	public function coupon(): string {
		return $this->read()['coupon'];
	}

	/**
	 * Whether a course is in the cart.
	 *
	 * @param int $course_id Course.
	 */
	public function has( int $course_id ): bool {
		return in_array( $course_id, $this->courses(), true );
	}

	/**
	 * Add a course.
	 *
	 * @param int $course_id Course.
	 */
	public function add( int $course_id ): void {
		$state = $this->read();
		if ( $course_id > 0 && ! in_array( $course_id, $state['courses'], true ) && count( $state['courses'] ) < self::MAX ) {
			$state['courses'][] = $course_id;
			$this->write( $state );
		}
	}

	/**
	 * Remove a course.
	 *
	 * @param int $course_id Course.
	 */
	public function remove( int $course_id ): void {
		$state            = $this->read();
		$state['courses'] = array_values( array_diff( $state['courses'], array( $course_id ) ) );
		$this->write( $state );
	}

	/**
	 * Set or clear the coupon code.
	 *
	 * @param string $code Code ('' to clear).
	 */
	public function set_coupon( string $code ): void {
		$state           = $this->read();
		$state['coupon'] = $code;
		$this->write( $state );
	}

	/**
	 * Empty the cart.
	 */
	public function clear(): void {
		$this->write(
			array(
				'courses' => array(),
				'items'   => array(),
				'coupon'  => '',
			)
		);
	}

	/**
	 * Move a visitor's cart into the account they signed in to.
	 *
	 * @param string   $login Login.
	 * @param \WP_User $user  User.
	 */
	public function merge_on_login( string $login, \WP_User $user ): void {
		unset( $login );
		$guest = self::from_cookie();
		if ( null === $guest || ( array() === $guest['courses'] && array() === $guest['items'] ) ) {
			return;
		}
		$saved = self::clean( get_user_meta( $user->ID, self::META, true ) );
		update_user_meta(
			$user->ID,
			self::META,
			array(
				'courses' => array_slice( array_values( array_unique( array_merge( $saved['courses'], $guest['courses'] ) ) ), 0, self::MAX ),
				'items'   => array_slice( array_values( array_unique( array_merge( $saved['items'], $guest['items'] ) ) ), 0, self::MAX ),
				'coupon'  => '' !== $guest['coupon'] ? $guest['coupon'] : $saved['coupon'],
			)
		);
		self::send_cookie( '' );
		$this->state = null;
	}

	/**
	 * The cart of this request.
	 *
	 * @return array{courses: list<int>, items: list<string>, coupon: string}
	 */
	private function read(): array {
		if ( null !== $this->state ) {
			return $this->state;
		}
		$user        = get_current_user_id();
		$this->state = $user > 0
			? self::clean( get_user_meta( $user, self::META, true ) )
			: ( self::from_cookie() ?? self::clean( null ) );
		return $this->state;
	}

	/**
	 * Save the cart.
	 *
	 * @param array{courses: list<int>, items: list<string>, coupon: string} $state Cart.
	 */
	private function write( array $state ): void {
		$this->state = $state;
		$user        = get_current_user_id();
		if ( $user > 0 ) {
			if ( array() === $state['courses'] && array() === $state['items'] && '' === $state['coupon'] ) {
				delete_user_meta( $user, self::META );
			} else {
				update_user_meta( $user, self::META, $state );
			}
			return;
		}
		$empty = array() === $state['courses'] && array() === $state['items'] && '' === $state['coupon'];
		self::send_cookie( $empty ? '' : self::encode( $state ) );
	}

	/**
	 * A cart from anything stored.
	 *
	 * @param mixed $raw Stored value.
	 * @return array{courses: list<int>, items: list<string>, coupon: string}
	 */
	private static function clean( $raw ): array {
		$raw     = is_array( $raw ) ? $raw : array();
		$courses = array_values( array_unique( array_filter( array_map( 'intval', (array) ( $raw['courses'] ?? array() ) ) ) ) );
		$items   = array();
		foreach ( (array) ( $raw['items'] ?? array() ) as $ref ) {
			$parsed = Products::parse( is_scalar( $ref ) ? (string) $ref : '' );
			if ( null !== $parsed && Products::COURSE !== $parsed['type'] ) {
				$items[] = Products::ref( $parsed['type'], $parsed['id'], $parsed['qty'] );
			}
		}
		return array(
			'courses' => array_slice( $courses, 0, self::MAX ),
			'items'   => array_slice( array_values( array_unique( $items ) ), 0, self::MAX ),
			'coupon'  => substr( (string) preg_replace( '/[^A-Z0-9_-]/', '', strtoupper( (string) ( $raw['coupon'] ?? '' ) ) ), 0, 50 ),
		);
	}

	/**
	 * The visitor's cart from its cookie, or null when missing or tampered with.
	 *
	 * @return array{courses: list<int>, items: list<string>, coupon: string}|null
	 */
	private static function from_cookie(): ?array {
		if ( ! isset( $_COOKIE[ self::COOKIE ] ) ) {
			return null;
		}
		$raw   = sanitize_text_field( wp_unslash( (string) $_COOKIE[ self::COOKIE ] ) );
		$parts = explode( '.', $raw );
		if ( 2 !== count( $parts ) || ! hash_equals( self::sign( $parts[0] ), $parts[1] ) ) {
			return null;
		}
		$json = base64_decode( strtr( $parts[0], '-_', '+/' ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Cookie encoding, signed.
		return false === $json ? null : self::clean( json_decode( $json, true ) );
	}

	/**
	 * The cookie value of a cart.
	 *
	 * @param array{courses: list<int>, items: list<string>, coupon: string} $state Cart.
	 */
	public static function encode( array $state ): string {
		$payload = rtrim( strtr( base64_encode( (string) wp_json_encode( $state ) ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Cookie encoding, signed.
		return $payload . '.' . self::sign( $payload );
	}

	/**
	 * The signature of a cookie payload.
	 *
	 * @param string $payload Payload.
	 */
	private static function sign( string $payload ): string {
		return hash_hmac( 'sha256', $payload, wp_salt( 'auth' ) . '|publms_cart' );
	}

	/**
	 * Set or delete the cookie, for this request too.
	 *
	 * @param string $value Value ('' deletes).
	 */
	private static function send_cookie( string $value ): void {
		if ( '' === $value ) {
			unset( $_COOKIE[ self::COOKIE ] );
		} else {
			$_COOKIE[ self::COOKIE ] = $value;
		}
		if ( headers_sent() ) {
			return;
		}
		setcookie(
			self::COOKIE,
			$value,
			array(
				'expires'  => '' === $value ? time() - YEAR_IN_SECONDS : time() + 30 * DAY_IN_SECONDS,
				'path'     => (string) COOKIEPATH,
				'domain'   => (string) COOKIE_DOMAIN,
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
	}
}
