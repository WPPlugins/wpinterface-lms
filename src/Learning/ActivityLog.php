<?php
/**
 * What students do.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Learning;

use PublicLMS\Core\Install\Schema;
use PublicLMS\Core\Settings\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Append-only log in the activity table: enrolled, started, completed, passed, failed,
 * submitted, graded, certificate. Reports and dashboards read it; daily maintenance prunes it
 * after the retention setting (learning.activity_retention_days).
 */
final class ActivityLog {

	/**
	 * Constructor.
	 *
	 * @param Options $options Settings.
	 */
	public function __construct( private readonly Options $options ) {
	}

	/**
	 * Record an event.
	 *
	 * @param int                  $user_id   User.
	 * @param string               $type      Event type.
	 * @param int                  $course_id Course or 0.
	 * @param int                  $item_id   Item or 0.
	 * @param array<string, mixed> $data      Extra data.
	 */
	public function record( int $user_id, string $type, int $course_id = 0, int $item_id = 0, array $data = array() ): void {
		global $wpdb;
		// A prepared query rather than $wpdb->insert(), which asks the database for the table's
		// columns once per request; the values are integers, a key and JSON.
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Append-only log.
			$wpdb->prepare(
				"INSERT INTO %i ( user_id, course_id, item_id, type, data, created_at ) VALUES ( %d, %d, %d, %s, NULLIF( %s, '' ), %s )",
				Schema::table( 'activity' ),
				$user_id,
				$course_id,
				$item_id,
				substr( sanitize_key( $type ), 0, 30 ),
				array() === $data ? '' : (string) wp_json_encode( $data ),
				current_time( 'mysql', true )
			)
		);
	}

	/**
	 * A user's newest events.
	 *
	 * @param int $user_id User.
	 * @param int $limit   Maximum.
	 * @return list<array{type: string, course_id: int, item_id: int, data: array<string, mixed>, created_at: string}>
	 */
	public function recent( int $user_id, int $limit = 20 ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT type, course_id, item_id, data, created_at FROM %i WHERE user_id = %d ORDER BY id DESC LIMIT %d', Schema::table( 'activity' ), $user_id, max( 1, $limit ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
		$out  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$data  = json_decode( (string) ( $row['data'] ?? '' ), true );
			$out[] = array(
				'type'       => (string) $row['type'],
				'course_id'  => (int) $row['course_id'],
				'item_id'    => (int) $row['item_id'],
				'data'       => is_array( $data ) ? $data : array(),
				'created_at' => (string) $row['created_at'],
			);
		}
		return $out;
	}

	/**
	 * Remove events older than the retention setting. Hooked to publms_maintenance.
	 *
	 * @return int Rows removed.
	 */
	public function prune(): int {
		global $wpdb;
		$days   = max( 30, (int) $this->options->get( 'learning', 'activity_retention_days' ) );
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		return (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s LIMIT 5000', Schema::table( 'activity' ), $cutoff ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Retention.
	}
}
