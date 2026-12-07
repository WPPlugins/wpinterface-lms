<?php
/**
 * A student's schedule, on My Learning and as a calendar feed.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Learning\Extras;

use PublicLMS\Content\Curriculum;
use PublicLMS\Content\Meta;
use PublicLMS\Core\PageCache;
use PublicLMS\Frontend\Extras;
use PublicLMS\Learning\Assignments\SubmissionRepository;
use PublicLMS\Learning\Certificates\CertificateService;
use PublicLMS\Learning\EnrollmentRepository;
use PublicLMS\Learning\Rules\CourseRules;
use PublicLMS\Learning\Rules\Drip;

defined( 'ABSPATH' ) || exit;

/**
 * Adoption plan R12. What is coming for a student in the next 30 days, as a dated list in a
 * "Schedule" section of My Learning (no tabs): lessons that open on a schedule, assignments that
 * fall due (until the student hands them in), live sessions and certificates that expire. Pro adds its own dates (cohort starts
 * and ends) through publms_schedule_items. The same dates are offered as a private calendar
 * feed (iCalendar) at an address only the student knows; making a new address stops the old one.
 */
final class Schedule {

	public const TOKEN_META = '_publms_calendar_token';
	public const PARAM      = 'publms_calendar';
	public const SECTION    = 'schedule';
	public const DAYS       = 30;

	/**
	 * Constructor.
	 *
	 * @param EnrollmentRepository $enrollments  Enrollments.
	 * @param Curriculum           $curriculum   Curriculum.
	 * @param CourseRules          $rules        Drip rules.
	 * @param CertificateService   $certificates Certificates.
	 * @param SubmissionRepository $submissions  Assignment submissions.
	 */
	public function __construct(
		private readonly EnrollmentRepository $enrollments,
		private readonly Curriculum $curriculum,
		private readonly CourseRules $rules,
		private readonly CertificateService $certificates,
		private readonly SubmissionRepository $submissions
	) {
	}

	/**
	 * Attach hooks: the section on My Learning, the feed, and the form that makes a new address.
	 */
	public function hooks(): void {
		add_filter( 'publms_student_dashboard_sections', array( $this, 'add_section' ), 5 );
		add_action( 'publms_student_dashboard_section', array( $this, 'section' ), 10, 2 );
		add_action( 'template_redirect', array( $this, 'feed' ), 4 );
		add_action( 'admin_post_publms_calendar_reset', array( $this, 'reset' ) );
	}

	/**
	 * Add "Schedule" after "My courses".
	 *
	 * @param mixed $sections Sections.
	 * @return array<string, mixed>
	 */
	public function add_section( $sections ): array {
		$sections = (array) $sections;
		$out      = array();
		foreach ( $sections as $key => $section ) {
			$out[ $key ] = $section;
			if ( 'courses' === $key ) {
				$out[ self::SECTION ] = array( __( 'Schedule', 'wpinterface-lms' ), 'clock', null );
			}
		}
		if ( ! isset( $out[ self::SECTION ] ) ) {
			$out[ self::SECTION ] = array( __( 'Schedule', 'wpinterface-lms' ), 'clock', null );
		}
		return $out;
	}

