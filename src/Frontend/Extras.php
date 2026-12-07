<?php
/**
 * Notes, bookmarks, notifications and live-lesson calendars on the front end.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Frontend;

use PublicLMS\Content\Meta;
use PublicLMS\Content\PostTypes;
use PublicLMS\Core\Pages;
use PublicLMS\Learning\AccessPolicy;
use PublicLMS\Learning\Enrollment;
use PublicLMS\Learning\EnrollmentRepository;
use PublicLMS\Learning\Extras\Announcements;
use PublicLMS\Learning\Extras\Notes;
use PublicLMS\Learning\Extras\Notifications;

defined( 'ABSPATH' ) || exit;

/**
 * Plan L9 and L10 on the front end. Forms post to admin-post.php with a nonce and work without
 * JavaScript:
 *
 * - publms_note (item_id, note), publms_bookmark (item_id, bookmark);
 * - publms_notifications_read (id, or all).
 *
 * A live lesson's calendar file is ?publms_ics={lesson} for anyone who may open the lesson.
 */
final class Extras {

	/**
	 * Form actions and their methods.
	 */
	public const ACTIONS = array(
		'publms_note'               => 'note',
		'publms_bookmark'           => 'bookmark',
		'publms_notifications_read' => 'read',
	);

	/**
	 * Constructor.
	 *
	 * @param Notes                $notes         Notes.
	 * @param Notifications        $notifications Notifications.
	 * @param Announcements        $announcements Announcements.
	 * @param AccessPolicy         $access        Access.
	 * @param EnrollmentRepository $enrollments   Enrollments.
	 * @param Pages                $pages         The plugin's pages.
	 */
	public function __construct(
		private readonly Notes $notes,
		private readonly Notifications $notifications,
		private readonly Announcements $announcements,
		private readonly AccessPolicy $access,
		private readonly EnrollmentRepository $enrollments,
		private readonly Pages $pages
	) {
	}

	/**
	 * Attach hooks.
	 */
	public function hooks(): void {
		foreach ( array_keys( self::ACTIONS ) as $action ) {
			add_action( 'admin_post_' . $action, array( $this, 'handle' ) );
			add_action( 'admin_post_nopriv_' . $action, array( $this, 'logged_out' ) );
		}
		add_action( 'template_redirect', array( $this, 'calendar' ) );
		add_filter( 'publms_block_data', array( $this, 'dashboard' ), 10, 2 );
		add_filter( 'publms_learning_context', array( $this, 'learning' ), 10, 3 );
	}

	/**
	 * Visitors are sent to log in and come back.
	 */
	public function logged_out(): void {
		wp_safe_redirect( wp_login_url( $this->back_url() ) );
		exit;
	}

