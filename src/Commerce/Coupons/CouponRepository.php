<?php
/**
 * Coupon storage.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Commerce\Coupons;

use PublicLMS\Core\Install\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * The coupons and coupon_uses tables.
 */
final class CouponRepository {

	/**
	 * A coupon by id.
	 *
	 * @param int $id Id.
	 */
	public function get( int $id ): ?Coupon {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Schema::table( 'coupons' ), $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
		return is_array( $row ) ? Coupon::from_row( $row ) : null;
	}

	/**
	 * A coupon by code.
	 *
	 * @param string $code Code.
	 */
	public function find( string $code ): ?Coupon {
		global $wpdb;
		$code = Coupon::normalise( $code );
		if ( '' === $code ) {
			return null;
		}
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE code = %s', Schema::table( 'coupons' ), $code ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table; unique key.
		return is_array( $row ) ? Coupon::from_row( $row ) : null;
	}

	/**
	 * A page of coupons, newest first.
	 *
	 * @param string $search   Part of a code.
	 * @param int    $page     Page.
	 * @param int    $per_page Per page.
	 * @return array{items: list<Coupon>, total: int}
	 */
	public function query( string $search, int $page, int $per_page ): array {
		global $wpdb;
		$table  = Schema::table( 'coupons' );
		$like   = '%' . $wpdb->esc_like( Coupon::normalise( $search ) ) . '%';
		$offset = max( 0, ( $page - 1 ) * $per_page );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Custom table.
		$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE code LIKE %s', $table, $like ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE code LIKE %s ORDER BY id DESC LIMIT %d OFFSET %d', $table, $like, $per_page, $offset ), ARRAY_A );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
		return array(
			'items' => array_map( array( Coupon::class, 'from_row' ), is_array( $rows ) ? $rows : array() ),
			'total' => $total,
		);
	}

	/**
	 * Insert a coupon.
	 *
	 * @param array<string, mixed> $fields Clean fields (CouponService::clean()).
	 * @return int Id, or 0 when the code is taken.
	 */
	public function insert( array $fields ): int {
		global $wpdb;
		$now                  = current_time( 'mysql', true );
		$fields['created_at'] = $now;
		$fields['updated_at'] = $now;
		$errors               = $wpdb->suppress_errors( true );
		$ok                   = $wpdb->insert( Schema::table( 'coupons' ), $fields ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
		$wpdb->suppress_errors( $errors );
		$id = false === $ok ? 0 : (int) $wpdb->insert_id;
		if ( $id > 0 ) {
			/**
			 * Fires after a coupon is created.
			 *
			 * @since 1.0.0
			 * @param int    $id   Coupon id.
			 * @param string $code Coupon code.
			 */
			do_action( 'publms_coupon_created', $id, (string) ( $fields['code'] ?? '' ) );
		}
		return $id;
	}

	/**
	 * Update a coupon.
	 *
	 * @param int                  $id     Id.
	 * @param array<string, mixed> $fields Clean fields.
	 * @return bool False when the code is taken.
	 */
	public function update( int $id, array $fields ): bool {
		global $wpdb;
		$fields['updated_at'] = current_time( 'mysql', true );
		$errors               = $wpdb->suppress_errors( true );
		$ok                   = $wpdb->update( Schema::table( 'coupons' ), $fields, array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
		$wpdb->suppress_errors( $errors );
		return false !== $ok;
	}

	/**
	 * Delete a coupon and its uses. Orders keep the code they used.
	 *
	 * @param int $id Id.
	 */
	public function delete( int $id ): void {
		global $wpdb;
		$wpdb->delete( Schema::table( 'coupon_uses' ), array( 'coupon_id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
		$wpdb->delete( Schema::table( 'coupons' ), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
	}

	/**
	 * Record that a paid order used a coupon. Counted once per order.
	 *
	 * @param Coupon $coupon   Coupon.
	 * @param int    $order_id Order.
	 * @param int    $user_id  Customer.
	 */
	public function record_use( Coupon $coupon, int $order_id, int $user_id ): void {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Custom tables; the unique key makes this idempotent.
		$inserted = $wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i ( coupon_id, order_id, user_id, created_at ) VALUES ( %d, %d, %d, %s )', Schema::table( 'coupon_uses' ), $coupon->id, $order_id, $user_id, current_time( 'mysql', true ) ) );
		if ( 1 === (int) $inserted ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET used = used + 1 WHERE id = %d', Schema::table( 'coupons' ), $coupon->id ) );
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Paid orders of one customer that used a coupon.
	 *
	 * @param Coupon $coupon  Coupon.
	 * @param int    $user_id Customer.
	 */
	public function uses_by( Coupon $coupon, int $user_id ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE coupon_id = %d AND user_id = %d', Schema::table( 'coupon_uses' ), $coupon->id, $user_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
	}
}
