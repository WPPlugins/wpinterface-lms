<?php
/**
 * LearnPress.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Migration\Sources;

defined( 'ABSPATH' ) || exit;

/**
 * Reads LearnPress: courses (lp_course) whose curriculum lives in learnpress_sections and
 * learnpress_section_items; lessons (lp_lesson) and quizzes (lp_quiz) whose questions
 * (lp_question, linked by learnpress_quiz_questions) keep their answers in
 * learnpress_question_answers. Enrollment and progress live in learnpress_user_items: a course
 * row per student with item rows under it (parent_id). Reviews are "review" comments with the
 * rating in _lpr_rating.
 */
final class LearnPressSource extends BaseSource {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'learnpress';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return 'LearnPress';
	}

	/**
	 * {@inheritDoc}
	 */
	public function detected(): bool {
		return $this->has_table( 'learnpress_sections' ) && $this->count() > 0;
	}

	/**
	 * {@inheritDoc}
	 */
	public function count(): int {
		return $this->count_of( 'lp_course' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $offset Offset.
	 * @param int $limit  Limit.
	 */
	public function course_ids( int $offset, int $limit ): array {
		return $this->ids_of( 'lp_course', $offset, $limit );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $course_id Course.
	 */
	public function course( int $course_id ): ?array {
		global $wpdb;
		$post = $this->post( $course_id );
		if ( null === $post || 'lp_course' !== $post->post_type || ! $this->has_table( 'learnpress_sections' ) ) {
			return null;
		}
		$warnings = array();
		$sections = array();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Reading LearnPress's tables.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT section_id, section_name FROM %i WHERE section_course_id = %d ORDER BY section_order, section_id', $wpdb->prefix . 'learnpress_sections', $course_id ) );
		foreach ( is_array( $rows ) ? $rows : array() as $section ) {
			$ids   = $wpdb->get_col( $wpdb->prepare( 'SELECT item_id FROM %i WHERE section_id = %d ORDER BY item_order, section_item_id', $wpdb->prefix . 'learnpress_section_items', (int) $section->section_id ) );
			$items = array();
			foreach ( is_array( $ids ) ? $ids : array() as $id ) {
				$item = $this->post( (int) $id );
				if ( null === $item ) {
					continue;
				}
				if ( 'lp_lesson' === $item->post_type ) {
					$items[] = $this->lesson( $item );
				} elseif ( 'lp_quiz' === $item->post_type ) {
					$items[] = $this->quiz( $item, $warnings );
				}
			}
			$sections[] = array(
				'title' => (string) $section->section_name,
				'items' => $items,
			);
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
		$price = (float) $this->meta( $course_id, '_lp_price' );
		$sale  = (float) $this->meta( $course_id, '_lp_sale_price' );
		$level = (string) $this->meta( $course_id, '_lp_level' );
		return array(
			'title'      => (string) $post->post_title,
			'content'    => (string) $post->post_content,
			'excerpt'    => (string) $post->post_excerpt,
			'status'     => (string) $post->post_status,
			'author'     => (int) $post->post_author,
			'date'       => (string) $post->post_date,
			'thumbnail'  => (int) get_post_thumbnail_id( $course_id ),
			'categories' => $this->terms( $course_id, 'course_category' ),
			'tags'       => $this->terms( $course_id, 'course_tag' ),
			'level'      => in_array( $level, array( '', 'all' ), true ) ? '' : ucfirst( $level ),
			'settings'   => array(
				'enrollment_mode'  => $price > 0 ? 'paid' : 'free',
				'price'            => $price > 0 ? number_format( $price, 2, '.', '' ) : '',
				'sale_price'       => $price > 0 && $sale > 0 && $sale < $price ? number_format( $sale, 2, '.', '' ) : '',
				'duration_minutes' => self::minutes( (string) $this->meta( $course_id, '_lp_duration' ) ),
				'max_students'     => (int) $this->meta( $course_id, '_lp_max_students' ),
			),
			'sections'   => $sections,
			'warnings'   => $warnings,
		);
	}

	/**
	 * Minutes from a LearnPress duration such as "10 week" or "45 minute".
	 *
	 * @param string $duration Duration.
	 */
	private static function minutes( string $duration ): int {
		if ( ! preg_match( '/^\s*(\d+)\s*(minute|hour|day|week)?/i', $duration, $match ) ) {
			return 0;
		}
		$unit = array(
			'minute' => 1,
			'hour'   => 60,
			'day'    => 1440,
			'week'   => 10080,
		)[ strtolower( $match[2] ?? 'minute' ) ] ?? 1;
		return min( 100000, (int) $match[1] * $unit );
	}

	/**
	 * A lesson.
	 *
	 * @param \stdClass $post Post.
	 * @return array<string, mixed>
	 */
	private function lesson( \stdClass $post ): array {
		$id = (int) $post->ID;
		return array(
			'id'       => $id,
			'type'     => 'lesson',
			'title'    => (string) $post->post_title,
			'content'  => (string) $post->post_content,
			'status'   => (string) $post->post_status,
			'preview'  => 'yes' === $this->meta( $id, '_lp_preview' ),
			'settings' => array(
				'duration_minutes' => self::minutes( (string) $this->meta( $id, '_lp_duration' ) ),
			),
		);
	}

	/**
	 * A quiz and its questions.
	 *
	 * @param \stdClass    $post     Quiz.
	 * @param list<string> $warnings Warnings, added to.
	 * @return array<string, mixed>
	 */
	private function quiz( \stdClass $post, array &$warnings ): array {
		$id = (int) $post->ID;
		return array(
			'id'        => $id,
			'type'      => 'quiz',
			'title'     => (string) $post->post_title,
			'content'   => (string) $post->post_content,
			'status'    => (string) $post->post_status,
			'settings'  => array(
				'passing_grade'    => (int) ( '' !== (string) $this->meta( $id, '_lp_passing_grade' ) ? $this->meta( $id, '_lp_passing_grade' ) : 80 ),
				'time_limit'       => self::minutes( (string) $this->meta( $id, '_lp_duration' ) ),
				'attempts_allowed' => max( 0, (int) $this->meta( $id, '_lp_retake_count' ) ) > 0 ? (int) $this->meta( $id, '_lp_retake_count' ) + 1 : 0,
			),
			'questions' => $this->questions( $id, $warnings ),
		);
	}

	/**
	 * A quiz's questions.
	 *
	 * @param int          $quiz_id  Quiz.
	 * @param list<string> $warnings Warnings, added to.
	 * @return list<array<string, mixed>>
	 */
	private function questions( int $quiz_id, array &$warnings ): array {
		global $wpdb;
		if ( ! $this->has_table( 'learnpress_quiz_questions' ) ) {
			return array();
		}
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Reading LearnPress's tables.
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT question_id FROM %i WHERE quiz_id = %d ORDER BY question_order, quiz_question_id', $wpdb->prefix . 'learnpress_quiz_questions', $quiz_id ) );
		$out = array();
		foreach ( is_array( $ids ) ? $ids : array() as $qid ) {
			$post = $this->post( (int) $qid );
			if ( null === $post ) {
				continue;
			}
			$type    = (string) $this->meta( (int) $qid, '_lp_type' );
			$answers = $wpdb->get_results( $wpdb->prepare( 'SELECT title, is_true FROM %i WHERE question_id = %d ORDER BY `order`, question_answer_id', $wpdb->prefix . 'learnpress_question_answers', (int) $qid ) );
			$rows    = array();
			foreach ( is_array( $answers ) ? $answers : array() as $answer ) {
				$rows[] = array(
					'text'    => wp_strip_all_tags( (string) $answer->title ),
					'correct' => 'yes' === $answer->is_true,
				);
			}
			$base = array(
				'title'       => wp_strip_all_tags( (string) $post->post_title ),
				'content'     => (string) $post->post_content,
				'points'      => (float) $this->meta( (int) $qid, '_lp_mark' ) > 0 ? (float) $this->meta( (int) $qid, '_lp_mark' ) : 1,
				'explanation' => wp_strip_all_tags( (string) $this->meta( (int) $qid, '_lp_explanation' ) ),
			);
			if ( 'true_or_false' === $type ) {
				$true = true;
				foreach ( $rows as $i => $row ) {
					if ( $row['correct'] ) {
						$true = 0 === $i || 'true' === strtolower( $row['text'] );
					}
				}
				$out[] = $base + array(
					'type'    => 'true_false',
					'options' => array(),
					'answer'  => array( 'correct' => $true ),
				);
			} elseif ( in_array( $type, array( 'single_choice', 'multi_choice' ), true ) ) {
				list( $choices, $correct ) = self::choices( $rows );
				$single                    = 'single_choice' === $type;
				$out[]                     = $base + array(
					'type'    => $single ? 'single_choice' : 'multiple_choice',
					'options' => array( 'choices' => $choices ),
					'answer'  => array( 'correct' => $single ? ( $correct[0] ?? '' ) : $correct ),
				);
			} else {
				/* translators: 1: question type, 2: question title. */
				$warnings[] = sprintf( __( 'Skipped a %1$s question (“%2$s”): it has no equivalent.', 'wpinterface-lms' ), $type, (string) $post->post_title );
			}//end if
		}//end foreach
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
		return $out;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $course_id Course.
	 */
	public function enrollments( int $course_id ): array {
		global $wpdb;
		if ( ! $this->has_table( 'learnpress_user_items' ) ) {
			return array();
		}
		$table = $wpdb->prefix . 'learnpress_user_items';
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Reading LearnPress's tables.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT user_item_id, user_id, start_time, end_time, status FROM %i WHERE item_id = %d AND item_type = 'lp_course' AND status IN ( 'enrolled', 'finished', 'purchased' ) ORDER BY user_item_id", $table, $course_id ) );
		$out  = array();
		$seen = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$user = (int) $row->user_id;
			if ( isset( $seen[ $user ] ) ) {
				continue;
			}
			$seen[ $user ] = true;
			$items         = $wpdb->get_col( $wpdb->prepare( "SELECT item_id FROM %i WHERE parent_id = %d AND user_id = %d AND ( ( item_type = 'lp_lesson' AND status = 'completed' ) OR ( item_type = 'lp_quiz' AND graduation = 'passed' ) )", $table, (int) $row->user_item_id, $user ) );
			$end           = (string) $row->end_time;
			$out[]         = array(
				'user_id'         => $user,
				'enrolled_at'     => '' === (string) $row->start_time || str_starts_with( (string) $row->start_time, '0000' ) ? gmdate( 'Y-m-d H:i:s' ) : (string) $row->start_time,
				'completed_at'    => 'finished' === $row->status && '' !== $end && ! str_starts_with( $end, '0000' ) ? $end : null,
				'expires_at'      => null,
				'completed_items' => array_map( 'intval', is_array( $items ) ? $items : array() ),
			);
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
		return $out;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $course_id Course.
	 */
	public function reviews( int $course_id ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT c.user_id, c.comment_content, m.meta_value AS rating FROM {$wpdb->comments} c INNER JOIN {$wpdb->commentmeta} m ON m.comment_id = c.comment_ID AND m.meta_key = '_lpr_rating' WHERE c.comment_type = 'review' AND c.comment_post_ID = %d AND c.comment_approved = '1'", $course_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Reading LearnPress's reviews.
		$out  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$out[] = array(
				'user_id' => (int) $row->user_id,
				'rating'  => (int) $row->rating,
				'content' => (string) $row->comment_content,
			);
		}
		return $out;
	}
}
