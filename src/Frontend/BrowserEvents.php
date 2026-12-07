<?php
/**
 * Browser events for analytics tools.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Frontend;

use PublicLMS\Commerce\Money;
use PublicLMS\Commerce\Orders\Order;
use PublicLMS\Commerce\Orders\OrderRepository;
use PublicLMS\Core\Scripts;
use PublicLMS\Learning\EnrollmentRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Adoption plan I12. On the page after an enrollment or on a paid order's receipt, a small script
 * fires `publms:enrolled` or `publms:purchase` on `document`, and pushes the same to
 * `window.dataLayer` when the site already has one. The plugin loads no tracking code; sites that
 * use an analytics tool listen for these. Only ids, a value and a currency are passed.
 */
final class BrowserEvents {

	/**
	 * Constructor.
	 *
	 * @param EnrollmentRepository $enrollments Enrollments.
	 * @param OrderRepository      $orders      Orders.
	 */
	public function __construct(
		private readonly EnrollmentRepository $enrollments,
		private readonly OrderRepository $orders
	) {
	}

	/**
	 * Attach hooks.
	 */
	public function hooks(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ), 20 );
	}

	/**
	 * The events for this page, if any, and the script that fires them.
	 */
	public function enqueue(): void {
		$events = $this->events();
		if ( array() === $events || ! Scripts::enqueue( 'frontend/events' ) ) {
			return;
		}
		wp_add_inline_script( Scripts::handle( 'frontend/events' ), 'window.publmsEvents=' . (string) wp_json_encode( $events, JSON_HEX_TAG | JSON_HEX_AMP ) . ';', 'before' );
	}

	/**
	 * Events for the current request.
	 *
	 * @return list<array{id: string, name: string, detail: array<string, mixed>}>
	 */
	public function events(): array {
		$events = array();
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only; each event is checked against the database.
		$marker = isset( $_GET['publms_event'] ) ? sanitize_key( wp_unslash( (string) $_GET['publms_event'] ) ) : '';
		$course = isset( $_GET['publms_course'] ) ? absint( $_GET['publms_course'] ) : 0;
		$key    = isset( $_GET['order_received'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['order_received'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$user = get_current_user_id();
		if ( 'enrolled' === $marker && $course > 0 && $user > 0 ) {
			$enrollment = $this->enrollments->find( $user, $course );
			if ( null !== $enrollment ) {
				$events[] = array(
					'id'     => 'enrolled-' . $enrollment->id,
					'name'   => 'enrolled',
					'detail' => array(
						'course_id' => $course,
						'course'    => get_the_title( $course ),
					),
				);
			}
		}
		if ( '' !== $key ) {
			$order = $this->orders->find_by_key( $key );
			if ( null !== $order && Order::COMPLETED === $order->status ) {
				$events[] = array(
					'id'     => 'purchase-' . $order->id,
					'name'   => 'purchase',
					'detail' => array(
						'order'      => $order->number(),
						'value'      => (float) Money::decimal( $order->total, $order->currency ),
						'currency'   => $order->currency,
						'course_ids' => array_values( array_unique( array_filter( array_map( static fn( array $item ): int => (int) $item['course_id'], $this->orders->items( $order->id ) ) ) ) ),
					),
				);
			}
		}

		/**
		 * Filters the browser events of the current page (adoption plan I12). Return an empty list
		 * to send none.
		 *
		 * @since 1.0.0
		 * @param list<array{id: string, name: string, detail: array<string, mixed>}> $events Events.
		 */
		$events = (array) apply_filters( 'publms_browser_events', $events );
		return array_values( $events );
	}
}
