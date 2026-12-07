<?php
/**
 * Easy Digital Downloads bridge.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Commerce\Bridges;

use PublicLMS\Learning\EnrollmentService;

defined( 'ABSPATH' ) || exit;

/**
 * Plan M2: a completed Easy Digital Downloads 3 order enrolls its customer in the courses its
 * downloads sell; a refunded or revoked order ends those enrollments. The course page shows the
 * download's price and a buy button that adds it to the cart and opens EDD's checkout.
 */
final class EddBridge {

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
		add_action( 'edd_complete_purchase', array( $this, 'paid' ) );
		add_action( 'edd_transition_order_status', array( $this, 'transition' ), 10, 3 );
		add_filter( 'publms_course_price', array( $this, 'price' ), 10, 2 );
		add_filter( 'publms_enroll_button_html', array( $this, 'button' ), 10, 3 );
	}

	/**
	 * Enroll or unenroll when an order changes status.
	 *
	 * @param string $old_status Old status.
	 * @param string $new_status New status.
	 * @param int    $order_id   Order.
	 */
	public function transition( $old_status, $new_status, $order_id ): void {
		unset( $old_status );
		if ( 'complete' === $new_status ) {
			$this->paid( (int) $order_id );
		} elseif ( in_array( $new_status, array( 'refunded', 'revoked' ), true ) ) {
			$this->links->unenroll( EnrollmentService::SOURCE_EDD, (int) $order_id );
		}
	}

	/**
	 * Enroll the customer of a completed order.
	 *
	 * @param int $order_id Order.
	 */
	public function paid( $order_id ): void {
		if ( ! function_exists( 'edd_get_order' ) || ! function_exists( 'edd_get_order_items' ) ) {
			return;
		}
		$order = edd_get_order( (int) $order_id );
		if ( ! is_object( $order ) || empty( $order->user_id ) ) {
			return;
		}
		$products = array();
		foreach ( (array) edd_get_order_items( array( 'order_id' => (int) $order_id ) ) as $item ) {
			if ( is_object( $item ) && isset( $item->product_id ) ) {
				$products[] = (int) $item->product_id;
			}
		}
		$this->links->enroll( (int) $order->user_id, $products, EnrollmentService::SOURCE_EDD, (int) $order_id );
	}

	/**
	 * The download's price on the course page.
	 *
	 * @param string $price     Price so far.
	 * @param int    $course_id Course.
	 */
	public function price( string $price, int $course_id ): string {
		$download = $this->download( $course_id );
		if ( $download <= 0 || ! function_exists( 'edd_get_download_price' ) ) {
			return $price;
		}
		$text = edd_currency_filter( edd_format_amount( edd_get_download_price( $download ) ) );
		return trim( html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES, 'UTF-8' ) );
	}

	/**
	 * A buy button for a course sold through Easy Digital Downloads.
	 *
	 * @param string               $html  Markup.
	 * @param string               $state State.
	 * @param array<string, mixed> $args  Card data.
	 */
	public function button( string $html, string $state, array $args ): string {
		$download = $this->download( (int) ( $args['course_id'] ?? 0 ) );
		if ( 'store' !== $state || $download <= 0 || ! function_exists( 'edd_get_checkout_uri' ) ) {
			return $html;
		}
		$url = add_query_arg(
			array(
				'edd_action'  => 'add_to_cart',
				'download_id' => $download,
			),
			edd_get_checkout_uri()
		);
		return sprintf(
			'<a class="publms-button publms-button--primary publms-button--wide" href="%1$s" rel="nofollow">%2$s</a>',
			esc_url( $url ),
			esc_html__( 'Buy now', 'wpinterface-lms' )
		);
	}

	/**
	 * The download of a course, when it is one.
	 *
	 * @param int $course_id Course.
	 */
	private function download( int $course_id ): int {
		$id = ProductLinks::product_of( $course_id );
		return $id > 0 && 'download' === get_post_type( $id ) ? $id : 0;
	}
}
