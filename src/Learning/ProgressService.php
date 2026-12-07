<?php
/**
 * Progress through a course.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Learning;

use PublicLMS\Content\Curriculum;
use PublicLMS\Core\Install\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * One progress row per enrollment and item (plan Section 5.3). An item counts as done when:
 * a lesson is marked complete, a quiz is passed, an assignment is graded as passing. The
 * course is complete when every published item is done; completion fires
 * publms_course_completed, which certificates and emails listen to.
 */
final class ProgressService {

	/**
	 * Per-request cache of an enrollment's statuses (non-persistent: rows change often).
	 */
	public const CACHE_GROUP = 'publms_progress';


	public const STARTED   = 'started';
	public const COMPLETED = 'completed';
	public const SUBMITTED = 'submitted';
	public const FAILED    = 'failed';

	/**
	 * Constructor.
	 *
	 * @param EnrollmentRepository $enrollments Enrollments.
	 * @param Curriculum           $curriculum  Curriculum.
	 * @param ActivityLog          $activity    Activity log.
	 */
	public function __construct(
		private readonly EnrollmentRepository $enrollments,
		private readonly Curriculum $curriculum,
		private readonly ActivityLog $activity
	) {
	}

	/**
	 * Published items of a course, in order: what completion counts.
	 *
	 * @param int $course_id Course.
	 * @return list<array{id: int, type: string, title: string, preview: bool, section: int, url: string}>
	 */
	public function required_items( int $course_id ): array {
		$items = array();
		foreach ( $this->curriculum->cached( $course_id )['sections'] as $section ) {
			foreach ( $section['items'] as $item ) {
				if ( 'publish' === ( $item['status'] ?? 'publish' ) ) {
					$items[] = array(
						'id'      => (int) $item['id'],
						'type'    => (string) $item['type'],
						'title'   => (string) $item['title'],
						'preview' => (bool) $item['preview'],
						'section' => (int) $section['id'],
						'url'     => (string) ( $item['url'] ?? get_permalink( (int) $item['id'] ) ),
					);
				}
			}
		}
		return $items;
	}

