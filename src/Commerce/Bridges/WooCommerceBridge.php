<?php
/**
 * WooCommerce bridge.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Commerce\Bridges;

use PublicLMS\Learning\EnrollmentService;

defined( 'ABSPATH' ) || exit;

/**
 * Plan M1: a paid (processing) or completed WooCommerce order enrolls its customer in the courses
 * its products sell; a refunded or cancelled order ends those enrollments. Orders are read through
 * wc_get_order(), so it works with order storage (HPOS) on and off. The course page shows the
 * product's price and a buy button that adds it to the cart and opens WooCommerce's checkout.
 */
final class WooCommerceBridge {

	/**
	 * Constructor.
	 *
	 * @param ProductLinks $links Course links.
	 */
	public function __construct( private readonly ProductLinks $links ) {
	}

	/**
	 * Attach hooks.
	 */
	public function hooks(): void {
		add_action( 'woocommerce_order_status_processing', array( $this, 'paid' ) );
		add_action( 'woocommerce_order_status_completed', array( $this, 'paid' ) );
		add_action( 'woocommerce_order_status_refunded', array( $this, 'reversed' ) );
		add_action( 'woocommerce_order_status_cancelled', array( $this, 'reversed' ) );
		add_filter( 'publms_course_price', array( $this, 'price' ), 10, 2 );
		add_filter( 'publms_enroll_button_html', array( $this, 'button' ), 10, 3 );
	}

	/**
	 * Enroll the customer of a paid order.
	 *
	 * @param int $order_id Order.
	 */
	public function paid( $order_id ): void {
		$order = wc_get_order( (int) $order_id );
		if ( ! $order instanceof \WC_Order ) {
			return;
		}
		$products = array();
		foreach ( $order->get_items() as $item ) {
			if ( $item instanceof \WC_Order_Item_Product ) {
				$products[] = (int) $item->get_product_id();
			}
		}
		if ( array() === array_filter( array_map( array( $this->links, 'courses_for' ), $products ) ) ) {
			return;
		}
		$user = (int) $order->get_customer_id();
		if ( $user <= 0 ) {
			$order->add_order_note( __( 'WPInterface LMS: this order includes courses but was placed without an account, so nobody could be enrolled. Turn on account creation at checkout, or enroll the buyer from LMS → Enrollments.', 'wpinterface-lms' ) );
			return;
		}
		$problems = $this->links->enroll( $user, $products, EnrollmentService::SOURCE_WOO, (int) $order->get_id() );
		if ( array() !== $problems ) {
			/* translators: %s: list of problems. */
			$order->add_order_note( sprintf( __( 'WPInterface LMS could not enroll the buyer in: %s', 'wpinterface-lms' ), implode( '; ', $problems ) ) );
		}
	}

	/**
	 * End the enrollments of a refunded or cancelled order.
	 *
	 * @param int $order_id Order.
	 */
	public function reversed( $order_id ): void {
		$count = $this->links->unenroll( EnrollmentService::SOURCE_WOO, (int) $order_id );
		$order = wc_get_order( (int) $order_id );
		if ( $count > 0 && $order instanceof \WC_Order ) {
			/* translators: %d: number of enrollments. */
			$order->add_order_note( sprintf( _n( 'WPInterface LMS ended %d course enrollment.', 'WPInterface LMS ended %d course enrollments.', $count, 'wpinterface-lms' ), $count ) );
		}
	}

	/**
	 * The product's price on the course page.
	 *
	 * @param string $price     Price so far.
	 * @param int    $course_id Course.
	 */
	public function price( string $price, int $course_id ): string {
		$product = $this->product( $course_id );
		if ( null === $product ) {
			return $price;
		}
		return trim( html_entity_decode( wp_strip_all_tags( (string) $product->get_price_html() ), ENT_QUOTES, 'UTF-8' ) );
	}

	/**
	 * A buy button for a course sold through WooCommerce.
	 *
	 * @param string               $html  Markup.
	 * @param string               $state State.
	 * @param array<string, mixed> $args  Card data.
	 */
	public function button( string $html, string $state, array $args ): string {
		if ( 'store' !== $state ) {
			return $html;
		}
		$product = $this->product( (int) ( $args['course_id'] ?? 0 ) );
		if ( null === $product || ! $product->is_purchasable() ) {
			return $html;
		}
		$url = add_query_arg( 'add-to-cart', $product->get_id(), wc_get_checkout_url() );
		return sprintf(
			'<a class="publms-button publms-button--primary publms-button--wide" href="%1$s" rel="nofollow">%2$s</a>',
			esc_url( $url ),
			esc_html__( 'Buy now', 'wpinterface-lms' )
		);
	}

	/**
	 * The WooCommerce product of a course.
	 *
	 * @param int $course_id Course.
	 */
	private function product( int $course_id ): ?\WC_Product {
		$id = ProductLinks::product_of( $course_id );
		if ( $id <= 0 || ! function_exists( 'wc_get_product' ) ) {
			return null;
		}
		$product = wc_get_product( $id );
		return $product instanceof \WC_Product ? $product : null;
	}
}
