<?php
/**
 * Order storage.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Commerce\Orders;

use PublicLMS\Core\Install\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * The orders, order_items and transactions tables.
 */
final class OrderRepository {

	/**
	 * Insert an order and its items.
	 *
	 * @param array<string, mixed>       $fields Order columns.
	 * @param list<array<string, mixed>> $items  Item columns (course_id, item_type, object_id, name, price, discount, tax, total).
	 */
	public function insert( array $fields, array $items ): ?Order {
		global $wpdb;
		$now                  = current_time( 'mysql', true );
		$fields['order_key']  = 'publms_' . wp_generate_password( 32, false, false );
		$fields['created_at'] = $now;
		$fields['updated_at'] = $now;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Custom tables.
		if ( false === $wpdb->insert( Schema::table( 'orders' ), $fields ) ) {
			return null;
		}
		$id = (int) $wpdb->insert_id;
		foreach ( $items as $item ) {
			$wpdb->insert( Schema::table( 'order_items' ), array( 'order_id' => $id ) + $item );
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
		return $this->get( $id );
	}

	/**
	 * An order by id.
	 *
	 * @param int $id Id.
	 */
	public function get( int $id ): ?Order {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Schema::table( 'orders' ), $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
		return is_array( $row ) ? Order::from_row( $row ) : null;
	}

	/**
	 * An order by its key.
	 *
	 * @param string $key Key.
	 */
	public function find_by_key( string $key ): ?Order {
		global $wpdb;
		if ( 1 !== preg_match( '/^publms_[A-Za-z0-9]{32}\z/', $key ) ) {
			return null;
		}
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE order_key = %s', Schema::table( 'orders' ), $key ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table; unique key.
		return is_array( $row ) ? Order::from_row( $row ) : null;
	}

	/**
	 * The order a charge belongs to.
	 *
	 * @param string $gateway Gateway.
	 * @param string $ref     Charge reference.
	 */
	public function find_by_charge( string $gateway, string $ref ): ?Order {
		global $wpdb;
		$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT order_id FROM %i WHERE gateway = %s AND ref = %s AND type = 'charge'", Schema::table( 'transactions' ), $gateway, $ref ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table; unique key.
		return $id > 0 ? $this->get( $id ) : null;
	}

	/**
	 * Items of an order.
	 *
	 * @param int $order_id Order.
	 * @return list<array{id: int, course_id: int, item_type: string, object_id: int, quantity: int, name: string, price: int, discount: int, tax: int, total: int}>
	 */
	public function items( int $order_id ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE order_id = %d ORDER BY id', Schema::table( 'order_items' ), $order_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
		$out  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$out[] = array(
				'id'        => (int) $row['id'],
				'course_id' => (int) $row['course_id'],
				'item_type' => (string) ( $row['item_type'] ?? 'course' ),
				'object_id' => (int) ( $row['object_id'] ?? $row['course_id'] ),
				'quantity'  => max( 1, (int) ( $row['quantity'] ?? 1 ) ),
				'name'      => (string) $row['name'],
				'price'     => (int) $row['price'],
				'discount'  => (int) $row['discount'],
				'tax'       => (int) $row['tax'],
				'total'     => (int) $row['total'],
			);
		}
		return $out;
	}

	/**
	 * Change columns of an order.
	 *
	 * @param int                  $id     Order.
	 * @param array<string, mixed> $fields Columns.
	 */
	public function update( int $id, array $fields ): ?Order {
		global $wpdb;
		$fields['updated_at'] = current_time( 'mysql', true );
		$wpdb->update( Schema::table( 'orders' ), $fields, array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
		return $this->get( $id );
	}

	/**
	 * Move an order from one of some statuses to another, atomically. Only one of two requests
	 * racing to complete an order (a return and a webhook) wins.
	 *
	 * @param int          $id     Order.
	 * @param list<string> $from   Statuses it may move from.
	 * @param string       $to     New status.
	 * @param string|null  $paid   GMT payment time to set, or null to keep.
	 */
	public function transition( int $id, array $from, string $to, ?string $paid = null ): bool {
		global $wpdb;
		// Up to four statuses, padded by repeating the first, so the query has no variable parts.
		$from = array_slice( array_values( $from ), 0, 4 );
		if ( array() === $from ) {
			return false;
		}
		$from    = array_pad( $from, 4, $from[0] );
		$now     = current_time( 'mysql', true );
		$changed = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table; an atomic compare-and-set.
			$wpdb->prepare(
				"UPDATE %i SET status = %s, updated_at = %s, paid_at = COALESCE( NULLIF( %s, '' ), paid_at ) WHERE id = %d AND status IN ( %s, %s, %s, %s )",
				Schema::table( 'orders' ),
				$to,
				$now,
				(string) $paid,
				$id,
				$from[0],
				$from[1],
				$from[2],
				$from[3]
			)
		);
		return 1 === (int) $changed;
	}

	/**
	 * Add to the refunded amount, never past the total.
	 *
	 * @param int $id     Order.
	 * @param int $amount Amount refunded now.
	 */
	public function add_refunded( int $id, int $amount ): ?Order {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET refunded = LEAST( total, refunded + %d ), updated_at = %s WHERE id = %d', Schema::table( 'orders' ), $amount, current_time( 'mysql', true ), $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
		return $this->get( $id );
	}