	/**
	 * What is coming for a student between two times, soonest first.
	 *
	 * @param int      $user_id Student.
	 * @param int|null $from    Unix time (now).
	 * @param int|null $to      Unix time (in 30 days).
	 * @return list<array{when: int, end: int, kind: string, title: string, course: string, url: string}>
	 */
	public function items( int $user_id, ?int $from = null, ?int $to = null ): array {
		$from  = $from ?? time();
		$to    = $to ?? $from + self::DAYS * DAY_IN_SECONDS;
		$items = array();
		foreach ( $this->enrollments->for_user( $user_id ) as $enrollment ) {
			if ( ! $enrollment->grants_access() || 'completed' === $enrollment->status ) {
				continue;
			}
			$course    = $enrollment->course_id;
			$scheduled = Drip::SCHEDULE === (string) ( Meta::settings( $course )['drip'] ?? Drip::NONE );
			foreach ( $this->curriculum->cached( $course )['sections'] as $section ) {
				foreach ( (array) $section['items'] as $item ) {
					if ( 'publish' !== ( $item['status'] ?? '' ) ) {
						continue;
					}
					$id       = (int) $item['id'];
					$settings = Meta::settings( $id );
					if ( $scheduled ) {
						$opens = $this->rules->unlock_time( $enrollment, $id );
						if ( null !== $opens && $opens > $from && $opens <= $to ) {
							$items[] = self::item( $opens, 0, 'opens', (string) $item['title'], $course, (string) $item['url'] );
						}
					}
					if ( 'assignment' === $item['type'] && (int) ( $settings['due_days'] ?? 0 ) > 0 ) {
						$due = (int) strtotime( $enrollment->enrolled_at . ' UTC' ) + (int) $settings['due_days'] * DAY_IN_SECONDS;
						// Handed in already: no longer due.
						if ( $due > $from && $due <= $to && null === $this->submissions->latest( $user_id, $id ) ) {
							$items[] = self::item( $due, 0, 'due', (string) $item['title'], $course, (string) $item['url'] );
						}
					}
					if ( 'lesson' === $item['type'] ) {
						$live = Extras::live( $id );
						if ( null !== $live && $live['end'] > $from && $live['start'] <= $to ) {
							$items[] = self::item( $live['start'], $live['end'], 'live', (string) $item['title'], $course, (string) $item['url'] );
						}
					}
				}//end foreach
			}//end foreach
		}//end foreach
		foreach ( $this->certificates->for_user( $user_id ) as $certificate ) {
			$expires = '' !== (string) ( $certificate['expires_at'] ?? '' ) ? (int) strtotime( $certificate['expires_at'] . ' UTC' ) : 0;
			if ( $expires > $from && $expires <= $to && '' === (string) ( $certificate['replaced_by'] ?? '' ) ) {
				$items[] = self::item( $expires, 0, 'expires', (string) $certificate['course'], (int) $certificate['course_id'], (string) $certificate['url'] );
			}
		}

		/**
		 * Filters a student's schedule (adoption plan R12). Pro adds cohort dates.
		 *
		 * @since 1.0.0
		 * @param list<array{when: int, end: int, kind: string, title: string, course: string, url: string}> $items   Items.
		 * @param int                                                                                           $user_id Student.
		 * @param int                                                                                           $from    Start, Unix time.
		 * @param int                                                                                           $to      End, Unix time.
		 */
		$items = (array) apply_filters( 'publms_schedule_items', $items, $user_id, $from, $to );
		$items = array_values( array_filter( $items, 'is_array' ) );
		usort( $items, static fn( array $a, array $b ): int => (int) $a['when'] <=> (int) $b['when'] );
		return $items;
	}

	/**
	 * One schedule entry.
	 *
	 * @param int    $when   Unix time.
	 * @param int    $end    Unix time it ends (0: a moment).
	 * @param string $kind   opens, due, live, expires (Pro adds its own).
	 * @param string $title  What.
	 * @param int    $course Course.
	 * @param string $url    Where.
	 * @return array{when: int, end: int, kind: string, title: string, course: string, url: string}
	 */
	public static function item( int $when, int $end, string $kind, string $title, int $course, string $url ): array {
		return array(
			'when'   => $when,
			'end'    => $end,
			'kind'   => $kind,
			'title'  => $title,
			'course' => $course > 0 ? get_the_title( $course ) : '',
			'url'    => $url,
		);
	}

	/**
	 * What an entry is, as the student reads it.
	 *
	 * @param string $kind Kind.
	 */
	public static function label( string $kind ): string {
		$labels = array(
			'opens'   => __( 'Opens', 'wpinterface-lms' ),
			'due'     => __( 'Due', 'wpinterface-lms' ),
			'live'    => __( 'Live session', 'wpinterface-lms' ),
			'expires' => __( 'Certificate expires', 'wpinterface-lms' ),
		);

		/**
		 * Filters the labels of schedule entries by kind (Pro adds its own kinds).
		 *
		 * @since 1.0.0
		 * @param array<string, string> $labels Labels.
		 */
		$labels = (array) apply_filters( 'publms_schedule_labels', $labels );
		return (string) ( $labels[ $kind ] ?? $kind );
	}

