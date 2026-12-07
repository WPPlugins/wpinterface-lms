<?php
/**
 * Orders in privacy requests.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Commerce;

use PublicLMS\Commerce\Orders\OrderRepository;

defined( 'ABSPATH' ) || exit;

/**
 * WordPress's personal data export and erasure for orders. Erasing removes the name, email and
 * notes from a person's orders and keeps the amounts, which the store may need for its books;
 * the eraser says so in its messages.
 */
final class OrderPrivacy {

	/**
	 * Constructor.
	 *
	 * @param OrderRepository $orders Orders.
	 * @param Store           $store  Store.
	 */
	public function __construct(
		private readonly OrderRepository $orders,
		private readonly Store $store
	) {
	}

	/**
	 * Attach hooks.
	 */
	public function hooks(): void {
		add_filter(
			'wp_privacy_personal_data_exporters',
			function ( array $exporters ): array {
				$exporters['wpinterface-lms-orders'] = array(
					'exporter_friendly_name' => __( 'WPInterface LMS orders', 'wpinterface-lms' ),
					'callback'               => array( $this, 'export' ),
				);
				return $exporters;
			}
		);
		add_filter(
			'wp_privacy_personal_data_erasers',
			function ( array $erasers ): array {
				$erasers['wpinterface-lms-orders'] = array(
					'eraser_friendly_name' => __( 'WPInterface LMS orders', 'wpinterface-lms' ),
					'callback'             => array( $this, 'erase' ),
				);
				return $erasers;
			}
		);
	}

	/**
	 * Export a person's orders.
	 *
	 * @param string $email Email.
	 * @param int    $page  Page.
	 * @return array{data: list<array<string, mixed>>, done: bool}
	 */
	public function export( string $email, int $page = 1 ): array {
		unset( $page );
		$user = get_user_by( 'email', $email );
		$data = array();
		if ( false !== $user ) {
			foreach ( $this->orders->for_user( $user->ID, 500 ) as $order ) {
				$names  = array_map( static fn( array $i ): string => $i['name'], $this->orders->items( $order->id ) );
				$data[] = array(
					'group_id'    => 'publms-orders',
					'group_label' => __( 'Course orders', 'wpinterface-lms' ),
					'item_id'     => 'publms-order-' . $order->id,
					'data'        => array(
						array(
							'name'  => __( 'Order', 'wpinterface-lms' ),
							'value' => $order->number(),
						),
						array(
							'name'  => __( 'Date', 'wpinterface-lms' ),
							'value' => $order->created_at,
						),
						array(
							'name'  => __( 'Courses', 'wpinterface-lms' ),
							'value' => implode( ', ', $names ),
						),
						array(
							'name'  => __( 'Total', 'wpinterface-lms' ),
							'value' => $this->store->format( $order->total, $order->currency ),
						),
						array(
							'name'  => __( 'Status', 'wpinterface-lms' ),
							'value' => $order->status,
						),
						array(
							'name'  => __( 'Billing name', 'wpinterface-lms' ),
							'value' => $order->billing_name,
						),
						array(
							'name'  => __( 'Billing email', 'wpinterface-lms' ),
							'value' => $order->billing_email,
						),
					),
				);
			}//end foreach
		}//end if
		return array(
			'data' => $data,
			'done' => true,
		);
	}

	/**
	 * Remove a person's name and email from their orders.
	 *
	 * @param string $email Email.
	 * @param int    $page  Page.
	 * @return array{items_removed: bool, items_retained: bool, messages: list<string>, done: bool}
	 */
	public function erase( string $email, int $page = 1 ): array {
		unset( $page );
		$user    = get_user_by( 'email', $email );
		$changed = false === $user ? 0 : $this->orders->anonymise( $user->ID );
		return array(
			'items_removed'  => $changed > 0,
			'items_retained' => $changed > 0,
			'messages'       => $changed > 0 ? array( __( 'Names and email addresses were removed from course orders; amounts were kept for the store’s accounts.', 'wpinterface-lms' ) ) : array(),
			'done'           => true,
		);
	}
}
