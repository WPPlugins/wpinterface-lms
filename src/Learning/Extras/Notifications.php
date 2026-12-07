<?php
/**
 * In-app notifications.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Learning\Extras;

use PublicLMS\Commerce\Checkout;
use PublicLMS\Commerce\Orders\Order;
use PublicLMS\Commerce\Orders\OrderRepository;
use PublicLMS\Core\Install\Schema;
use PublicLMS\Core\Pages;
use PublicLMS\Learning\Assignments\Submission;
use PublicLMS\Learning\Quiz\Attempt;

defined( 'ABSPATH' ) || exit;

/**
 * Plan L9: what happened that a student should see next time they come back: a new
 * announcement, a grade, an answer to their question, a certificate, an order paid by bank
 * transfer (or another way staff mark paid) that opened its courses, being added to a group. Shown as a count in the
 * learning area and the dashboard, and listed in the dashboard. Kept for 90 days.
 */
final class Notifications {

	public const KEEP_DAYS = 90;

	/**
	 * Attach hooks.
	 */
	public function hooks(): void {
		add_action( 'publms_assignment_graded', array( $this, 'assignment_graded' ) );
		add_action( 'publms_attempt_graded', array( $this, 'attempt_graded' ) );
		add_action( 'publms_question_answered', array( $this, 'question_answered' ), 10, 2 );
		add_action( 'publms_certificate_issued', array( $this, 'certificate_issued' ) );
		add_action( 'publms_order_completed', array( $this, 'order_paid' ) );
		add_action( 'publms_group_member_added', array( $this, 'group_joined' ), 10, 4 );
		add_action( 'publms_maintenance', array( $this, 'prune' ) );
	}