	/**
	 * The student's private feed address, made on first use.
	 *
	 * @param int $user_id Student.
	 */
	public static function feed_url( int $user_id ): string {
		$token = (string) get_user_meta( $user_id, self::TOKEN_META, true );
		if ( 1 !== preg_match( '/^[a-zA-Z0-9]{32}\z/', $token ) ) {
			$token = wp_generate_password( 32, false, false );
			update_user_meta( $user_id, self::TOKEN_META, $token );
		}
		return add_query_arg( self::PARAM, $token, home_url( '/' ) );
	}

	/**
	 * Print the Schedule section.
	 *
	 * @param mixed $section Section asked for.
	 * @param mixed $args    Dashboard data.
	 */
	public function section( $section, $args = array() ): void {
		unset( $args );
		if ( self::SECTION !== $section || ! is_user_logged_in() ) {
			return;
		}
		$user  = get_current_user_id();
		$items = $this->items( $user );
		$feed  = self::feed_url( $user );
		$day   = '';
		?>
		<h2 class="publms-app__title"><?php esc_html_e( 'Schedule', 'wpinterface-lms' ); ?></h2>
		<p class="publms-muted"><?php esc_html_e( 'What is coming in your courses over the next 30 days.', 'wpinterface-lms' ); ?></p>
		<?php if ( array() === $items ) : ?>
			<p class="publms-app__empty"><?php esc_html_e( 'Nothing is scheduled for the next 30 days.', 'wpinterface-lms' ); ?></p>
		<?php else : ?>
			<div class="publms-schedule">
				<?php
				foreach ( $items as $item ) :
					$this_day = wp_date( 'Y-m-d', (int) $item['when'] );
					if ( $this_day !== $day ) :
						if ( '' !== $day ) {
							echo '</ul>';
						}
						$day = $this_day;
						?>
						<h3 class="publms-schedule__day"><time datetime="<?php echo esc_attr( $this_day ); ?>"><?php echo esc_html( wp_date( (string) get_option( 'date_format' ), (int) $item['when'] ) ); ?></time></h3>
						<ul class="publms-schedule__list">
					<?php endif; ?>
					<li class="publms-schedule__item">
						<span class="publms-schedule__time"><?php echo esc_html( wp_date( (string) get_option( 'time_format' ), (int) $item['when'] ) ); ?></span>
						<span class="publms-pill"><?php echo esc_html( self::label( (string) $item['kind'] ) ); ?></span>
						<a href="<?php echo esc_url( (string) $item['url'] ); ?>"><?php echo esc_html( (string) $item['title'] ); ?></a>
						<?php if ( '' !== (string) $item['course'] && (string) $item['course'] !== (string) $item['title'] ) : ?>
							<span class="publms-muted"><?php echo esc_html( (string) $item['course'] ); ?></span>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
				</ul>
			</div>
		<?php endif; ?>
		<section class="publms-schedule__feed" aria-labelledby="publms-feed-title">
			<h3 id="publms-feed-title"><?php esc_html_e( 'In your own calendar', 'wpinterface-lms' ); ?></h3>
			<p><?php esc_html_e( 'Add this private address to Google Calendar, Apple Calendar or Outlook as a calendar to subscribe to. It keeps up with your courses. Anyone with the address can see your schedule, so keep it to yourself.', 'wpinterface-lms' ); ?></p>
			<p><input class="publms-input" type="text" readonly value="<?php echo esc_attr( $feed ); ?>" aria-label="<?php esc_attr_e( 'Your calendar address', 'wpinterface-lms' ); ?>"></p>
			<p>
				<a class="publms-button" href="<?php echo esc_url( (string) preg_replace( '#^https?://#', 'webcal://', $feed ) ); ?>"><?php esc_html_e( 'Subscribe', 'wpinterface-lms' ); ?></a>
			</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="publms_calendar_reset">
				<?php wp_nonce_field( 'publms_calendar_reset', '_publms_nonce' ); ?>
				<button type="submit" class="publms-button publms-button--link"><?php esc_html_e( 'Make a new address (the old one stops working)', 'wpinterface-lms' ); ?></button>
			</form>
		</section>
		<?php
	}