	/**
	 * Route a posted form.
	 */
	public function handle(): void {
		$action = (string) preg_replace( '/^admin_post_/', '', sanitize_key( (string) current_action() ) );
		if ( ! isset( self::ACTIONS[ $action ] ) ) {
			wp_die( esc_html__( 'Unknown action.', 'wpinterface-lms' ), '', array( 'response' => 400 ) );
		}
		if ( ! isset( $_POST['_publms_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['_publms_nonce'] ) ), $action ) ) {
			$this->finish( new \WP_Error( 'publms_nonce', __( 'This form expired. Load the page again and retry.', 'wpinterface-lms' ) ), '' );
		}
		$method = self::ACTIONS[ $action ];
		$this->{$method}( get_current_user_id() );
	}

	/**
	 * Save a note.
	 *
	 * @param int $user_id User.
	 */
	private function note( int $user_id ): void {
		$text = isset( $_POST['note'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['note'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in handle().
		$this->finish( $this->notes->save( $user_id, self::posted_int( 'item_id' ), $text ), __( 'Note saved.', 'wpinterface-lms' ) );
	}

	/**
	 * Bookmark an item or remove the bookmark.
	 *
	 * @param int $user_id User.
	 */
	private function bookmark( int $user_id ): void {
		$on = 1 === self::posted_int( 'bookmark' );
		$this->finish( $this->notes->bookmark( $user_id, self::posted_int( 'item_id' ), $on ), $on ? __( 'Bookmarked.', 'wpinterface-lms' ) : __( 'Bookmark removed.', 'wpinterface-lms' ) );
	}

	/**
	 * Mark one notification, or all, read; then follow its link when it has one.
	 *
	 * @param int $user_id User.
	 */
	private function read( int $user_id ): void {
		$id = self::posted_int( 'id' );
		$this->notifications->mark_read( $user_id, $id );
		$link = '';
		if ( $id > 0 ) {
			foreach ( $this->notifications->for_user( $user_id, 200 ) as $row ) {
				if ( $row['id'] === $id ) {
					$link = wp_validate_redirect( $row['link'], '' );
				}
			}
		}
		$this->finish( true, '' === $link && 0 === $id ? __( 'All caught up.', 'wpinterface-lms' ) : '', '' !== $link ? $link : null );
	}

	/**
	 * A live lesson's calendar file (.ics).
	 */
	public function calendar(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A download; access is checked below.
		$lesson = isset( $_GET['publms_ics'] ) ? absint( $_GET['publms_ics'] ) : 0;
		if ( $lesson <= 0 ) {
			return;
		}
		$live = self::live( $lesson );
		if ( null === $live || ! $this->access->can_access_item( get_current_user_id(), $lesson )->granted ) {
			wp_die( esc_html__( 'This live session is not available to you.', 'wpinterface-lms' ), '', array( 'response' => 404 ) );
		}
		$escape = static fn( string $text ): string => str_replace( array( '\\', ';', ',', "\r\n", "\n", "\r" ), array( '\\\\', '\\;', '\\,', '\\n', '\\n', '\\n' ), $text );
		$host   = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$lines  = array(
			'BEGIN:VCALENDAR',
			'VERSION:2.0',
			'PRODID:-//WPInterface LMS//Live lesson//EN',
			'CALSCALE:GREGORIAN',
			'METHOD:PUBLISH',
			'BEGIN:VEVENT',
			'UID:publms-live-' . $lesson . '@' . $host,
			'DTSTAMP:' . gmdate( 'Ymd\THis\Z' ),
			'DTSTART:' . gmdate( 'Ymd\THis\Z', $live['start'] ),
			'DTEND:' . gmdate( 'Ymd\THis\Z', $live['end'] ),
			'SUMMARY:' . $escape( wp_strip_all_tags( get_the_title( $lesson ) ) ),
			'DESCRIPTION:' . $escape( wp_strip_all_tags( get_the_title( (int) get_post_meta( $lesson, Meta::COURSE_ID, true ) ) ) . "\n" . (string) get_permalink( $lesson ) ),
			'URL:' . (string) get_permalink( $lesson ),
			'END:VEVENT',
			'END:VCALENDAR',
		);
		nocache_headers();
		header( 'Content-Type: text/calendar; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="live-lesson-' . $lesson . '.ics"' );
		// A text/calendar download, not HTML: its text fields are escaped for iCalendar above.
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Streaming a download.
		if ( false !== $out ) {
			fwrite( $out, implode( "\r\n", $lines ) . "\r\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- As above.
			fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- As above.
		}
		exit;
	}

	/**
	 * A lesson's live session: start and end timestamps and the meeting link, or null.
	 *
	 * @param int $lesson Lesson.
	 * @return array{start: int, end: int, url: string, minutes: int}|null
	 */
	public static function live( int $lesson ): ?array {
		if ( PostTypes::LESSON !== get_post_type( $lesson ) ) {
			return null;
		}
		$settings = Meta::settings( $lesson );
		$start    = (string) ( $settings['live_start'] ?? '' );
		if ( '' === $start ) {
			return null;
		}
		$time = \DateTimeImmutable::createFromFormat( '!Y-m-d H:i', $start, wp_timezone() );
		if ( false === $time ) {
			return null;
		}
		$minutes = max( 5, (int) ( $settings['live_minutes'] ?? 60 ) );
		return array(
			'start'   => $time->getTimestamp(),
			'end'     => $time->getTimestamp() + $minutes * MINUTE_IN_SECONDS,
			'url'     => (string) ( $settings['live_url'] ?? '' ),
			'minutes' => $minutes,
		);
	}

	/**
	 * The student dashboard: notifications, saved items and announcements.
	 *
	 * @param array<string, mixed>|null $data Data.
	 * @param string                    $name Block.
	 * @return array<string, mixed>|null
	 */
	public function dashboard( $data, string $name ) {
		if ( 'student-dashboard' !== $name || ! is_array( $data ) || null === ( $data['user'] ?? null ) ) {
			return $data;
		}
		$user                  = get_current_user_id();
		$data['notifications'] = $this->notifications->for_user( $user );
		$data['unread']        = $this->notifications->unread( $user );
		$saved                 = array();
		foreach ( $this->notes->for_user( $user ) as $row ) {
			if ( 'publish' !== get_post_status( $row['item_id'] ) ) {
				continue;
			}
			$saved[] = $row + array(
				'title'  => get_the_title( $row['item_id'] ),
				'course' => get_the_title( $row['course_id'] ),
				'url'    => (string) get_permalink( $row['item_id'] ),
			);
		}
		$data['saved']         = $saved;
		$courses               = array_map(
			static fn( Enrollment $e ): int => $e->course_id,
			$this->enrollments->for_user( $user, array( Enrollment::ACTIVE, Enrollment::COMPLETED ) )
		);
		$data['announcements'] = $this->announcements->for_courses( array_values( $courses ), 5 );
		$data['live']          = $this->upcoming_live( array_values( $courses ) );
		return $data;
	}

	/**
	 * Live sessions in the next two weeks across some courses, soonest first.
	 *
	 * @param list<int> $courses Courses.
	 * @return list<array{title: string, course: string, url: string, start: int}>
	 */
	private function upcoming_live( array $courses ): array {
		if ( array() === $courses ) {
			return array();
		}
		$lessons = get_posts(
			array(
				'post_type'      => PostTypes::LESSON,
				'post_status'    => 'publish',
				'fields'         => 'ids',
				'posts_per_page' => 50,
				'no_found_rows'  => true,
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Indexed course id, few results.
					array(
						'key'     => Meta::COURSE_ID,
						'value'   => $courses,
						'compare' => 'IN',
					),
				),
			)
		);
		$now     = time();
		$soon    = array();
		foreach ( $lessons as $lesson ) {
			$live = self::live( (int) $lesson );
			if ( null !== $live && $live['end'] > $now && $live['start'] < $now + 14 * DAY_IN_SECONDS ) {
				$soon[] = array(
					'title'  => get_the_title( (int) $lesson ),
					'course' => get_the_title( (int) get_post_meta( (int) $lesson, Meta::COURSE_ID, true ) ),
					'url'    => (string) get_permalink( (int) $lesson ),
					'start'  => $live['start'],
				);
			}
		}
		usort( $soon, static fn( array $a, array $b ): int => $a['start'] <=> $b['start'] );
		return $soon;
	}

	/**
	 * The learning area: the current item's note and bookmark, and unread notifications.
	 *
	 * @param array<string, mixed> $context Context.
	 * @param int                  $user_id User.
	 * @param int                  $item_id Item.
	 * @return array<string, mixed>
	 */
	public function learning( $context, $user_id, $item_id ): array {
		$context              = (array) $context;
		$context['note']      = $this->notes->get( (int) $user_id, (int) $item_id );
		$context['unread']    = $this->notifications->unread( (int) $user_id );
		$dashboard            = $this->pages->url( Pages::DASHBOARD );
		$context['inbox_url'] = '' !== $dashboard ? add_query_arg( 'section', 'notifications', $dashboard ) : '';
		$context['live']      = self::live( (int) $item_id );
		return $context;
	}

	/**
	 * Redirect with the outcome and stop.
	 *
	 * @param true|\WP_Error $result  Outcome.
	 * @param string         $success Message on success ('' for none).
	 * @param string|null    $to      Destination on success; back by default.
	 * @return never
	 */
	private function finish( $result, string $success, ?string $to = null ) {
		if ( is_wp_error( $result ) ) {
			wp_safe_redirect( Notices::url( $this->back_url(), $result->get_error_message(), 'error' ) );
			exit;
		}
		$url = $to ?? $this->back_url();
		wp_safe_redirect( '' === $success ? $url : Notices::url( $url, $success ) );
		exit;
	}

	/**
	 * The page the form came from, on this site only.
	 */
	private function back_url(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- A destination, validated below.
		$raw = isset( $_REQUEST['redirect_to'] ) ? esc_url_raw( wp_unslash( (string) $_REQUEST['redirect_to'] ) ) : '';
		$url = wp_validate_redirect( $raw, '' );
		$url = '' !== $url ? $url : (string) wp_get_referer();
		return '' !== $url ? $url : home_url( '/' );
	}

	/**
	 * A posted integer.
	 *
	 * @param string $key Field.
	 */
	private static function posted_int( string $key ): int {
		return isset( $_POST[ $key ] ) ? absint( wp_unslash( $_POST[ $key ] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in handle().
	}
}
