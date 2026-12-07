<?php
/**
 * What an order line can sell.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Commerce;

use PublicLMS\Content\PostTypes;

defined( 'ABSPATH' ) || exit;

/**
 * ADR 0004, decision 1: an order line sells a product named by a reference "type:id". The free
 * edition sells courses ("course:12", or a bare course id); Pro adds bundles and plans through
 * the publms_product filter.
 *
 * @phpstan-type Product array{ref: string, type: string, id: int, name: string, price: int, regular: int, url: string, image: int, courses: list<int>, qty: int}
 */
final class Products {

	public const COURSE = 'course';

	/**
	 * Constructor.
	 *
	 * @param Store $store Store.
	 */
	public function __construct( private readonly Store $store ) {
	}

	/**
	 * A reference's type, id and quantity, or null. A bare number is a course; "type:id:qty"
	 * asks for a quantity (Pro: seats for a team), which only products that accept one take.
	 *
	 * @param int|string $ref Reference.
	 * @return array{type: string, id: int, qty: int}|null
	 */
	public static function parse( $ref ): ?array {
		if ( is_int( $ref ) || ctype_digit( (string) $ref ) ) {
			return (int) $ref > 0 ? array(
				'type' => self::COURSE,
				'id'   => (int) $ref,
				'qty'  => 1,
			) : null;
		}
		if ( 1 !== preg_match( '/^([a-z_]{1,20}):(\d{1,20})(?::(\d{1,5}))?\z/', (string) $ref, $match ) || (int) $match[2] <= 0 ) {
			return null;
		}
		$qty = isset( $match[3] ) ? (int) $match[3] : 1;
		return $qty < 1 ? null : array(
			'type' => $match[1],
			'id'   => (int) $match[2],
			'qty'  => $qty,
		);
	}

	/**
	 * A normalised reference.
	 *
	 * @param string $type Type.
	 * @param int    $id   Id.
	 * @param int    $qty  Quantity (1 is left out).
	 */
	public static function ref( string $type, int $id, int $qty = 1 ): string {
		return $type . ':' . $id . ( $qty > 1 ? ':' . $qty : '' );
	}

	/**
	 * A product for sale now, or null.
	 *
	 * @param int|string $ref Reference.
	 * @return array<string, mixed>|null Product: ref, type, id, name, price and regular (minor units, for the whole quantity), url, image (attachment id), courses (what it gives), qty.
	 */
	public function get( $ref ): ?array {
		$parsed = self::parse( $ref );
		if ( null === $parsed ) {
			return null;
		}
		if ( self::COURSE === $parsed['type'] ) {
			if ( $parsed['qty'] > 1 ) {
				return null;
			}
			$id    = $parsed['id'];
			$price = $this->store->course_price( $id );
			if ( null === $price || 'publish' !== get_post_status( $id ) || PostTypes::COURSE !== get_post_type( $id ) ) {
				return null;
			}
			return array(
				'ref'     => self::ref( self::COURSE, $id ),
				'type'    => self::COURSE,
				'id'      => $id,
				'name'    => get_the_title( $id ),
				'price'   => $price['price'],
				'regular' => $price['regular'],
				'url'     => (string) get_permalink( $id ),
				'image'   => (int) get_post_thumbnail_id( $id ),
				'courses' => array( $id ),
				'qty'     => 1,
			);
		}//end if

		/**
		 * Filters a product that is not a course (Pro: bundles and plans). Return null when the
		 * reference names nothing for sale.
		 *
		 * @since 0.7.0
		 * @param array<string, mixed>|null $product Product, or null. A product that takes a
		 *                                          quantity sets 'qty' and prices the whole.
		 * @param string                    $type    Type.
		 * @param int                       $id      Id.
		 * @param int                       $qty     Quantity asked for.
		 */
		$product = apply_filters( 'publms_product', null, $parsed['type'], $parsed['id'], $parsed['qty'] );
		if ( ! is_array( $product ) || ! isset( $product['name'], $product['price'] ) ) {
			return null;
		}
		$qty = max( 1, (int) ( $product['qty'] ?? 1 ) );
		if ( $qty !== $parsed['qty'] ) {
			return null;
		}
		return array(
			'ref'     => self::ref( $parsed['type'], $parsed['id'], $qty ),
			'type'    => $parsed['type'],
			'id'      => $parsed['id'],
			'name'    => (string) $product['name'],
			'price'   => (int) $product['price'],
			'regular' => (int) ( $product['regular'] ?? $product['price'] ),
			'url'     => (string) ( $product['url'] ?? '' ),
			'image'   => (int) ( $product['image'] ?? 0 ),
			'courses' => array_values( array_map( 'intval', (array) ( $product['courses'] ?? array() ) ) ),
			'qty'     => $qty,
		);
	}

	/**
	 * Where a sold line's product lives, for receipts and emails ('' when it is gone).
	 *
	 * @param string $type Type.
	 * @param int    $id   Id.
	 */
	public static function url( string $type, int $id ): string {
		if ( self::COURSE === $type ) {
			return $id > 0 ? (string) get_permalink( $id ) : '';
		}

		/**
		 * Filters where a sold product that is not a course lives (Pro: a bundle's page, a
		 * plan's place in My Learning). '' shows no link.
		 *
		 * @since 0.7.0
		 * @param string $url  URL.
		 * @param string $type Type.
		 * @param int    $id   Id.
		 */
		return (string) apply_filters( 'publms_product_url', '', $type, $id );
	}
}
