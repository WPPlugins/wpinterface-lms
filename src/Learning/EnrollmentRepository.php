<?php
/**
 * Enrollments storage.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Learning;

use PublicLMS\Core\Install\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes the enrollments table. Lookups by user and course are cached per request in
 * the object cache group "publms_enrollments", cleared on every write.
 */
final class EnrollmentRepository {

	private const CACHE_GROUP = 'publms_enrollments';

	/**
	 * The enrollment of a user in a course, or null.
	 *
	 * @param int $user_id   User.
	 * @param int $course_id Course.
	 */
	public function find( int $user_id, int $course_id ): ?Enrollment {
		if ( $user_id <= 0 || $course_id <= 0 ) {
			return null;
		}
		$key    = $user_id . ':' . $course_id;
		$cached = wp_cache_get( $key, self::CACHE_GROUP );
		if ( is_array( $cached ) ) {
			return array() === $cached ? null : Enrollment::from_row( $cached );
		}
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE user_id = %d AND course_id = %d', Schema::table( 'enrollments' ), $user_id, $course_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table, cached above.
		wp_cache_set( $key, is_array( $row ) ? $row : array(), self::CACHE_GROUP );
		return is_array( $row ) ? Enrollment::from_row( $row ) : null;
	}

	/**
	 * An enrollment by id, or null.
	 *
	 * @param int $id Id.
	 */
	public function get( int $id ): ?Enrollment {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Schema::table( 'enrollments' ), $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
		return is_array( $row ) ? Enrollment::from_row( $row ) : null;
	}

	/**
	 * A user's enrollments, newest first.
	 *
	 * @param int          $user_id  User.
	 * @param list<string> $statuses Statuses to include; empty for all.
	 * @return list<Enrollment>
	 */
	public function for_user( int $user_id, array $statuses = array() ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE user_id = %d ORDER BY enrolled_at DESC, id DESC', Schema::table( 'enrollments' ), $user_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table; a user has few rows.
		$all  = array_map( array( Enrollment::class, 'from_row' ), is_array( $rows ) ? $rows : array() );
		return array() === $statuses ? $all : array_values( array_filter( $all, static fn( Enrollment $e ): bool => in_array( $e->status, $statuses, true ) ) );
	}


