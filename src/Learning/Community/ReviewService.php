<?php
/**
 * Course reviews.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Learning\Community;

use PublicLMS\Content\PostTypes;
use PublicLMS\Core\Settings\Options;
use PublicLMS\Learning\EnrollmentRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Ratings and reviews (plan L5): one review per enrolled student per course, which they can
 * update; held for moderation when the site asks for it. The course keeps a summary (average,
 * count, histogram) in _publms_rating, updated whenever a review changes state.
 */
final class ReviewService {

	public const RATING_META  = '_publms_rating';
	public const SUMMARY_META = '_publms_rating_summary';

	public const AVERAGE_META = '_publms_rating_average';

	/**
	 * Constructor.
	 *
	 * @param EnrollmentRepository $enrollments Enrollments.
	 * @param Options              $options     Settings.
	 */
	public function __construct(
		private readonly EnrollmentRepository $enrollments,
		private readonly Options $options
	) {
	}

	/**
	 * Attach hooks.
	 */
	public function hooks(): void {
		add_action( 'wp_set_comment_status', array( $this, 'on_status' ) );
		add_action( 'deleted_comment', array( $this, 'on_status' ) );
	}

	/**
	 * Whether a user may review a course: a student enrolled in it. The REST route checks this
	 * before it runs, and submit() again.
	 *
	 * @param int $user_id   User.
	 * @param int $course_id Course.
	 * @return true|\WP_Error
	 */
	public function may_review( int $user_id, int $course_id ): bool|\WP_Error {
		if ( PostTypes::COURSE !== get_post_type( $course_id ) || 'publish' !== get_post_status( $course_id ) ) {
			return new \WP_Error( 'publms_not_found', __( 'Course not found.', 'wpinterface-lms' ), array( 'status' => 404 ) );
		}
		$enrollment = $this->enrollments->find( $user_id, $course_id );
		if ( $user_id <= 0 || null === $enrollment || ! $enrollment->grants_access() ) {
			return new \WP_Error( 'publms_forbidden', __( 'Only enrolled students can review this course.', 'wpinterface-lms' ), array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * Write or update a review.
	 *
	 * @param int    $user_id   Student.
	 * @param int    $course_id Course.
	 * @param int    $rating    1 to 5.
	 * @param string $text      Review text.
	 * @return array<string, mixed>|\WP_Error The review.
	 */
	public function submit( int $user_id, int $course_id, int $rating, string $text ) {
		$allowed = $this->may_review( $user_id, $course_id );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}
		if ( $rating < 1 || $rating > 5 ) {
			return new \WP_Error( 'publms_rating', __( 'Choose a rating from 1 to 5 stars.', 'wpinterface-lms' ), array( 'status' => 400 ) );
		}
		$text     = trim( wp_kses( $text, array() ) );
		$user     = get_userdata( $user_id );
		$approved = $this->options->get( 'learning', 'reviews_moderation' ) ? 0 : 1;
		$existing = $this->find_by_user( $user_id, $course_id );
		$data     = array(
			'comment_post_ID'      => $course_id,
			'comment_content'      => $text,
			'comment_type'         => CommentTypes::REVIEW,
			'comment_approved'     => $approved,
			'user_id'              => $user_id,
			'comment_author'       => false === $user ? '' : (string) $user->display_name,
			'comment_author_email' => false === $user ? '' : (string) $user->user_email,
		);
		if ( null !== $existing ) {
			wp_update_comment( array( 'comment_ID' => $existing ) + $data );
			$id = $existing;
		} else {
			$id = (int) wp_insert_comment( $data );
		}
		if ( $id <= 0 ) {
			return new \WP_Error( 'publms_db', __( 'The review could not be saved.', 'wpinterface-lms' ), array( 'status' => 500 ) );
		}
		update_comment_meta( $id, self::RATING_META, $rating );
		$this->recount( $course_id );

		/**
		 * Fires after a review is written or updated.
		 *
		 * @since 0.3.0
		 * @param int $id        Comment id.
		 * @param int $course_id Course.
		 * @param int $rating    Rating.
		 */
		do_action( 'publms_review_saved', $id, $course_id, $rating );
		return $this->shape( (array) get_comment( $id, ARRAY_A ) );
	}

	/**
	 * Approved reviews of a course, newest first.
	 *
	 * @param int $course_id Course.
	 * @param int $page      Page.
	 * @param int $per_page  Per page.
	 * @return array{items: list<array<string, mixed>>, total: int}
	 */
	public function list( int $course_id, int $page = 1, int $per_page = 10 ): array {
		$args  = array(
			'post_id' => $course_id,
			'type'    => CommentTypes::REVIEW,
			'status'  => 'approve',
		);
		$total = (int) get_comments( $args + array( 'count' => true ) );
		$rows  = get_comments(
			$args + array(
				'number'  => $per_page,
				'offset'  => max( 0, ( $page - 1 ) * $per_page ),
				'orderby' => 'comment_date_gmt',
				'order'   => 'DESC',
			)
		);
		$items = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			if ( $row instanceof \WP_Comment ) {
				$items[] = $this->shape( $row->to_array() );
			}
		}
		return array(
			'items' => $items,
			'total' => $total,
		);
	}

	/**
	 * A course's rating summary.
	 *
	 * @param int $course_id Course.
	 * @return array{average: float, count: int, histogram: array<int, int>}
	 */
	public function summary( int $course_id ): array {
		$summary = get_post_meta( $course_id, self::SUMMARY_META, true );
		if ( is_array( $summary ) && isset( $summary['average'], $summary['count'] ) ) {
			return $summary;
		}
		return $this->recount( $course_id );
	}

	/**
	 * Recount a course's approved reviews.
	 *
	 * @param int $course_id Course.
	 * @return array{average: float, count: int, histogram: array<int, int>}
	 */
	public function recount( int $course_id ): array {
		global $wpdb;
		$rows      = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- One aggregate per change; stored in post meta.
			$wpdb->prepare(
				"SELECT cm.meta_value FROM {$wpdb->comments} c INNER JOIN {$wpdb->commentmeta} cm ON cm.comment_id = c.comment_ID AND cm.meta_key = %s WHERE c.comment_post_ID = %d AND c.comment_type = %s AND c.comment_approved = '1'",
				self::RATING_META,
				$course_id,
				CommentTypes::REVIEW
			)
		);
		$histogram = array_fill( 1, 5, 0 );
		foreach ( $rows as $value ) {
			$rating = (int) $value;
			if ( $rating >= 1 && $rating <= 5 ) {
				++$histogram[ $rating ];
			}
		}
		$count = array_sum( $histogram );
		$sum   = 0;
		foreach ( $histogram as $stars => $n ) {
			$sum += $stars * $n;
		}
		$summary = array(
			'average'   => $count > 0 ? round( $sum / $count, 2 ) : 0.0,
			'count'     => $count,
			'histogram' => $histogram,
		);
		update_post_meta( $course_id, self::SUMMARY_META, $summary );
		// A plain number too, so course lists can sort by rating.
		update_post_meta( $course_id, self::AVERAGE_META, $summary['average'] );
		return $summary;
	}

