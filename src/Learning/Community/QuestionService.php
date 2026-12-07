<?php
/**
 * Course Q&A.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Learning\Community;

use PublicLMS\Learning\AccessPolicy;

defined( 'ABSPATH' ) || exit;

/**
 * Questions and answers inside a course (plan L4). Only people who can learn the course (its
 * students and staff) ask, answer and read; an answer from staff is marked as such; the asker or
 * staff mark a question resolved. A question may point at the item it is about.
 */
final class QuestionService {

	public const ITEM_META     = '_publms_item';
	public const RESOLVED_META = '_publms_resolved';
	public const STAFF_META    = '_publms_staff';

	/**
	 * Constructor.
	 *
	 * @param AccessPolicy $access Access.
	 */
	public function __construct( private readonly AccessPolicy $access ) {
	}

	/**
	 * Ask a question.
	 *
	 * @param int    $user_id   Student.
	 * @param int    $course_id Course.
	 * @param string $text      Question.
	 * @param int    $item_id   The item it is about, or 0.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function ask( int $user_id, int $course_id, string $text, int $item_id = 0 ) {
		$denied = $this->deny( $user_id, $course_id );
		if ( null !== $denied ) {
			return $denied;
		}
		$text = trim( wp_kses( $text, array() ) );
		if ( '' === $text ) {
			return new \WP_Error( 'publms_empty', __( 'Write your question.', 'wpinterface-lms' ), array( 'status' => 400 ) );
		}
		$id = $this->insert( $user_id, $course_id, CommentTypes::QUESTION, $text, 0 );
		if ( $id <= 0 ) {
			return new \WP_Error( 'publms_db', __( 'The question could not be saved.', 'wpinterface-lms' ), array( 'status' => 500 ) );
		}
		if ( $item_id > 0 && (int) get_post_meta( $item_id, \PublicLMS\Content\Meta::COURSE_ID, true ) === $course_id ) {
			update_comment_meta( $id, self::ITEM_META, $item_id );
		}

		/**
		 * Fires after a question is asked.
		 *
		 * @since 0.3.0
		 * @param int $id        Comment id.
		 * @param int $course_id Course.
		 */
		do_action( 'publms_question_asked', $id, $course_id );
		return $this->shape( $id, true );
	}

	/**
	 * Answer a question.
	 *
	 * @param int    $user_id     Author.
	 * @param int    $question_id Question.
	 * @param string $text        Answer.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function answer( int $user_id, int $question_id, string $text ) {
		$allowed = $this->may_answer( $user_id, $question_id );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}
		$course_id = (int) get_comment( $question_id )->comment_post_ID;
		$text      = trim( wp_kses( $text, array() ) );
		if ( '' === $text ) {
			return new \WP_Error( 'publms_empty', __( 'Write your answer.', 'wpinterface-lms' ), array( 'status' => 400 ) );
		}
		$id = $this->insert( $user_id, $course_id, CommentTypes::ANSWER, $text, $question_id );
		if ( $id <= 0 ) {
			return new \WP_Error( 'publms_db', __( 'The answer could not be saved.', 'wpinterface-lms' ), array( 'status' => 500 ) );
		}
		if ( $this->access->is_staff( $user_id, $course_id ) ) {
			update_comment_meta( $id, self::STAFF_META, 1 );
		}

		/**
		 * Fires after a question is answered.
		 *
		 * @since 0.3.0
		 * @param int $id          Answer comment id.
		 * @param int $question_id Question comment id.
		 */
		do_action( 'publms_question_answered', $id, $question_id );
		return $this->shape( $question_id, true );
	}

	/**
	 * Mark a question resolved (or open again): its author or staff.
	 *
	 * @param int  $user_id     User.
	 * @param int  $question_id Question.
	 * @param bool $resolved    Resolved.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function resolve( int $user_id, int $question_id, bool $resolved = true ) {
		$allowed = $this->may_resolve( $user_id, $question_id );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}
		update_comment_meta( $question_id, self::RESOLVED_META, $resolved ? 1 : 0 );
		return $this->shape( $question_id, true );
	}

	/**
	 * The questions of a course with their answers, newest first.
	 *
	 * @param int $user_id   Viewer.
	 * @param int $course_id Course.
	 * @param int $item_id   Only questions about this item; 0 for all.
	 * @return list<array<string, mixed>>|\WP_Error
	 */
	public function list( int $user_id, int $course_id, int $item_id = 0 ) {
		$denied = $this->deny( $user_id, $course_id );
		if ( null !== $denied ) {
			return $denied;
		}
		$args = array(
			'post_id' => $course_id,
			'type'    => CommentTypes::QUESTION,
			'status'  => 'approve',
			'orderby' => 'comment_date_gmt',
			'order'   => 'DESC',
			'number'  => 100,
			'fields'  => 'ids',
		);
		if ( $item_id > 0 ) {
			$args['meta_key']   = self::ITEM_META; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Filtering one course's questions.
			$args['meta_value'] = $item_id; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- As above.
		}
		$ids = get_comments( $args );
		return array_map( fn( $id ): array => $this->shape( (int) $id, true ), is_array( $ids ) ? $ids : array() );
	}

	/**
	 * One question with its answers, for staff screens.
	 *
	 * @param int $question_id Question.
	 * @return array<string, mixed>|null
	 */
	public function get( int $question_id ): ?array {
		$comment = get_comment( $question_id );
		if ( ! $comment instanceof \WP_Comment || CommentTypes::QUESTION !== $comment->comment_type ) {
			return null;
		}
		return $this->shape( $question_id, true ) + array(
			'course_id' => (int) $comment->comment_post_ID,
		);
	}

	/**
	 * Whether a user may read and ask a course's questions: someone who can learn it. The REST
	 * routes check this and the two below before they run; the methods above check again.
	 *
	 * @param int $user_id   User.
	 * @param int $course_id Course.
	 * @return true|\WP_Error
	 */
	public function may_discuss( int $user_id, int $course_id ): bool|\WP_Error {
		return $this->deny( $user_id, $course_id ) ?? true;
	}

	/**
	 * Whether a user may answer a question: someone who can learn its course.
	 *
	 * @param int $user_id     User.
	 * @param int $question_id Question.
	 * @return true|\WP_Error
	 */
	public function may_answer( int $user_id, int $question_id ): bool|\WP_Error {
		$question = self::question( $question_id );
		if ( null === $question ) {
			return self::question_not_found();
		}
		return $this->may_discuss( $user_id, (int) $question->comment_post_ID );
	}

	/**
	 * Whether a user may mark a question resolved: its author, or staff of its course.
	 *
	 * @param int $user_id     User.
	 * @param int $question_id Question.
	 * @return true|\WP_Error
	 */
	public function may_resolve( int $user_id, int $question_id ): bool|\WP_Error {
		$question = self::question( $question_id );
		if ( null === $question ) {
			return self::question_not_found();
		}
		if ( $user_id <= 0 || ( (int) $question->user_id !== $user_id && ! $this->access->is_staff( $user_id, (int) $question->comment_post_ID ) ) ) {
			return new \WP_Error( 'publms_forbidden', __( 'Sorry, you are not allowed to do that.', 'wpinterface-lms' ), array( 'status' => $user_id <= 0 ? 401 : 403 ) );
		}
		return true;
	}

	/**
	 * A question comment, or null.
	 *
	 * @param int $question_id Comment id.
	 */
	private static function question( int $question_id ): ?\WP_Comment {
		$question = get_comment( $question_id );
		return $question instanceof \WP_Comment && CommentTypes::QUESTION === $question->comment_type ? $question : null;
	}

	/**
	 * The error for a missing question.
	 */
	private static function question_not_found(): \WP_Error {
		return new \WP_Error( 'publms_not_found', __( 'Question not found.', 'wpinterface-lms' ), array( 'status' => 404 ) );
	}

	/**
	 * Refuse people who cannot learn the course.
	 *
	 * @param int $user_id   User.
	 * @param int $course_id Course.
	 */
	private function deny( int $user_id, int $course_id ): ?\WP_Error {
		if ( $user_id <= 0 ) {
			return new \WP_Error( 'publms_logged_out', __( 'Log in to join the discussion.', 'wpinterface-lms' ), array( 'status' => 401 ) );
		}
		$decision = $this->access->can_learn( $user_id, $course_id );
		return $decision->granted ? null : new \WP_Error( 'publms_forbidden', $decision->message(), array( 'status' => 403 ) );
	}

	/**
	 * Insert a comment of one of the plugin's types.
	 *
	 * @param int    $user_id   Author.
	 * @param int    $course_id Course.
	 * @param string $type      Type.
	 * @param string $text      Text.
	 * @param int    $parent_id Parent comment.
	 */
	private function insert( int $user_id, int $course_id, string $type, string $text, int $parent_id ): int {
		$user = get_userdata( $user_id );
		return (int) wp_insert_comment(
			array(
				'comment_post_ID'      => $course_id,
				'comment_content'      => $text,
				'comment_type'         => $type,
				'comment_parent'       => $parent_id,
				'comment_approved'     => 1,
				'user_id'              => $user_id,
				'comment_author'       => false === $user ? '' : (string) $user->display_name,
				'comment_author_email' => false === $user ? '' : (string) $user->user_email,
			)
		);
	}

	/**
	 * A question (with its answers when asked) as returned to callers.
	 *
	 * @param int  $id           Comment id.
	 * @param bool $with_answers Include answers.
	 * @return array<string, mixed>
	 */
	private function shape( int $id, bool $with_answers ): array {
		$comment = get_comment( $id );
		if ( ! $comment instanceof \WP_Comment ) {
			return array();
		}
		$out = array(
			'id'       => $id,
			'author'   => (string) $comment->comment_author,
			'user_id'  => (int) $comment->user_id,
			'text'     => (string) $comment->comment_content,
			'date'     => (string) $comment->comment_date_gmt,
			'item'     => (int) get_comment_meta( $id, self::ITEM_META, true ),
			'resolved' => (bool) get_comment_meta( $id, self::RESOLVED_META, true ),
			'staff'    => (bool) get_comment_meta( $id, self::STAFF_META, true ),
		);
		if ( $with_answers ) {
			$answers        = get_comments(
				array(
					'parent'  => $id,
					'type'    => CommentTypes::ANSWER,
					'status'  => 'approve',
					'orderby' => 'comment_date_gmt',
					'order'   => 'ASC',
					'fields'  => 'ids',
				)
			);
			$out['answers'] = array_map( fn( $answer ): array => $this->shape( (int) $answer, false ), is_array( $answers ) ? $answers : array() );
		}
		return $out;
	}
}