	/**
	 * Status of each item an enrollment touched.
	 *
	 * @param Enrollment $enrollment Enrollment.
	 * @return array<int, string> Status by item id.
	 */
	public function statuses( Enrollment $enrollment ): array {
		$cached = wp_cache_get( $enrollment->id, self::CACHE_GROUP );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT item_id, status FROM %i WHERE enrollment_id = %d', Schema::table( 'progress' ), $enrollment->id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
		$out  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$out[ (int) $row['item_id'] ] = (string) $row['status'];
		}
		wp_cache_set( $enrollment->id, $out, self::CACHE_GROUP );
		return $out;
	}

	/**
	 * Forget the statuses read for an enrollment in this request.
	 *
	 * @param int $enrollment_id Enrollment.
	 */
	public static function forget( int $enrollment_id ): void {
		wp_cache_delete( $enrollment_id, self::CACHE_GROUP );
	}

	/**
	 * Record that the student opened an item (does not overwrite a later status).
	 *
	 * @param Enrollment $enrollment Enrollment.
	 * @param int        $item_id    Item.
	 * @param string     $item_type  Item type.
	 */
	public function start( Enrollment $enrollment, int $item_id, string $item_type ): void {
		global $wpdb;
		$known = $this->statuses( $enrollment );
		if ( isset( $known[ $item_id ] ) ) {
			// Opened before: the row exists and an insert would change nothing.
			return;
		}
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
			$wpdb->prepare(
				'INSERT IGNORE INTO %i ( enrollment_id, user_id, course_id, item_id, item_type, status, started_at ) VALUES ( %d, %d, %d, %d, %s, %s, %s )',
				Schema::table( 'progress' ),
				$enrollment->id,
				$enrollment->user_id,
				$enrollment->course_id,
				$item_id,
				$item_type,
				self::STARTED,
				current_time( 'mysql', true )
			)
		);
		// The only change is a new "started" row, so update this request's copy in place.
		$known[ $item_id ] = self::STARTED;
		wp_cache_set( $enrollment->id, $known, self::CACHE_GROUP );
	}

	/**
	 * Set an item's status and recompute the course's progress.
	 *
	 * @param Enrollment           $enrollment Enrollment.
	 * @param int                  $item_id    Item.
	 * @param string               $item_type  Item type.
	 * @param string               $status     One of the class constants.
	 * @param array<string, mixed> $data       Extra data (score, attempt id...).
	 * @return Enrollment The enrollment after recomputing.
	 */
	public function set( Enrollment $enrollment, int $item_id, string $item_type, string $status, array $data = array() ): Enrollment {
		global $wpdb;
		$now  = current_time( 'mysql', true );
		$done = self::COMPLETED === $status;
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
			$wpdb->prepare(
				"INSERT INTO %i ( enrollment_id, user_id, course_id, item_id, item_type, status, started_at, completed_at, data ) VALUES ( %d, %d, %d, %d, %s, %s, %s, NULLIF( %s, '' ), %s ) ON DUPLICATE KEY UPDATE status = VALUES(status), completed_at = COALESCE( completed_at, VALUES(completed_at) ), data = VALUES(data)",
				Schema::table( 'progress' ),
				$enrollment->id,
				$enrollment->user_id,
				$enrollment->course_id,
				$item_id,
				$item_type,
				$status,
				$now,
				$done ? $now : '',
				(string) wp_json_encode( $data )
			)
		);
		// The row now holds this status; update this request's copy rather than reading it back.
		$known = wp_cache_get( $enrollment->id, self::CACHE_GROUP );
		if ( is_array( $known ) ) {
			$known[ $item_id ] = $status;
			wp_cache_set( $enrollment->id, $known, self::CACHE_GROUP );
		}
		if ( $done ) {
			$this->activity->record( $enrollment->user_id, 'item_completed', $enrollment->course_id, $item_id, array( 'type' => $item_type ) + $data );
		}

		/**
		 * Fires after an item's status changed.
		 *
		 * @since 0.3.0
		 * @param Enrollment           $enrollment Enrollment.
		 * @param int                  $item_id    Item.
		 * @param string               $status     New status.
		 * @param array<string, mixed> $data       Extra data.
		 */
		do_action( 'publms_item_status', $enrollment, $item_id, $status, $data );
		return $this->recompute( $enrollment );
	}

	/**
	 * Recompute the percentage and complete the course when every item is done.
	 *
	 * @param Enrollment $enrollment Enrollment.
	 */
	public function recompute( Enrollment $enrollment ): Enrollment {
		$required = $this->required_items( $enrollment->course_id );
		$statuses = $this->statuses( $enrollment );
		$done     = 0;
		foreach ( $required as $item ) {
			if ( self::COMPLETED === ( $statuses[ $item['id'] ] ?? '' ) ) {
				++$done;
			}
		}
		$percent = array() === $required ? 0 : (int) floor( $done / count( $required ) * 100 );
		$fields  = array( 'progress_cached' => $percent );
		$newly   = array() !== $required && count( $required ) === $done && Enrollment::ACTIVE === $enrollment->status;
		if ( $newly ) {
			$fields['status']       = Enrollment::COMPLETED;
			$fields['completed_at'] = current_time( 'mysql', true );
		}
		if ( ! $newly && $percent === $enrollment->progress ) {
			// Nothing to write.
			return $enrollment;
		}
		$updated = $this->enrollments->update( $enrollment, $fields ) ?? $enrollment;
		if ( $newly ) {
			$this->activity->record( $enrollment->user_id, 'course_completed', $enrollment->course_id );

			/**
			 * Fires when a student completes a course.
			 *
			 * @since 0.3.0
			 * @param Enrollment $enrollment The completed enrollment.
			 */
			do_action( 'publms_course_completed', $updated );
		}
		return $updated;
	}

	/**
	 * Start over: clear progress and reopen the enrollment (retake).
	 *
	 * @param Enrollment $enrollment Enrollment.
	 */
	public function reset( Enrollment $enrollment ): Enrollment {
		global $wpdb;
		$wpdb->delete( Schema::table( 'progress' ), array( 'enrollment_id' => $enrollment->id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
		self::forget( $enrollment->id );
		$this->activity->record( $enrollment->user_id, 'course_retake', $enrollment->course_id );
		return $this->enrollments->update(
			$enrollment,
			array(
				'status'          => Enrollment::ACTIVE,
				'progress_cached' => 0,
				'completed_at'    => null,
			)
		) ?? $enrollment;
	}

	/**
	 * Where a student stands in a course: items with their status, percentage, and the next
	 * item to open (the first one not done).
	 *
	 * @param Enrollment|null $enrollment Enrollment, or null for a visitor.
	 * @param int             $course_id  Course.
	 * @return array{percent: int, done: int, total: int, next: int, items: list<array{id: int, type: string, title: string, preview: bool, section: int, url: string, status: string}>}
	 */
	public function summary( ?Enrollment $enrollment, int $course_id ): array {
		$required = $this->required_items( $course_id );
		$statuses = null === $enrollment ? array() : $this->statuses( $enrollment );
		$done     = 0;
		$next     = 0;
		$items    = array();
		foreach ( $required as $item ) {
			$status = $statuses[ $item['id'] ] ?? '';
			if ( self::COMPLETED === $status ) {
				++$done;
			} elseif ( 0 === $next ) {
				$next = $item['id'];
			}
			$items[] = $item + array( 'status' => $status );
		}
		if ( 0 === $next && array() !== $required ) {
			$next = $required[0]['id'];
		}
		return array(
			'percent' => array() === $required ? 0 : (int) floor( $done / count( $required ) * 100 ),
			'done'    => $done,
			'total'   => count( $required ),
			'next'    => $next,
			'items'   => $items,
		);
	}
}
