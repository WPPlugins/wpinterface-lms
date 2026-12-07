<?php
/**
 * Course announcements.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Learning\Extras;

use PublicLMS\Content\PostTypes;
use PublicLMS\Core\Install\Schema;
use PublicLMS\Learning\Emails\Mailer;
use PublicLMS\Learning\StaffScope;

defined( 'ABSPATH' ) || exit;

/**
 * Plan L9: an instructor posts news to a course; every enrolled student gets a notification at
 * once (one INSERT … SELECT) and, when the email is on, an email sent in batches by WP-Cron so a
 * large course does not slow the request.
 */
final class Announcements {

	public const EMAIL_HOOK  = 'publms_announcement_emails';
	public const EMAIL_BATCH = 50;

	/**
	 * Constructor.
	 *
	 * @param Mailer $mailer Mailer.
	 */
	public function __construct( private readonly Mailer $mailer ) {
	}

	/**
	 * Attach hooks.
	 */
	public function hooks(): void {
		add_action( self::EMAIL_HOOK, array( $this, 'send_batch' ), 10, 2 );
	}

	/**
	 * Post an announcement.
	 *
	 * @param int    $author_id Staff member.
	 * @param int    $course_id Course.
	 * @param string $title     Title.
	 * @param string $content   Text (basic HTML allowed).
	 * @return array<string, mixed>|\WP_Error The announcement.
	 */
	public function create( int $author_id, int $course_id, string $title, string $content ) {
		if ( PostTypes::COURSE !== get_post_type( $course_id ) || ! StaffScope::manages( $author_id, $course_id ) ) {
			return new \WP_Error( 'publms_forbidden', __( 'You can only post announcements to courses you teach.', 'wpinterface-lms' ), array( 'status' => 403 ) );
		}
		$title   = mb_substr( sanitize_text_field( $title ), 0, 255 );
		$content = wp_kses_post( $content );
		if ( '' === $title ) {
			return new \WP_Error( 'publms_title', __( 'Give the announcement a title.', 'wpinterface-lms' ), array( 'status' => 400 ) );
		}
		global $wpdb;
		$now = current_time( 'mysql', true );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Custom tables.
		$wpdb->insert(
			Schema::table( 'announcements' ),
			array(
				'course_id'  => $course_id,
				'author_id'  => $author_id,
				'title'      => $title,
				'content'    => $content,
				'created_at' => $now,
			)
		);
		$id = (int) $wpdb->insert_id;
		// Every student with access hears about it at once.
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO %i ( user_id, type, title, body, link, created_at ) SELECT user_id, 'announcement', %s, %s, %s, %s FROM %i WHERE course_id = %d AND status IN ( 'active', 'completed' ) AND ( expires_at IS NULL OR expires_at > %s )",
				Schema::table( 'notifications' ),
				/* translators: 1: course title, 2: announcement title. */
				mb_substr( sprintf( __( '%1$s: %2$s', 'wpinterface-lms' ), get_the_title( $course_id ), $title ), 0, 255 ),
				mb_substr( wp_strip_all_tags( $content ), 0, 300 ),
				(string) get_permalink( $course_id ),
				$now,
				Schema::table( 'enrollments' ),
				$course_id,
				$now
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
		if ( function_exists( 'wp_cache_supports' ) && wp_cache_supports( 'flush_group' ) ) {
			wp_cache_flush_group( 'publms_unread' );
		}
		wp_schedule_single_event( time(), self::EMAIL_HOOK, array( $id, 0 ) );

		$announcement = $this->get( $id );

		/**
		 * Fires after an announcement is posted.
		 *
		 * @since 0.6.0
		 * @param array<string, mixed> $announcement Announcement.
		 */
		do_action( 'publms_announcement_posted', $announcement );
		return $announcement ?? new \WP_Error( 'publms_db', __( 'The announcement could not be saved.', 'wpinterface-lms' ), array( 'status' => 500 ) );
	}