	/**
	 * Make a new feed address. Hooked on admin_post_publms_calendar_reset.
	 */
	public function reset(): void {
		$user = get_current_user_id();
		if ( $user <= 0 || ! isset( $_POST['_publms_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['_publms_nonce'] ) ), 'publms_calendar_reset' ) ) {
			wp_die( esc_html__( 'This form expired. Load the page again and retry.', 'wpinterface-lms' ), '', array( 'response' => 403 ) );
		}
		delete_user_meta( $user, self::TOKEN_META );
		self::feed_url( $user );
		$back = wp_get_referer();
		wp_safe_redirect( false !== $back ? $back : home_url( '/' ) );
		exit;
	}

	/**
	 * The calendar feed: ?publms_calendar=TOKEN. Hooked on template_redirect.
	 */
	public function feed(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The token is the key; a feed reader sends no nonce.
		$token = isset( $_GET[ self::PARAM ] ) ? (string) preg_replace( '/[^a-zA-Z0-9]/', '', sanitize_text_field( wp_unslash( (string) $_GET[ self::PARAM ] ) ) ) : '';
		if ( '' === $token ) {
			return;
		}
		PageCache::exclude( 'calendar feed' );
		$body = $this->feed_body( $token );
		if ( null === $body ) {
			status_header( 404 );
			nocache_headers();
			exit;
		}
		nocache_headers();
		header( 'Content-Type: text/calendar; charset=utf-8' );
		header( 'Content-Disposition: inline; filename="schedule.ics"' );
		header( 'X-Robots-Tag: noindex' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Streaming a calendar.
		if ( false !== $out ) {
			fwrite( $out, $body ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- As above.
			fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- As above.
		}
		exit;
	}

	/**
	 * The feed for a token, or null when no student has it.
	 *
	 * @param string $token Token from the address.
	 */
	public function feed_body( string $token ): ?string {
		if ( 1 !== preg_match( '/^[a-zA-Z0-9]{32}\z/', $token ) ) {
			return null;
		}
		$users = get_users(
			array(
				'meta_key'   => self::TOKEN_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One lookup per feed request.
				'meta_value' => $token, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- As above.
				'number'     => 1,
				'fields'     => 'ID',
			)
		);
		if ( array() === $users ) {
			return null;
		}
		return self::ics( $this->items( (int) $users[0], time() - DAY_IN_SECONDS, time() + 90 * DAY_IN_SECONDS ) );
	}

	/**
	 * Schedule entries as an iCalendar document.
	 *
	 * @param list<array{when: int, end: int, kind: string, title: string, course: string, url: string}> $items Items.
	 */
	public static function ics( array $items ): string {
		$escape = static fn( string $text ): string => str_replace( array( '\\', ';', ',', "\r\n", "\n", "\r" ), array( '\\\\', '\\;', '\\,', '\\n', '\\n', '\\n' ), $text );
		$host   = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$lines  = array(
			'BEGIN:VCALENDAR',
			'VERSION:2.0',
			'PRODID:-//WPInterface LMS//Schedule//EN',
			'CALSCALE:GREGORIAN',
			'METHOD:PUBLISH',
			'X-WR-CALNAME:' . $escape( wp_strip_all_tags( get_bloginfo( 'name' ) ) ),
		);
		foreach ( $items as $item ) {
			$start   = (int) $item['when'];
			$end     = (int) $item['end'] > $start ? (int) $item['end'] : $start + 30 * MINUTE_IN_SECONDS;
			$summary = self::label( (string) $item['kind'] ) . ': ' . wp_strip_all_tags( (string) $item['title'] );
			$lines[] = 'BEGIN:VEVENT';
			$lines[] = 'UID:publms-' . md5( $item['kind'] . '|' . $item['url'] . '|' . $start ) . '@' . $host;
			$lines[] = 'DTSTAMP:' . gmdate( 'Ymd\THis\Z' );
			$lines[] = 'DTSTART:' . gmdate( 'Ymd\THis\Z', $start );
			$lines[] = 'DTEND:' . gmdate( 'Ymd\THis\Z', $end );
			$lines[] = 'SUMMARY:' . $escape( $summary );
			$lines[] = 'DESCRIPTION:' . $escape( wp_strip_all_tags( (string) $item['course'] ) . "\n" . (string) $item['url'] );
			$lines[] = 'URL:' . esc_url_raw( (string) $item['url'] );
			$lines[] = 'END:VEVENT';
		}
		$lines[] = 'END:VCALENDAR';
		return implode( "\r\n", $lines ) . "\r\n";
	}
}
