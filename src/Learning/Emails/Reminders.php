<?php
/**
 * Reminders for students who stopped, and a digest of content that opened.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Learning\Emails;

use PublicLMS\Content\Curriculum;
use PublicLMS\Content\Meta;
use PublicLMS\Content\PostTypes;
use PublicLMS\Core\Install\Schema;
use PublicLMS\Core\Settings\Options;
use PublicLMS\Learning\ActivityLog;
use PublicLMS\Learning\Enrollment;
use PublicLMS\Learning\Rules\CourseRules;
use PublicLMS\Learning\Rules\Drip;

defined( 'ABSPATH' ) || exit;

/**
 * Adoption plan R3. Once a day, with the daily maintenance:
 *
 * - **Inactivity reminders.** An active, unfinished enrollment with no progress for the set
 *   number of days gets a reminder, at most the set number of times, and never two within that
 *   many days. Each one is recorded as a `reminder_sent` activity row, which is also the count
 *   and the audit trail: no new table.
 * - **"Now open" digests.** In courses that release content on a schedule, items whose unlock
 *   time fell since the last run are grouped per student into one email.
 *
 * Both are emails on LMS → Emails that students can turn off, and both are bounded per run.
 */
final class Reminders {

	public const SENT_TYPE  = 'reminder_sent';
	public const RAN_OPTION = 'publms_unlocks_ran_at';

	/**
	 * Enrollments looked at per query, and reminders sent per run.
	 */
	private const BATCH = 200;
	private const CAP   = 1000;

	/**
	 * Constructor.
	 *
	 * @param Options     $options    Settings.
	 * @param Mailer      $mailer     Mailer.
	 * @param ActivityLog $activity   Activity log.
	 * @param CourseRules $rules      Drip and access rules.
	 * @param Curriculum  $curriculum Curriculum.
	 */
	public function __construct(
		private readonly Options $options,
		private readonly Mailer $mailer,
		private readonly ActivityLog $activity,
		private readonly CourseRules $rules,
		private readonly Curriculum $curriculum
	) {
	}

	/**
	 * Attach hooks: both run with the daily maintenance.
	 */
	public function hooks(): void {
		add_action(
			'publms_maintenance',
			function (): void {
				$this->run();
			}
		);
	}

	/**
	 * Run both.
	 *
	 * @return array{reminders: int, digests: int}
	 */
	public function run(): array {
		return array(
			'reminders' => $this->options->get( 'emails', 'reminder' ) ? $this->remind() : 0,
			'digests'   => $this->options->get( 'emails', 'unlocked' ) ? $this->digest() : 0,
		);
	}

