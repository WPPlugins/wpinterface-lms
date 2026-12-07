<?php
/**
 * LifterLMS.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Migration\Sources;

defined( 'ABSPATH' ) || exit;

/**
 * Reads LifterLMS: courses (course) with sections (section, linked by _llms_parent_course) and
 * lessons (lesson, linked by _llms_parent_section), each ordered by _llms_order. A lesson's quiz
 * (llms_quiz) follows it in the same section; its questions (llms_question) keep their choices in
 * _llms_choice_* meta. Prices come from access plans (llms_access_plan). Enrollment and progress
 * live in lifterlms_user_postmeta (_status, _start_date, _is_complete); passed quizzes in
 * lifterlms_quiz_attempts.
 */
final class LifterSource extends BaseSource {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'lifterlms';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return 'LifterLMS';
	}

	/**
	 * {@inheritDoc}
	 */
	public function detected(): bool {
		return $this->has_table( 'lifterlms_user_postmeta' ) && $this->count() > 0;
	}

	/**
	 * {@inheritDoc}
	 */
	public function count(): int {
		return $this->count_of( 'course' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $offset Offset.
	 * @param int $limit  Limit.
	 */
	public function course_ids( int $offset, int $limit ): array {
		return $this->ids_of( 'course', $offset, $limit );
	}

	/**
	 * Posts of a type linked to a parent by a meta key, in _llms_order.
	 *
	 * @param string $post_type Post type.
	 * @param string $key       Parent meta key.
	 * @param int    $parent_id Parent id.
	 * @return list<\stdClass>
	 */
	private function children( string $post_type, string $key, int $parent_id ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT p.ID, p.post_title, p.post_content, p.post_status, p.post_type FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} k ON k.post_id = p.ID AND k.meta_key = %s AND k.meta_value = %d LEFT JOIN {$wpdb->postmeta} o ON o.post_id = p.ID AND o.meta_key = '_llms_order' WHERE p.post_type = %s AND p.post_status NOT IN ( 'trash', 'auto-draft' ) ORDER BY CAST( o.meta_value AS UNSIGNED ), p.ID", $key, $parent_id, $post_type ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Reading LifterLMS's content.
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $course_id Course.
	 */
	public function course( int $course_id ): ?array {
		$post = $this->post( $course_id );
		if ( null === $post || 'course' !== $post->post_type ) {
			return null;
		}
		$warnings = array();
		$sections = array();
		foreach ( $this->children( 'section', '_llms_parent_course', $course_id ) as $section ) {
			$items = array();
			foreach ( $this->children( 'lesson', '_llms_parent_section', (int) $section->ID ) as $lesson ) {
				$items[] = $this->lesson( $lesson );
				$quiz    = (int) $this->meta( (int) $lesson->ID, '_llms_quiz' );
				$row     = $quiz > 0 ? $this->post( $quiz ) : null;
				if ( null !== $row && 'llms_quiz' === $row->post_type ) {
					$items[] = $this->quiz( $row, $warnings );
				}
			}
			$sections[] = array(
				'title' => (string) $section->post_title,
				'items' => $items,
			);
		}
		$price = $this->price( $course_id );
		$level = $this->terms( $course_id, 'course_difficulty' );
		return array(
			'title'      => (string) $post->post_title,
			'content'    => (string) $post->post_content,
			'excerpt'    => (string) $post->post_excerpt,
			'status'     => (string) $post->post_status,
			'author'     => (int) $post->post_author,
			'date'       => (string) $post->post_date,
			'thumbnail'  => (int) get_post_thumbnail_id( $course_id ),
			'categories' => $this->terms( $course_id, 'course_cat' ),
			'tags'       => $this->terms( $course_id, 'course_tag' ),
			'level'      => $level[0] ?? '',
			'settings'   => array(
				'enrollment_mode' => null === $price ? 'free' : 'paid',
				'price'           => $price ?? '',
				'max_students'    => 'yes' === $this->meta( $course_id, '_llms_enable_capacity' ) ? (int) $this->meta( $course_id, '_llms_capacity' ) : 0,
				'intro_video'     => filter_var( (string) $this->meta( $course_id, '_llms_video_embed' ), FILTER_VALIDATE_URL ) ? (string) $this->meta( $course_id, '_llms_video_embed' ) : '',
			),
			'sections'   => $sections,
			'warnings'   => $warnings,
		);
	}

	/**
	 * The lowest one-time price among the course's access plans; null when a plan is free or
	 * there is none.
	 *
	 * @param int $course_id Course.
	 */
	private function price( int $course_id ): ?string {
		$lowest = null;
		foreach ( $this->children( 'llms_access_plan', '_llms_product_id', $course_id ) as $plan ) {
			$amount = (float) $this->meta( (int) $plan->ID, '_llms_price' );
			if ( 'yes' === $this->meta( (int) $plan->ID, '_llms_is_free' ) || $amount <= 0 ) {
				return null;
			}
			$lowest = null === $lowest ? $amount : min( $lowest, $amount );
		}
		return null === $lowest ? null : number_format( $lowest, 2, '.', '' );
	}

	/**
	 * A lesson.
	 *
	 * @param \stdClass $post Post.
	 * @return array<string, mixed>
	 */
	private function lesson( \stdClass $post ): array {
		$id    = (int) $post->ID;
		$video = (string) $this->meta( $id, '_llms_video_embed' );
		return array(
			'id'       => $id,
			'type'     => 'lesson',
			'title'    => (string) $post->post_title,
			'content'  => (string) $post->post_content,
			'status'   => (string) $post->post_status,
			'preview'  => 'yes' === $this->meta( $id, '_llms_free_lesson' ),
			'settings' => array(
				'video_source' => '' === $video ? 'none' : ( str_contains( $video, 'youtu' ) ? 'youtube' : ( str_contains( $video, 'vimeo' ) ? 'vimeo' : 'embed' ) ),
				'video_url'    => filter_var( $video, FILTER_VALIDATE_URL ) ? $video : '',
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
				'passing_grade'    => (int) ( '' !== (string) $this->meta( $id, '_llms_passing_percent' ) ? $this->meta( $id, '_llms_passing_percent' ) : 65 ),
				'attempts_allowed' => 'yes' === $this->meta( $id, '_llms_limit_attempts' ) ? (int) $this->meta( $id, '_llms_allowed_attempts' ) : 0,
				'time_limit'       => 'yes' === $this->meta( $id, '_llms_limit_time' ) ? (int) $this->meta( $id, '_llms_time_limit' ) : 0,
				'randomize'        => 'yes' === $this->meta( $id, '_llms_random_questions' ),
			),
			'questions' => $this->questions( $id, (string) $post->post_title, $warnings ),
		);
	}

	/**
	 * Choice and true/false questions.
	 *
	 * @param int          $quiz_id  Quiz.
	 * @param string       $title    Quiz title, for warnings.
	 * @param list<string> $warnings Warnings, added to.
	 * @return list<array<string, mixed>>
	 */
	private function questions( int $quiz_id, string $title, array &$warnings ): array {
		global $wpdb;
		$out     = array();
		$skipped = 0;
		foreach ( $this->children( 'llms_question', '_llms_parent_id', $quiz_id ) as $post ) {
			$id   = (int) $post->ID;
			$type = (string) $this->meta( $id, '_llms_question_type' );
			if ( ! in_array( $type, array( 'choice', 'true_false' ), true ) ) {
				++$skipped;
				continue;
			}
			$keys = $wpdb->get_col( $wpdb->prepare( "SELECT meta_key FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key LIKE %s ORDER BY meta_id", $id, $wpdb->esc_like( '_llms_choice_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Reading LifterLMS's choices.
			$rows = array();
			foreach ( is_array( $keys ) ? $keys : array() as $key ) {
				$choice = $this->meta( $id, (string) $key );
				if ( is_array( $choice ) ) {
					$rows[ (string) ( $choice['marker'] ?? count( $rows ) ) ] = array(
						'text'    => wp_strip_all_tags( (string) ( $choice['choice'] ?? '' ) ),
						'correct' => ! empty( $choice['correct'] ) && 'no' !== $choice['correct'],
					);
				}
			}
			ksort( $rows );
			$base = array(
				'title'  => wp_strip_all_tags( (string) $post->post_title ),
				'points' => (float) $this->meta( $id, '_llms_points' ) > 0 ? (float) $this->meta( $id, '_llms_points' ) : 1,
			);
			if ( 'true_false' === $type ) {
				$true = true;
				foreach ( array_values( $rows ) as $i => $row ) {
					if ( $row['correct'] ) {
						$true = 0 === $i;
					}
				}
				$out[] = $base + array(
					'type'    => 'true_false',
					'options' => array(),
					'answer'  => array( 'correct' => $true ),
				);
				continue;
			}
			list( $choices, $correct ) = self::choices( array_values( $rows ) );
			$single                    = 'yes' !== $this->meta( $id, '_llms_multi_choices' );
			$out[]                     = $base + array(
				'type'    => $single ? 'single_choice' : 'multiple_choice',
				'options' => array( 'choices' => $choices ),
				'answer'  => array( 'correct' => $single ? ( $correct[0] ?? '' ) : $correct ),
			);
		}//end foreach
		if ( $skipped > 0 ) {
			/* translators: 1: number of questions, 2: quiz title. */
			$warnings[] = sprintf( _n( '%1$d question in “%2$s” has a type without an equivalent and was skipped.', '%1$d questions in “%2$s” have types without an equivalent and were skipped.', $skipped, 'wpinterface-lms' ), $skipped, $title );
		}
		return $out;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $course_id Course.
	 */
	public function enrollments( int $course_id ): array {
		global $wpdb;
		if ( ! $this->has_table( 'lifterlms_user_postmeta' ) ) {
			return array();
		}
		$table = $wpdb->prefix . 'lifterlms_user_postmeta';
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Reading LifterLMS's user data.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT user_id, meta_value, updated_date FROM %i WHERE post_id = %d AND meta_key = '_status' AND meta_value = 'enrolled' ORDER BY meta_id", $table, $course_id ) );
		$ids  = array();
		foreach ( $this->children( 'lesson', '_llms_parent_course', $course_id ) as $lesson ) {
			$ids[] = (int) $lesson->ID;
			$quiz  = (int) $this->meta( (int) $lesson->ID, '_llms_quiz' );
			if ( $quiz > 0 ) {
				$ids[] = $quiz;
			}
		}
		$out = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$user  = (int) $row->user_id;
			$start = (string) $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM %i WHERE user_id = %d AND post_id = %d AND meta_key = '_start_date' ORDER BY meta_id DESC LIMIT 1", $table, $user, $course_id ) );
			$done  = array();
			if ( array() !== $ids ) {
				$item_ids     = array_map( 'intval', $ids );
				$placeholders = implode( ', ', array_fill( 0, count( $item_ids ), '%d' ) );
				// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- One placeholder per id.
				$done = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM %i WHERE user_id = %d AND meta_key = '_is_complete' AND meta_value = 'yes' AND post_id IN ( {$placeholders} )", $table, $user, ...$item_ids ) ) );
				if ( $this->has_table( 'lifterlms_quiz_attempts' ) ) {
					$done = array_merge( $done, array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT quiz_id FROM %i WHERE student_id = %d AND status = 'pass' AND quiz_id IN ( {$placeholders} )", $wpdb->prefix . 'lifterlms_quiz_attempts', $user, ...$item_ids ) ) ) );
				}
				// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
			}
			$completed = (string) $wpdb->get_var( $wpdb->prepare( "SELECT updated_date FROM %i WHERE user_id = %d AND post_id = %d AND meta_key = '_is_complete' AND meta_value = 'yes' ORDER BY meta_id DESC LIMIT 1", $table, $user, $course_id ) );
			$out[]     = array(
				'user_id'         => $user,
				'enrolled_at'     => self::gmt( '' !== $start ? $start : (string) $row->updated_date ) ?? gmdate( 'Y-m-d H:i:s' ),
				'completed_at'    => self::gmt( $completed ),
				'expires_at'      => null,
				'completed_items' => array_values( array_unique( $done ) ),
			);
		}//end foreach
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
		return $out;
	}

	/**
	 * {@inheritDoc} LifterLMS reviews carry no star rating, so none are brought over.
	 *
	 * @param int $course_id Course.
	 */
	public function reviews( int $course_id ): array {
		unset( $course_id );
		return array();
	}
}
