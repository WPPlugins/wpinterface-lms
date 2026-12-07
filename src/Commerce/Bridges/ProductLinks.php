<?php
/**
 * Courses linked to store products.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Commerce\Bridges;

use PublicLMS\Content\Meta;
use PublicLMS\Content\PostTypes;
use PublicLMS\Learning\EnrollmentService;

defined( 'ABSPATH' ) || exit;

/**
 * Plan M1 and M2: a course sold "in the store" names its WooCommerce product or Easy Digital
 * Downloads download in its settings (product_id). The id is copied to its own meta key so a
 * product's courses are one indexed query away, and both bridges share the enroll and unenroll
 * steps here.
 */
final class ProductLinks {

	public const META = '_publms_product_id';

	/**
	 * Constructor.
	 *
	 * @param EnrollmentService $enrollment Enrollment.
	 */
	public function __construct( private readonly EnrollmentService $enrollment ) {
	}

	/**
	 * Attach hooks.
	 */
	public function hooks(): void {
		add_action( 'added_post_meta', array( $this, 'mirror' ), 10, 4 );
		add_action( 'updated_post_meta', array( $this, 'mirror' ), 10, 4 );
	}

	/**
	 * Copy a course's product id when its settings are saved.
	 *
	 * @param int    $meta_id   Meta id.
	 * @param int    $object_id Post.
	 * @param string $meta_key  Key.
	 * @param mixed  $value     Value.
	 */
	public function mirror( $meta_id, $object_id, $meta_key, $value ): void {
		unset( $meta_id );
		if ( Meta::COURSE_SETTINGS !== $meta_key || PostTypes::COURSE !== get_post_type( (int) $object_id ) ) {
			return;
		}
		$settings = is_array( $value ) ? $value : array();
		$product  = 'store' === ( $settings['enrollment_mode'] ?? '' ) ? (int) ( $settings['product_id'] ?? 0 ) : 0;
		if ( $product > 0 ) {
			update_post_meta( (int) $object_id, self::META, $product );
		} else {
			delete_post_meta( (int) $object_id, self::META );
		}
	}

	/**
	 * The product that sells a course, or 0.
	 *
	 * @param int $course_id Course.
	 */
	public static function product_of( int $course_id ): int {
		$settings = Meta::settings( $course_id );
		return 'store' === ( $settings['enrollment_mode'] ?? '' ) ? (int) ( $settings['product_id'] ?? 0 ) : 0;
	}

	/**
	 * Courses a product sells.
	 *
	 * @param int $product_id Product.
	 * @return list<int>
	 */
	public function courses_for( int $product_id ): array {
		if ( $product_id <= 0 ) {
			return array();
		}
		$ids = get_posts(
			array(
				'post_type'      => PostTypes::COURSE,
				'post_status'    => array( 'publish', 'private', 'draft', 'pending', 'future' ),
				'fields'         => 'ids',
				'posts_per_page' => 50,
				'no_found_rows'  => true,
				'meta_key'       => self::META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Indexed key, small result.
				'meta_value'     => (string) $product_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- As above.
			)
		);
		return array_map( 'intval', $ids );
	}

	/**
	 * Enroll a buyer in the courses of some products.
	 *
	 * @param int       $user_id  Buyer.
	 * @param list<int> $products Products bought.
	 * @param string    $source   woocommerce or edd.
	 * @param int       $order_id Store order.
	 * @return list<string> Problems, for an order note.
	 */
	public function enroll( int $user_id, array $products, string $source, int $order_id ): array {
		$problems = array();
		foreach ( array_unique( $products ) as $product ) {
			foreach ( $this->courses_for( (int) $product ) as $course ) {
				$result = $this->enrollment->enroll( $user_id, $course, $source, $order_id );
				if ( is_wp_error( $result ) ) {
					$problems[] = get_the_title( $course ) . ': ' . $result->get_error_message();
				}
			}
		}
		return $problems;
	}

	/**
	 * End the enrollments a store order gave.
	 *
	 * @param string $source   woocommerce or edd.
	 * @param int    $order_id Store order.
	 */
	public function unenroll( string $source, int $order_id ): int {
		return $this->enrollment->cancel_source( $source, $order_id, 'refund' );
	}
}