	/**
	 * Send inactivity reminders.
	 *
	 * @param int|null $now Unix time (tests pass their own).
	 * @return int Reminders sent.
	 */
	public function remind( ?int $now = null ): int {
		global $wpdb;
		$now    = $now ?? time();
		$days   = max( 1, (int) $this->options->get( 'emails', 'reminder_days' ) );
		$max    = max( 1, (int) $this->options->get( 'emails', 'reminder_max' ) );
		$cutoff = gmdate( 'Y-m-d H:i:s', $now - $days * DAY_IN_SECONDS );
		$today  = gmdate( 'Y-m-d H:i:s', $now );
		$sent   = 0;
		$after  = 0;
		do {
			// Active, unfinished, not expired, quiet since the cutoff, under the cap, and not
			// reminded since the cutoff. Ordered by id so each batch moves on.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom tables; a bounded daily batch.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT e.* FROM %i e
					WHERE e.id > %d AND e.status = 'active' AND e.completed_at IS NULL AND e.enrolled_at < %s
					AND ( e.expires_at IS NULL OR e.expires_at > %s )
					AND NOT EXISTS ( SELECT 1 FROM %i p WHERE p.enrollment_id = e.id AND ( p.started_at >= %s OR p.completed_at >= %s ) )
					AND ( SELECT COUNT(*) FROM %i a WHERE a.user_id = e.user_id AND a.course_id = e.course_id AND a.type = %s ) < %d
					AND NOT EXISTS ( SELECT 1 FROM %i a2 WHERE a2.user_id = e.user_id AND a2.course_id = e.course_id AND a2.type = %s AND a2.created_at >= %s )
					ORDER BY e.id ASC LIMIT %d",
					Schema::table( 'enrollments' ),
					$after,
					$cutoff,
					$today,
					Schema::table( 'progress' ),
					$cutoff,
					$cutoff,
					Schema::table( 'activity' ),
					self::SENT_TYPE,
					$max,
					Schema::table( 'activity' ),
					self::SENT_TYPE,
					$cutoff,
					self::BATCH
				),
				ARRAY_A
			);
			$rows = is_array( $rows ) ? $rows : array();
			foreach ( $rows as $row ) {
				$after      = (int) $row['id'];
				$enrollment = Enrollment::from_row( $row );
				if ( 'publish' !== get_post_status( $enrollment->course_id ) || EmailTemplates::opted_out( $enrollment->user_id, 'reminder' ) ) {
					continue;
				}
				$vars    = array(
					'course' => get_the_title( $enrollment->course_id ),
					'url'    => (string) get_permalink( $enrollment->course_id ),
					'days'   => (string) $days,
					'key'    => 'reminder',
				);
				$subject = EmailTemplates::render( EmailTemplates::defaults( 'reminder' ), $vars + array( 'name' => '' ) )['subject'];
				if ( $this->mailer->send( 'reminder', $enrollment->user_id, $subject, $vars ) ) {
					$this->activity->record( $enrollment->user_id, self::SENT_TYPE, $enrollment->course_id );
					++$sent;
				}
				if ( $sent >= self::CAP ) {
					return $sent;
				}
			}//end foreach
			$more = count( $rows ) === self::BATCH;
		} while ( $more );
		return $sent;
	}

	/**
	 * Send "now open" digests for items that opened since the last run.
	 *
	 * @param int|null $now Unix time (tests pass their own).
	 * @return int Digests sent.
	 */
	public function digest( ?int $now = null ): int {
		$now  = $now ?? time();
		$last = (int) get_option( self::RAN_OPTION, 0 );
		update_option( self::RAN_OPTION, $now, false );
		if ( $last <= 0 || $last >= $now ) {
			// The first run only marks the time, so turning the email on sends nothing old.
			return 0;
		}
		$last = max( $last, $now - 7 * DAY_IN_SECONDS );

		$opened = array();
		foreach ( $this->scheduled_courses() as $course_id ) {
			foreach ( $this->scheduled_items( $course_id ) as $item ) {
				foreach ( $this->candidates( $course_id, $item, $last, $now ) as $enrollment ) {
					$unlock = $this->rules->unlock_time( $enrollment, $item['id'] );
					if ( null !== $unlock && $unlock > $last && $unlock <= $now ) {
						$opened[ $enrollment->user_id ][] = array(
							'course' => $course_id,
							'title'  => $item['title'],
							'url'    => $item['url'],
						);
					}
				}
			}
		}

		$sent = 0;
		foreach ( $opened as $user_id => $items ) {
			if ( EmailTemplates::opted_out( (int) $user_id, 'unlocked' ) ) {
				continue;
			}
			$lines = array();
			foreach ( $items as $item ) {
				$lines[] = sprintf( '%s (%s): %s', $item['title'], get_the_title( $item['course'] ), $item['url'] );
			}
			$vars    = array(
				'items' => implode( "\n", $lines ),
				'count' => (string) count( $items ),
				'url'   => (string) $items[0]['url'],
				'key'   => 'unlocked',
			);
			$subject = EmailTemplates::render( EmailTemplates::defaults( 'unlocked' ), $vars + array( 'name' => '' ) )['subject'];
			if ( $this->mailer->send( 'unlocked', (int) $user_id, $subject, $vars ) ) {
				++$sent;
			}
			if ( $sent >= self::CAP ) {
				break;
			}
		}//end foreach
		return $sent;
	}

	/**
	 * Published courses that release content on a schedule.
	 *
	 * @return list<int>
	 */
	private function scheduled_courses(): array {
		$ids = get_posts(
			array(
				'post_type'      => PostTypes::COURSE,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);
		update_postmeta_cache( array_map( 'intval', $ids ) );
		return array_values( array_filter( array_map( 'intval', $ids ), static fn( int $id ): bool => Drip::SCHEDULE === (string) ( Meta::settings( $id )['drip'] ?? Drip::NONE ) ) );
	}

	/**
	 * A course's published items that have an opening date or delay.
	 *
	 * @param int $course_id Course.
	 * @return list<array{id: int, title: string, url: string, date: string, days: int}>
	 */
	private function scheduled_items( int $course_id ): array {
		$out = array();
		foreach ( $this->curriculum->cached( $course_id )['sections'] as $section ) {
			foreach ( (array) $section['items'] as $item ) {
				if ( 'publish' !== ( $item['status'] ?? '' ) ) {
					continue;
				}
				$settings = Meta::settings( (int) $item['id'] );
				$date     = (string) ( $settings['unlock_date'] ?? '' );
				$days     = (int) ( $settings['unlock_days'] ?? 0 );
				if ( '' !== $date || $days > 0 ) {
					$out[] = array(
						'id'    => (int) $item['id'],
						'title' => (string) $item['title'],
						'url'   => (string) $item['url'],
						'date'  => $date,
						'days'  => $days,
					);
				}
			}
		}
		return $out;
	}

	/**
	 * Active enrollments whose opening time for an item could fall in the window. A fixed date in
	 * the window concerns every active student; a delay concerns those who enrolled about that
	 * many days before the window (a day either side for time zones). The exact time is checked
	 * by the caller, through the same rule the learning area uses.
	 *
	 * @param int                            $course_id Course.
	 * @param array{date: string, days: int} $item      Item's rule.
	 * @param int                            $from      Window start (exclusive).
	 * @param int                            $to        Window end.
	 * @return \Generator<int, Enrollment>
	 */
	private function candidates( int $course_id, array $item, int $from, int $to ): \Generator {
		global $wpdb;
		$date = '' !== $item['date'] ? \DateTimeImmutable::createFromFormat( '!Y-m-d H:i', $item['date'], wp_timezone() ) : false;
		$all  = false !== $date && $date->getTimestamp() > $from - DAY_IN_SECONDS && $date->getTimestamp() <= $to;
		if ( ! $all && $item['days'] <= 0 ) {
			return;
		}
		// A drip anchor other than the enrollment date (Pro's cohort starts) makes the
		// enrollment date no guide: every active student is checked.
		$all   = $all || has_filter( 'publms_drip_anchor' );
		$low   = $all ? '1970-01-01 00:00:00' : gmdate( 'Y-m-d H:i:s', $from - ( $item['days'] + 1 ) * DAY_IN_SECONDS );
		$high  = $all ? gmdate( 'Y-m-d H:i:s', $to ) : gmdate( 'Y-m-d H:i:s', $to - ( $item['days'] - 1 ) * DAY_IN_SECONDS );
		$after = 0;
		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table; a bounded daily batch.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE course_id = %d AND status = 'active' AND id > %d AND enrolled_at > %s AND enrolled_at <= %s ORDER BY id ASC LIMIT %d", Schema::table( 'enrollments' ), $course_id, $after, $low, $high, self::BATCH ), ARRAY_A );
			$rows = is_array( $rows ) ? $rows : array();
			foreach ( $rows as $row ) {
				$after = (int) $row['id'];
				yield Enrollment::from_row( $row );
			}
			$more = count( $rows ) === self::BATCH;
		} while ( $more );
	}
}
