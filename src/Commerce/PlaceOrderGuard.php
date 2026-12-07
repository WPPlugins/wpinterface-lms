<?php
/**
 * One order per click.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Commerce;

defined( 'ABSPATH' ) || exit;

/**
 * Stops a double click on "Place order" from making two orders. The first request takes a lock
 * named after the buyer and their cart; a second request for the same order waits for the first
 * and sends the buyer to the same place (the payment page or the receipt).
 *
 * The lock is a row in the options table written and read with direct queries, so neither the
 * per-request option cache nor a persistent object cache can hide one request's write from the
 * other. Rows are "time|destination" and are removed by the daily clean-up.
 */
final class PlaceOrderGuard {

	public const PREFIX = '_publms_place_';
	public const TTL    = 120;

	/**
	 * The lock's option name.
	 *
	 * @param string $fingerprint What identifies the order.
	 */
	private static function name( string $fingerprint ): string {
		return self::PREFIX . md5( $fingerprint );
	}

	/**
	 * Take the lock. False when the same order is already being placed.
	 *
	 * @param string $fingerprint What identifies the order.
	 */
	public function acquire( string $fingerprint ): bool {
		global $wpdb;
		$name = self::name( $fingerprint );
		$now  = time();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- A lock that must bypass every cache.
		if ( 1 === (int) $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} ( option_name, option_value, autoload ) VALUES ( %s, %s, 'off' )", $name, $now . '|' ) ) ) {
			return true;
		}
		// A lock left by a request that died long ago is taken over.
		$taken = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND CAST( SUBSTRING_INDEX( option_value, '|', 1 ) AS UNSIGNED ) < %d", $now . '|', $name, $now - self::TTL ) );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
		return 1 === (int) $taken;
	}

	/**
	 * Record where the first request sent the buyer.
	 *
	 * @param string $fingerprint What identifies the order.
	 * @param string $url         Destination.
	 */
	public function done( string $fingerprint, string $url ): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s", time() . '|' . $url, self::name( $fingerprint ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- See acquire().
	}

	/**
	 * Let go after a failure, so the buyer can try again at once.
	 *
	 * @param string $fingerprint What identifies the order.
	 */
	public function release( string $fingerprint ): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s", self::name( $fingerprint ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- See acquire().
	}

	/**
	 * Wait for the request holding the lock: its destination, or '' when it failed or took too
	 * long.
	 *
	 * @param string $fingerprint What identifies the order.
	 * @param int    $seconds     Longest wait.
	 */
	public function wait( string $fingerprint, int $seconds = 20 ): string {
		global $wpdb;
		$name = self::name( $fingerprint );
		for ( $i = 0; $i < $seconds * 4; $i++ ) {
			$value = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- See acquire().
			if ( null === $value ) {
				return '';
			}
			$parts = explode( '|', (string) $value, 2 );
			if ( '' !== ( $parts[1] ?? '' ) ) {
				return $parts[1];
			}
			usleep( 250000 );
		}
		return '';
	}

	/**
	 * Remove locks older than an hour. Runs daily.
	 */
	public function prune(): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND CAST( SUBSTRING_INDEX( option_value, '|', 1 ) AS UNSIGNED ) < %d", $wpdb->esc_like( self::PREFIX ) . '%', time() - HOUR_IN_SECONDS ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- See acquire().
	}
}