	/**
	 * Record money that moved. Returns false when the same gateway reference was recorded
	 * before, which makes webhooks that arrive twice harmless.
	 *
	 * @param Order                $order   Order.
	 * @param string               $gateway Gateway.
	 * @param string               $type    charge or refund.
	 * @param string               $ref     Gateway reference.
	 * @param int                  $amount  Amount.
	 * @param array<string, mixed> $data    Extra details.
	 */
	public function add_transaction( Order $order, string $gateway, string $type, string $ref, int $amount, array $data = array() ): bool {
		global $wpdb;
		$inserted = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table; the unique key makes this idempotent.
			$wpdb->prepare(
				'INSERT IGNORE INTO %i ( order_id, gateway, type, ref, amount, currency, data, created_at ) VALUES ( %d, %s, %s, %s, %d, %s, %s, %s )',
				Schema::table( 'transactions' ),
				$order->id,
				$gateway,
				'refund' === $type ? 'refund' : 'charge',
				substr( $ref, 0, 191 ),
				$amount,
				$order->currency,
				(string) wp_json_encode( $data ),
				current_time( 'mysql', true )
			)
		);
		return 1 === (int) $inserted;
	}

	/**
	 * Transactions of an order, oldest first.
	 *
	 * @param int $order_id Order.
	 * @return list<array{id: int, gateway: string, type: string, ref: string, amount: int, currency: string, created_at: string}>
	 */
	public function transactions( int $order_id ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, gateway, type, ref, amount, currency, created_at FROM %i WHERE order_id = %d ORDER BY id', Schema::table( 'transactions' ), $order_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
		$out  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$out[] = array(
				'id'         => (int) $row['id'],
				'gateway'    => (string) $row['gateway'],
				'type'       => (string) $row['type'],
				'ref'        => (string) $row['ref'],
				'amount'     => (int) $row['amount'],
				'currency'   => (string) $row['currency'],
				'created_at' => (string) $row['created_at'],
			);
		}
		return $out;
	}

	/**
	 * The first charge of an order, which refunds go against.
	 *
	 * @param int $order_id Order.
	 */
	public function charge_ref( int $order_id ): string {
		global $wpdb;
		return (string) $wpdb->get_var( $wpdb->prepare( "SELECT ref FROM %i WHERE order_id = %d AND type = 'charge' ORDER BY id LIMIT 1", Schema::table( 'transactions' ), $order_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
	}

	/**
	 * A buyer's orders, newest first.
	 *
	 * @param int $user_id Buyer.
	 * @param int $limit   Most to return.
	 * @return list<Order>
	 */
	public function for_user( int $user_id, int $limit = 50 ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE user_id = %d ORDER BY id DESC LIMIT %d', Schema::table( 'orders' ), $user_id, $limit ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
		return array_map( array( Order::class, 'from_row' ), is_array( $rows ) ? $rows : array() );
	}

	/**
	 * A page of orders for staff, newest first.
	 *
	 * @param string $status   Status, or '' for any.
	 * @param string $search   Order number, name or email.
	 * @param int    $page     Page.
	 * @param int    $per_page Per page.
	 * @return array{items: list<Order>, total: int}
	 */
	public function query( string $status, string $search, int $page, int $per_page ): array {
		global $wpdb;
		$table  = Schema::table( 'orders' );
		$like   = '%' . $wpdb->esc_like( $search ) . '%';
		$id     = ctype_digit( ltrim( $search, '#' ) ) ? (int) ltrim( $search, '#' ) : 0;
		$offset = max( 0, ( $page - 1 ) * $per_page );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Custom table.
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE ( %s = '' OR status = %s ) AND ( %s = '' OR id = %d OR billing_name LIKE %s OR billing_email LIKE %s )", $table, $status, $status, $search, $id, $like, $like ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE ( %s = '' OR status = %s ) AND ( %s = '' OR id = %d OR billing_name LIKE %s OR billing_email LIKE %s ) ORDER BY id DESC LIMIT %d OFFSET %d", $table, $status, $status, $search, $id, $like, $like, $per_page, $offset ), ARRAY_A );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
		return array(
			'items' => array_map( array( Order::class, 'from_row' ), is_array( $rows ) ? $rows : array() ),
			'total' => $total,
		);
	}

	/**
	 * Ids of orders left pending since before a time.
	 *
	 * @param string $before GMT.
	 * @return list<int>
	 */
	public function stale_pending( string $before ): array {
		global $wpdb;
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE status = 'pending' AND created_at < %s LIMIT 200", Schema::table( 'orders' ), $before ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table; indexed (status, created_at).
		return array_map( 'intval', is_array( $ids ) ? $ids : array() );
	}

	/**
	 * Remove a buyer's name and email from their orders (privacy eraser). Amounts stay for the
	 * books.
	 *
	 * @param int $user_id Buyer.
	 * @return int Orders changed.
	 */
	public function anonymise( int $user_id ): int {
		global $wpdb;
		return (int) $wpdb->query( $wpdb->prepare( "UPDATE %i SET billing_name = '', billing_email = '', note = NULL WHERE user_id = %d", Schema::table( 'orders' ), $user_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
	}
}