	/**
	 * Add a notification.
	 *
	 * @param int    $user_id User.
	 * @param string $type    Kind (announcement, grade, answer, certificate…).
	 * @param string $title   Title.
	 * @param string $link    Where it leads.
	 * @param string $body    Short text.
	 */
	public function add( int $user_id, string $type, string $title, string $link = '', string $body = '' ): void {
		global $wpdb;
		if ( $user_id <= 0 ) {
			return;
		}
		/**
		 * Filter a notification before it is stored. Return false to skip it.
		 *
		 * @since 0.6.0
		 * @param bool   $send    Whether to store it.
		 * @param int    $user_id User.
		 * @param string $type    Kind.
		 */
		if ( ! apply_filters( 'publms_notify', true, $user_id, $type ) ) {
			return;
		}
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
			Schema::table( 'notifications' ),
			array(
				'user_id'    => $user_id,
				'type'       => sanitize_key( $type ),
				'title'      => mb_substr( wp_strip_all_tags( $title ), 0, 255 ),
				'body'       => mb_substr( wp_strip_all_tags( $body ), 0, 1000 ),
				'link'       => esc_url_raw( $link ),
				'created_at' => current_time( 'mysql', true ),
			)
		);
		wp_cache_delete( $user_id, 'publms_unread' );
	}

	/**
	 * Unread notifications of a user.
	 *
	 * @param int $user_id User.
	 */
	public function unread( int $user_id ): int {
		global $wpdb;
		if ( $user_id <= 0 ) {
			return 0;
		}
		$cached = wp_cache_get( $user_id, 'publms_unread' );
		if ( false !== $cached ) {
			return (int) $cached;
		}
		$count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE user_id = %d AND read_at IS NULL', Schema::table( 'notifications' ), $user_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table; cached.
		wp_cache_set( $user_id, $count, 'publms_unread', 5 * MINUTE_IN_SECONDS );
		return $count;
	}

	/**
	 * A user's notifications, newest first.
	 *
	 * @param int $user_id User.
	 * @param int $limit   Most to return.
	 * @return list<array{id: int, type: string, title: string, body: string, link: string, read: bool, created_at: string}>
	 */
	public function for_user( int $user_id, int $limit = 50 ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, type, title, body, link, read_at, created_at FROM %i WHERE user_id = %d ORDER BY id DESC LIMIT %d', Schema::table( 'notifications' ), $user_id, $limit ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
		$out  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$out[] = array(
				'id'         => (int) $row['id'],
				'type'       => (string) $row['type'],
				'title'      => (string) $row['title'],
				'body'       => (string) $row['body'],
				'link'       => (string) $row['link'],
				'read'       => null !== $row['read_at'],
				'created_at' => (string) $row['created_at'],
			);
		}
		return $out;
	}

	/**
	 * Mark one notification, or all of them, read.
	 *
	 * @param int $user_id User.
	 * @param int $id      Notification, or 0 for all.
	 */
	public function mark_read( int $user_id, int $id = 0 ): void {
		global $wpdb;
		$now = current_time( 'mysql', true );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Custom table.
		if ( $id > 0 ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET read_at = %s WHERE id = %d AND user_id = %d AND read_at IS NULL', Schema::table( 'notifications' ), $now, $id, $user_id ) );
		} else {
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET read_at = %s WHERE user_id = %d AND read_at IS NULL', Schema::table( 'notifications' ), $now, $user_id ) );
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
		wp_cache_delete( $user_id, 'publms_unread' );
	}

	/**
	 * Remove notifications older than KEEP_DAYS. Runs daily.
	 */
	public function prune(): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s', Schema::table( 'notifications' ), gmdate( 'Y-m-d H:i:s', time() - self::KEEP_DAYS * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table; indexed.
	}

	/**
	 * Remove a user's notifications (privacy eraser).
	 *
	 * @param int $user_id User.
	 */
	public function forget_user( int $user_id ): int {
		global $wpdb;
		return (int) $wpdb->delete( Schema::table( 'notifications' ), array( 'user_id' => $user_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
	}

	/**
	 * An assignment was graded.
	 *
	 * @param Submission $submission Submission.
	 */
	public function assignment_graded( Submission $submission ): void {
		/* translators: %s: assignment title. */
		$this->add( $submission->user_id, 'grade', sprintf( __( 'Your work on “%s” was graded', 'wpinterface-lms' ), get_the_title( $submission->assignment_id ) ), (string) get_permalink( $submission->assignment_id ) );
	}

	/**
	 * A quiz with hand-graded answers was graded.
	 *
	 * @param Attempt $attempt Attempt.
	 */
	public function attempt_graded( Attempt $attempt ): void {
		/* translators: %s: quiz title. */
		$this->add( $attempt->user_id, 'grade', sprintf( __( 'Your quiz “%s” was graded', 'wpinterface-lms' ), get_the_title( $attempt->quiz_id ) ), add_query_arg( 'attempt', $attempt->id, (string) get_permalink( $attempt->quiz_id ) ) );
	}

	/**
	 * Someone answered a question.
	 *
	 * @param int $answer_id   Answer.
	 * @param int $question_id Question.
	 */
	public function question_answered( int $answer_id, int $question_id ): void {
		$answer   = get_comment( $answer_id );
		$question = get_comment( $question_id );
		if ( ! $answer instanceof \WP_Comment || ! $question instanceof \WP_Comment || (int) $answer->user_id === (int) $question->user_id ) {
			return;
		}
		/* translators: %s: name of the person who answered. */
		$this->add( (int) $question->user_id, 'answer', sprintf( __( '%s answered your question', 'wpinterface-lms' ), (string) $answer->comment_author ), (string) get_permalink( (int) $question->comment_post_ID ), (string) $answer->comment_content );
	}

	/**
	 * A certificate was issued.
	 *
	 * @param array<string, mixed> $certificate Certificate (CertificateService::find()).
	 */
	public function certificate_issued( $certificate ): void {
		if ( ! is_array( $certificate ) ) {
			return;
		}
		/* translators: %s: course title. */
		$this->add( (int) ( $certificate['user_id'] ?? 0 ), 'certificate', sprintf( __( 'You earned a certificate for “%s”', 'wpinterface-lms' ), get_the_title( (int) ( $certificate['course_id'] ?? 0 ) ) ), (string) ( $certificate['url'] ?? '' ) );
	}

	/**
	 * An order paid outside the site (bank transfer; Pro: by invoice) was marked paid, so its
	 * courses opened while the buyer was away. Orders the buyer finished themselves show their
	 * receipt there and then; renewals and gifts have their own emails.
	 *
	 * @param mixed $order Order.
	 */
	public function order_paid( $order ): void {
		if ( ! $order instanceof Order || $order->user_id <= 0 || get_current_user_id() === $order->user_id ) {
			return;
		}
		// Documented in OrdersController::complete().
		$manual = (array) apply_filters( 'publms_manual_gateways', array( 'offline' ) );
		if ( ! in_array( $order->gateway, $manual, true ) || 'renewal' === $order->extra( 'kind' ) || null !== $order->extra( 'gift' ) ) {
			return;
		}
		$plugin = \PublicLMS\Plugin::instance();
		$names  = array();
		$link   = '';
		if ( null !== $plugin ) {
			$container = $plugin->container();
			if ( $container->has( OrderRepository::class ) ) {
				$names = array_map( static fn( array $item ): string => (string) $item['name'], $container->get( OrderRepository::class )->items( $order->id ) );
			}
			if ( $container->has( Checkout::class ) ) {
				$link = $container->get( Checkout::class )->receipt_url( $order );
			}
		}
		$this->add(
			$order->user_id,
			'order',
			/* translators: %s: order number. */
			sprintf( __( 'Your payment for order #%s arrived', 'wpinterface-lms' ), $order->number() ),
			$link,
			/* translators: %s: names of what was bought. */
			array() !== $names ? sprintf( __( 'It is open now: %s.', 'wpinterface-lms' ), implode( ', ', $names ) ) : ''
		);
	}

	/**
	 * Staff added someone to a group (Pro): a member is enrolled in its courses, a leader can
	 * follow it. Not when people add themselves.
	 *
	 * @param mixed $group_id Group.
	 * @param mixed $user_id  User.
	 * @param mixed $role     member or leader.
	 * @param mixed $group    The group: name and course_ids.
	 */
	public function group_joined( $group_id, $user_id, $role = 'member', $group = array() ): void {
		unset( $group_id );
		$user_id = (int) $user_id;
		$group   = is_array( $group ) ? $group : array();
		if ( $user_id <= 0 || get_current_user_id() === $user_id ) {
			return;
		}
		$name    = (string) ( $group['name'] ?? '' );
		$leader  = 'leader' === $role;
		$courses = array_filter( array_map( static fn( $id ): string => get_the_title( (int) $id ), (array) ( $group['course_ids'] ?? array() ) ) );
		$plugin  = \PublicLMS\Plugin::instance();
		$base    = null !== $plugin && $plugin->container()->has( Pages::class ) ? $plugin->container()->get( Pages::class )->url( Pages::DASHBOARD ) : '';
		$this->add(
			$user_id,
			'group',
			$leader
				/* translators: %s: group name. */
				? sprintf( __( 'You lead the group “%s”', 'wpinterface-lms' ), $name )
				/* translators: %s: group name. */
				: sprintf( __( 'You were added to the group “%s”', 'wpinterface-lms' ), $name ),
			'' === $base ? '' : add_query_arg( 'section', $leader ? 'groups' : 'courses', $base ),
			! $leader && array() !== $courses
				/* translators: %s: course titles. */
				? sprintf( __( 'Your courses: %s.', 'wpinterface-lms' ), implode( ', ', $courses ) )
				: ''
		);
	}
}