	/**
	 * A course's enrollments, for the admin and instructors.
	 *
	 * @param int    $course_id Course; 0 for every course.
	 * @param string $status    Status or ''.
	 * @param int    $page      Page.
	 * @param int    $per_page  Per page.
	 * @return array{items: list<Enrollment>, total: int}
	 */
	public function query( int $course_id, string $status = '', int $page = 1, int $per_page = 20 ): array {
		global $wpdb;
		$table  = Schema::table( 'enrollments' );
		$offset = max( 0, ( $page - 1 ) * $per_page );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Custom table.
		if ( $course_id > 0 && '' !== $status ) {
			$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE course_id = %d AND status = %s', $table, $course_id, $status ) );
			$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE course_id = %d AND status = %s ORDER BY enrolled_at DESC, id DESC LIMIT %d OFFSET %d', $table, $course_id, $status, $per_page, $offset ), ARRAY_A );
		} elseif ( $course_id > 0 ) {
			$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE course_id = %d', $table, $course_id ) );
			$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE course_id = %d ORDER BY enrolled_at DESC, id DESC LIMIT %d OFFSET %d', $table, $course_id, $per_page, $offset ), ARRAY_A );
		} elseif ( '' !== $status ) {
			$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE status = %s', $table, $status ) );
			$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE status = %s ORDER BY enrolled_at DESC, id DESC LIMIT %d OFFSET %d', $table, $status, $per_page, $offset ), ARRAY_A );
		} else {
			$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) );
			$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY enrolled_at DESC, id DESC LIMIT %d OFFSET %d', $table, $per_page, $offset ), ARRAY_A );
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
		return array(
			'items' => array_map( array( Enrollment::class, 'from_row' ), is_array( $rows ) ? $rows : array() ),
			'total' => $total,
		);
	}


	/**
	 * Enrollments that came from one order, subscription or group.
	 *
	 * @param string $source    Source.
	 * @param int    $source_id Source id.
	 * @return list<Enrollment>
	 */
	public function by_source( string $source, int $source_id ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE source = %s AND source_id = %d', Schema::table( 'enrollments' ), $source, $source_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table; indexed (source, source_id).
		return array_map( array( Enrollment::class, 'from_row' ), is_array( $rows ) ? $rows : array() );
	}

	/**
	 * Students counted against a course's limit: active and completed enrollments.
	 *
	 * @param int $course_id Course.
	 */
	public function count_active( int $course_id ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE course_id = %d AND status IN ( 'active', 'completed' )", Schema::table( 'enrollments' ), $course_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
	}

	/**
	 * Insert or reactivate an enrollment. A unique key on (user, course) keeps one row per pair.
	 *
	 * @param int         $user_id   User.
	 * @param int         $course_id Course.
	 * @param string      $source    Source.
	 * @param int         $source_id Source id.
	 * @param string|null $expires_at GMT expiry or null.
	 */
	public function upsert( int $user_id, int $course_id, string $source, int $source_id, ?string $expires_at = null ): ?Enrollment {
		global $wpdb;
		$now = current_time( 'mysql', true );
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table; the cache is cleared below.
			$wpdb->prepare(
				"INSERT INTO %i ( user_id, course_id, status, source, source_id, progress_cached, enrolled_at, completed_at, expires_at, updated_at ) VALUES ( %d, %d, %s, %s, %d, 0, %s, NULL, NULLIF( %s, '' ), %s ) ON DUPLICATE KEY UPDATE status = VALUES(status), source = VALUES(source), source_id = VALUES(source_id), expires_at = VALUES(expires_at), updated_at = VALUES(updated_at)",
				Schema::table( 'enrollments' ),
				$user_id,
				$course_id,
				Enrollment::ACTIVE,
				$source,
				$source_id,
				$now,
				(string) $expires_at,
				$now
			)
		);
		$this->forget( $user_id, $course_id );
		return $this->find( $user_id, $course_id );
	}

	/**
	 * Change fields of an enrollment.
	 *
	 * @param Enrollment           $enrollment Enrollment.
	 * @param array<string, mixed> $fields     status, progress_cached, completed_at, expires_at.
	 */
	public function update( Enrollment $enrollment, array $fields ): ?Enrollment {
		global $wpdb;
		$allowed = array_intersect_key( $fields, array_flip( array( 'status', 'progress_cached', 'completed_at', 'expires_at' ) ) );
		if ( array() === $allowed ) {
			return $enrollment;
		}
		$allowed['updated_at'] = current_time( 'mysql', true );
		// A prepared query rather than $wpdb->update(), which asks the database for the table's
		// columns once per request. Each column changes only when its flag is set.
		$has     = static fn( string $column ): int => array_key_exists( $column, $allowed ) ? 1 : 0;
		$changed = false !== $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table; the cache is updated below.
			$wpdb->prepare(
				"UPDATE %i SET status = IF( %d, %s, status ), progress_cached = IF( %d, %d, progress_cached ), completed_at = IF( %d, NULLIF( %s, '' ), completed_at ), expires_at = IF( %d, NULLIF( %s, '' ), expires_at ), updated_at = %s WHERE id = %d",
				Schema::table( 'enrollments' ),
				$has( 'status' ),
				(string) ( $allowed['status'] ?? '' ),
				$has( 'progress_cached' ),
				(int) ( $allowed['progress_cached'] ?? 0 ),
				$has( 'completed_at' ),
				(string) ( $allowed['completed_at'] ?? '' ),
				$has( 'expires_at' ),
				(string) ( $allowed['expires_at'] ?? '' ),
				(string) $allowed['updated_at'],
				$enrollment->id
			)
		);
		if ( ! $changed ) {
			$this->forget( $enrollment->user_id, $enrollment->course_id );
			return $this->find( $enrollment->user_id, $enrollment->course_id );
		}
		// Only the updated columns changed: keep this request's copy without reading it back.
		$row = array_merge(
			array(
				'id'              => $enrollment->id,
				'user_id'         => $enrollment->user_id,
				'course_id'       => $enrollment->course_id,
				'status'          => $enrollment->status,
				'source'          => $enrollment->source,
				'source_id'       => $enrollment->source_id,
				'progress_cached' => $enrollment->progress,
				'enrolled_at'     => $enrollment->enrolled_at,
				'completed_at'    => $enrollment->completed_at,
				'expires_at'      => $enrollment->expires_at,
			),
			$allowed
		);
		wp_cache_set( $enrollment->user_id . ':' . $enrollment->course_id, $row, self::CACHE_GROUP );
		return Enrollment::from_row( $row );
	}

	/**
	 * Delete an enrollment and its progress (used by manual removal and privacy erasure).
	 *
	 * @param Enrollment $enrollment Enrollment.
	 */
	public function delete( Enrollment $enrollment ): void {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Custom tables; the cache is cleared below.
		$wpdb->delete( Schema::table( 'progress' ), array( 'enrollment_id' => $enrollment->id ), array( '%d' ) );
		$wpdb->delete( Schema::table( 'enrollments' ), array( 'id' => $enrollment->id ), array( '%d' ) );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
		$this->forget( $enrollment->user_id, $enrollment->course_id );
		ProgressService::forget( $enrollment->id );
	}

	/**
	 * Clear the cached lookup of a user and course.
	 *
	 * @param int $user_id   User.
	 * @param int $course_id Course.
	 */
	public function forget( int $user_id, int $course_id ): void {
		wp_cache_delete( $user_id . ':' . $course_id, self::CACHE_GROUP );
	}
}