	/**
	 * Email the next batch of students, then schedule the one after.
	 *
	 * @param int $id     Announcement.
	 * @param int $offset Students already emailed.
	 */
	public function send_batch( $id, $offset ): void {
		global $wpdb;
		$announcement = $this->get( (int) $id );
		if ( null === $announcement ) {
			return;
		}
		$users = $wpdb->get_col( $wpdb->prepare( "SELECT user_id FROM %i WHERE course_id = %d AND status IN ( 'active', 'completed' ) ORDER BY id LIMIT %d OFFSET %d", Schema::table( 'enrollments' ), $announcement['course_id'], self::EMAIL_BATCH, (int) $offset ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table; batched.
		foreach ( is_array( $users ) ? $users : array() as $user ) {
			$this->mailer->send(
				'announcement',
				(int) $user,
				/* translators: 1: course title, 2: announcement title. */
				sprintf( __( '%1$s: %2$s', 'wpinterface-lms' ), $announcement['course'], $announcement['title'] ),
				array(
					'course'  => $announcement['course'],
					'title'   => $announcement['title'],
					'content' => $announcement['content'],
					'author'  => $announcement['author'],
					'url'     => (string) get_permalink( $announcement['course_id'] ),
				)
			);
		}
		if ( is_array( $users ) && count( $users ) === self::EMAIL_BATCH ) {
			wp_schedule_single_event( time() + 30, self::EMAIL_HOOK, array( (int) $id, (int) $offset + self::EMAIL_BATCH ) );
		}
	}

	/**
	 * One announcement.
	 *
	 * @param int $id Id.
	 * @return array<string, mixed>|null
	 */
	public function get( int $id ): ?array {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Schema::table( 'announcements' ), $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
		return is_array( $row ) ? self::row( $row ) : null;
	}

	/**
	 * Announcements of some courses, newest first.
	 *
	 * @param list<int>|null $courses  Courses, or null for all.
	 * @param int            $page     Page.
	 * @param int            $per_page Per page.
	 * @return array{items: list<array<string, mixed>>, total: int}
	 */
	public function query( ?array $courses, int $page = 1, int $per_page = 20 ): array {
		global $wpdb;
		list( $all, $ids ) = StaffScope::sql_args( $courses );
		$table             = Schema::table( 'announcements' );
		$placeholders      = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );
		$offset            = max( 0, ( $page - 1 ) * $per_page );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Custom table; one placeholder per id.
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE ( %d = 1 OR course_id IN ( {$placeholders} ) )", ...array_merge( array( $table, $all ), $ids ) ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE ( %d = 1 OR course_id IN ( {$placeholders} ) ) ORDER BY id DESC LIMIT %d OFFSET %d", ...array_merge( array( $table, $all ), $ids, array( $per_page, $offset ) ) ), ARRAY_A );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
		return array(
			'items' => array_map( array( self::class, 'row' ), is_array( $rows ) ? $rows : array() ),
			'total' => $total,
		);
	}

	/**
	 * The latest announcements of the courses a student is enrolled in.
	 *
	 * @param list<int> $courses Courses.
	 * @param int       $limit   Most to return.
	 * @return list<array<string, mixed>>
	 */
	public function for_courses( array $courses, int $limit = 5 ): array {
		return array() === $courses ? array() : $this->query( $courses, 1, $limit )['items'];
	}

	/**
	 * Delete an announcement.
	 *
	 * @param int $user_id Staff member.
	 * @param int $id      Announcement.
	 * @return true|\WP_Error
	 */
	public function delete( int $user_id, int $id ) {
		$announcement = $this->get( $id );
		if ( null === $announcement ) {
			return new \WP_Error( 'publms_not_found', __( 'Announcement not found.', 'wpinterface-lms' ), array( 'status' => 404 ) );
		}
		if ( ! StaffScope::manages( $user_id, (int) $announcement['course_id'] ) ) {
			return new \WP_Error( 'publms_forbidden', __( 'Sorry, you are not allowed to do that.', 'wpinterface-lms' ), array( 'status' => 403 ) );
		}
		global $wpdb;
		$wpdb->delete( Schema::table( 'announcements' ), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
		return true;
	}

	/**
	 * An announcement for templates and the REST API.
	 *
	 * @param array<string, mixed> $row Row.
	 * @return array<string, mixed>
	 */
	public static function row( array $row ): array {
		$author = get_userdata( (int) $row['author_id'] );
		return array(
			'id'         => (int) $row['id'],
			'course_id'  => (int) $row['course_id'],
			'course'     => get_the_title( (int) $row['course_id'] ),
			'author_id'  => (int) $row['author_id'],
			'author'     => false === $author ? '' : (string) $author->display_name,
			'title'      => (string) $row['title'],
			'content'    => (string) $row['content'],
			'created_at' => (string) $row['created_at'],
		);
	}
}