	/**
	 * One review in any status, for staff screens.
	 *
	 * @param int $review_id Review.
	 * @return array<string, mixed>|null
	 */
	public function get( int $review_id ): ?array {
		$comment = get_comment( $review_id, ARRAY_A );
		if ( ! is_array( $comment ) || CommentTypes::REVIEW !== ( $comment['comment_type'] ?? '' ) ) {
			return null;
		}
		return $this->shape( $comment ) + array( 'status' => (string) wp_get_comment_status( $review_id ) );
	}

	/**
	 * The comment id of a user's review of a course, or null.
	 *
	 * @param int $user_id   User.
	 * @param int $course_id Course.
	 */
	public function find_by_user( int $user_id, int $course_id ): ?int {
		$ids = get_comments(
			array(
				'post_id' => $course_id,
				'user_id' => $user_id,
				'type'    => CommentTypes::REVIEW,
				'status'  => 'all',
				'fields'  => 'ids',
				'number'  => 1,
			)
		);
		return is_array( $ids ) && array() !== $ids ? (int) $ids[0] : null;
	}

	/**
	 * Recount when a review is approved, unapproved, trashed or deleted.
	 *
	 * @param int|string $comment_id Comment.
	 */
	public function on_status( $comment_id ): void {
		$comment = get_comment( (int) $comment_id );
		if ( $comment instanceof \WP_Comment && CommentTypes::REVIEW === $comment->comment_type ) {
			$this->recount( (int) $comment->comment_post_ID );
		}
	}

	/**
	 * A review as returned to callers.
	 *
	 * @param array<string, mixed> $row Comment fields.
	 * @return array<string, mixed>
	 */
	private function shape( array $row ): array {
		$id = (int) ( $row['comment_ID'] ?? 0 );
		return array(
			'id'       => $id,
			'course'   => (int) ( $row['comment_post_ID'] ?? 0 ),
			'author'   => (string) ( $row['comment_author'] ?? '' ),
			'user_id'  => (int) ( $row['user_id'] ?? 0 ),
			'rating'   => (int) get_comment_meta( $id, self::RATING_META, true ),
			'text'     => (string) ( $row['comment_content'] ?? '' ),
			'date'     => (string) ( $row['comment_date_gmt'] ?? '' ),
			'approved' => '1' === (string) ( $row['comment_approved'] ?? '' ),
		);
	}
}
