<?php
/**
 * Tutor LMS.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Migration\Sources;

defined( 'ABSPATH' ) || exit;

/**
 * Reads Tutor LMS: courses (post type courses) with topics, lessons, quizzes (questions in
 * tutor_quiz_questions and tutor_quiz_question_answers) and assignments; enrollments (post type
 * tutor_enrolled), completed lessons (user meta _tutor_completed_lesson_id_{id}), passed quizzes
 * (tutor_quiz_attempts), graded assignments, course completions and reviews (comments).
 */
final class TutorSource extends BaseSource {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'tutor';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return 'Tutor LMS';
	}

	/**
	 * {@inheritDoc}
	 */
	public function detected(): bool {
		return $this->count() > 0;
	}

	/**
	 * {@inheritDoc}
	 */
	public function count(): int {
		return $this->count_of( 'courses' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $offset Offset.
	 * @param int $limit  Limit.
	 */
	public function course_ids( int $offset, int $limit ): array {
		return $this->ids_of( 'courses', $offset, $limit );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $course_id Course.
	 */
	public function course( int $course_id ): ?array {
		$post = $this->post( $course_id );
		if ( null === $post || 'courses' !== $post->post_type ) {
			return null;
		}
		$warnings = array();
		$sections = array();
		foreach ( $this->posts( 'topics', $course_id ) as $topic ) {
			$items = array();
			foreach ( array( 'lesson', 'tutor_quiz', 'tutor_assignments' ) as $type ) {
				foreach ( $this->posts( $type, (int) $topic->ID ) as $child ) {
					$items[] = $child;
				}
			}
			usort( $items, static fn( $a, $b ): int => array( (int) $a->menu_order, (int) $a->ID ) <=> array( (int) $b->menu_order, (int) $b->ID ) );
			$rows = array();
			foreach ( $items as $item ) {
				$rows[] = $this->item( $item, $warnings );
			}
			$sections[] = array(
				'title' => (string) $topic->post_title,
				'items' => $rows,
			);
		}
		$settings = (array) $this->meta( $course_id, '_tutor_course_settings' );
		$duration = (array) $this->meta( $course_id, '_course_duration' );
		$level    = (string) $this->meta( $course_id, '_tutor_course_level' );
		return array(
			'title'      => (string) $post->post_title,
			'content'    => (string) $post->post_content,
			'excerpt'    => (string) $post->post_excerpt,
			'status'     => (string) $post->post_status,
			'author'     => (int) $post->post_author,
			'date'       => (string) $post->post_date,
			'thumbnail'  => (int) get_post_thumbnail_id( $course_id ),
			'categories' => $this->terms( $course_id, 'course-category' ),
			'tags'       => $this->terms( $course_id, 'course-tag' ),
			'level'      => '' === $level || 'all_levels' === $level ? '' : ucwords( str_replace( '_', ' ', $level ) ),
			'settings'   => $this->pricing( $course_id ) + array(
				'duration_minutes' => (int) ( $duration['hours'] ?? 0 ) * 60 + (int) ( $duration['minutes'] ?? 0 ),
				'max_students'     => (int) ( $settings['maximum_students'] ?? 0 ),
				'outcomes'         => self::lines( $this->meta( $course_id, '_tutor_course_benefits' ) ),
				'requirements'     => self::lines( $this->meta( $course_id, '_tutor_course_requirements' ) ),
				'audience'         => self::lines( $this->meta( $course_id, '_tutor_course_target_audience' ) ),
				'intro_video'      => self::video_url( (array) $this->meta( $course_id, '_video' ) ),
			),
			'sections'   => $sections,
			'warnings'   => $warnings,
		);
	}

	/**
	 * How the course is sold.
	 *
	 * @param int $course_id Course.
	 * @return array<string, mixed>
	 */
	private function pricing( int $course_id ): array {
		if ( 'paid' !== $this->meta( $course_id, '_tutor_course_price_type' ) ) {
			return array( 'enrollment_mode' => 'free' );
		}
		$product = (int) $this->meta( $course_id, '_tutor_course_product_id' );
		if ( $product > 0 ) {
			return array(
				'enrollment_mode' => 'store',
				'product_id'      => $product,
			);
		}
		$sale = (string) $this->meta( $course_id, 'tutor_course_sale_price' );
		return array(
			'enrollment_mode' => 'paid',
			'price'           => (string) $this->meta( $course_id, 'tutor_course_price' ),
			'sale_price'      => '0' === $sale ? '' : $sale,
		);
	}

	/**
	 * A lesson, quiz or assignment.
	 *
	 * @param \stdClass    $post     Post.
	 * @param list<string> $warnings Warnings, added to.
	 * @return array<string, mixed>
	 */
	private function item( \stdClass $post, array &$warnings ): array {
		$id   = (int) $post->ID;
		$item = array(
			'id'      => $id,
			'title'   => (string) $post->post_title,
			'content' => (string) $post->post_content,
			'status'  => (string) $post->post_status,
		);
		if ( 'lesson' === $post->post_type ) {
			$video   = (array) $this->meta( $id, '_video' );
			$runtime = (array) ( $video['runtime'] ?? array() );
			$source  = (string) ( $video['source'] ?? '' );
			$mode    = array(
				'youtube'      => 'youtube',
				'vimeo'        => 'vimeo',
				'external_url' => 'embed',
				'html5'        => 'self',
			)[ $source ] ?? 'none';
			if ( 'embedded' === $source ) {
				/* translators: %s: lesson title. */
				$warnings[] = sprintf( __( 'Lesson “%s” used embed code; add its video again.', 'wpinterface-lms' ), $post->post_title );
			}
			return $item + array(
				'type'     => 'lesson',
				'preview'  => (bool) $this->meta( $id, '_is_preview' ),
				'settings' => array(
					'video_source'     => $mode,
					'video_url'        => self::video_url( $video ),
					'video_id'         => 'html5' === $source ? (int) ( $video['source_video_id'] ?? 0 ) : 0,
					'duration_minutes' => (int) ( $runtime['hours'] ?? 0 ) * 60 + (int) ( $runtime['minutes'] ?? 0 ),
					'attachments'      => array_map( 'intval', (array) $this->meta( $id, '_tutor_attachments' ) ),
				),
			);
		}//end if
		if ( 'tutor_assignments' === $post->post_type ) {
			$option = (array) $this->meta( $id, 'assignment_option' );
			return $item + array(
				'type'     => 'assignment',
				'settings' => array(
					'max_points'     => (int) ( $option['total_mark'] ?? 10 ),
					'passing_points' => (int) ( $option['pass_mark'] ?? 5 ),
					'allow_files'    => (int) ( $option['upload_files_limit'] ?? 1 ) > 0,
					'max_files'      => max( 1, (int) ( $option['upload_files_limit'] ?? 1 ) ),
					'max_file_mb'    => max( 1, (int) ( $option['upload_file_size_limit'] ?? 2 ) ),
					'allow_text'     => true,
				),
			);
		}
		$option = (array) $this->meta( $id, 'tutor_quiz_option' );
		$limit  = (array) ( $option['time_limit'] ?? array() );
		$factor = array(
			'seconds' => 1 / 60,
			'minutes' => 1,
			'hours'   => 60,
			'days'    => 1440,
			'weeks'   => 10080,
		)[ (string) ( $limit['time_type'] ?? 'minutes' ) ] ?? 1;
		return $item + array(
			'type'      => 'quiz',
			'settings'  => array(
				'time_limit'       => (int) round( (float) ( $limit['time_value'] ?? 0 ) * $factor ),
				'attempts_allowed' => (int) ( $option['attempts_allowed'] ?? 0 ),
				'passing_grade'    => (int) ( $option['passing_grade'] ?? 80 ),
				'questions_shown'  => (int) ( $option['max_questions_for_answer'] ?? 0 ),
				'randomize'        => 'rand' === ( $option['questions_order'] ?? '' ),
			),
			'questions' => $this->questions( $id, $warnings ),
		);
	}

	/**
	 * A quiz's questions in our shapes.
	 *
	 * @param int          $quiz_id  Quiz.
	 * @param list<string> $warnings Warnings, added to.
	 * @return list<array<string, mixed>>
	 */
	private function questions( int $quiz_id, array &$warnings ): array {
		global $wpdb;
		if ( ! $this->has_table( 'tutor_quiz_questions' ) ) {
			return array();
		}
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Reading Tutor's tables.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE quiz_id = %d ORDER BY question_order, question_id', $wpdb->prefix . 'tutor_quiz_questions', $quiz_id ) );
		$out  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$answers  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE belongs_question_id = %d ORDER BY answer_order, answer_id', $wpdb->prefix . 'tutor_quiz_question_answers', (int) $row->question_id ) );
			$answers  = is_array( $answers ) ? $answers : array();
			$question = $this->question( (string) $row->question_type, $answers );
			if ( null === $question ) {
				/* translators: 1: question type, 2: question title. */
				$warnings[] = sprintf( __( 'Skipped a %1$s question (“%2$s”): it has no equivalent.', 'wpinterface-lms' ), (string) $row->question_type, (string) $row->question_title );
				continue;
			}
			$out[] = $question + array(
				'title'       => wp_strip_all_tags( (string) $row->question_title ),
				'content'     => (string) $row->question_description,
				'points'      => (float) $row->question_mark > 0 ? (float) $row->question_mark : 1,
				'explanation' => (string) ( $row->answer_explanation ?? '' ),
			);
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
		return $out;
	}

	/**
	 * One question's type, options and answer.
	 *
	 * @param string          $type    Tutor type.
	 * @param list<\stdClass> $answers Tutor answers.
	 * @return array{type: string, options: array<string, mixed>, answer: array<string, mixed>}|null
	 */
	private function question( string $type, array $answers ): ?array {
		$rows = array_map(
			static fn( \stdClass $a ): array => array(
				'text'    => wp_strip_all_tags( (string) $a->answer_title ),
				'correct' => 1 === (int) $a->is_correct,
			),
			$answers
		);
		switch ( $type ) {
			case 'true_false':
				$true = true;
				foreach ( $answers as $i => $answer ) {
					if ( 1 === (int) $answer->is_correct ) {
						$true = 0 === $i || in_array( strtolower( trim( (string) $answer->answer_title ) ), array( 'true', strtolower( __( 'True', 'wpinterface-lms' ) ) ), true );
					}
				}
				return array(
					'type'    => 'true_false',
					'options' => array(),
					'answer'  => array( 'correct' => $true ),
				);
			case 'single_choice':
			case 'multiple_choice':
				list( $choices, $correct ) = self::choices( $rows );
				return array(
					'type'    => $type,
					'options' => array( 'choices' => $choices ),
					'answer'  => array( 'correct' => 'single_choice' === $type ? ( $correct[0] ?? '' ) : $correct ),
				);
			case 'open_ended':
			case 'short_answer':
				// Both are graded by a person in Tutor; open-ended keeps that.
				return array(
					'type'    => 'open_ended',
					'options' => array(),
					'answer'  => array(),
				);
			case 'fill_in_the_blank':
				$first = $answers[0] ?? null;
				if ( null === $first ) {
					return null;
				}
				$n      = 0;
				$text   = (string) preg_replace_callback(
					'/\{dash\}/',
					static function () use ( &$n ): string {
						++$n;
						return '{{' . $n . '}}';
					},
					(string) $first->answer_title
				);
				$words  = array_map( 'trim', explode( '|', (string) $first->answer_two_gap_match ) );
				$blanks = array();
				foreach ( $words as $i => $word ) {
					$blanks[ (string) ( $i + 1 ) ] = array( $word );
				}
				return array(
					'type'    => 'fill_blanks',
					'options' => array(
						'text'           => wp_strip_all_tags( $text ),
						'case_sensitive' => false,
					),
					'answer'  => array( 'blanks' => $blanks ),
				);
			case 'matching':
			case 'image_matching':
				$pairs = array();
				foreach ( $answers as $i => $answer ) {
					$pairs[] = array(
						'id'       => 'p' . ( $i + 1 ),
						'left'     => 'matching' === $type ? wp_strip_all_tags( (string) $answer->answer_title ) : '',
						'right'    => wp_strip_all_tags( (string) ( 'matching' === $type ? $answer->answer_two_gap_match : $answer->answer_title ) ),
						'image_id' => 'image_matching' === $type ? (int) $answer->image_id : 0,
					);
				}
				return array(
					'type'    => $type,
					'options' => array(
						'pairs'   => $pairs,
						'partial' => true,
					),
					'answer'  => array(),
				);
			case 'image_answering':
				$choices = array();
				$expect  = array();
				foreach ( $answers as $i => $answer ) {
					$id            = self::letter( $i );
					$choices[]     = array(
						'id'       => $id,
						'text'     => '',
						'image_id' => (int) $answer->image_id,
					);
					$expect[ $id ] = array( wp_strip_all_tags( (string) $answer->answer_title ) );
				}
				return array(
					'type'    => 'image_answering',
					'options' => array(
						'choices'        => $choices,
						'case_sensitive' => false,
					),
					'answer'  => array( 'answers' => $expect ),
				);
			case 'ordering':
				list( $choices ) = self::choices( $rows );
				return array(
					'type'    => 'ordering',
					'options' => array(
						'choices' => $choices,
						'partial' => true,
					),
					'answer'  => array(),
				);
		}//end switch
		return null;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $course_id Course.
	 */
	public function enrollments( int $course_id ): array {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Reading Tutor's data.
		$rows      = $wpdb->get_results( $wpdb->prepare( "SELECT post_author, post_date_gmt FROM {$wpdb->posts} WHERE post_type = 'tutor_enrolled' AND post_parent = %d AND post_status = 'completed'", $course_id ) );
		$completed = $wpdb->get_results( $wpdb->prepare( "SELECT user_id, comment_date_gmt FROM {$wpdb->comments} WHERE comment_type = 'course_completed' AND comment_post_ID = %d", $course_id ) );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
		$done = array();
		foreach ( is_array( $completed ) ? $completed : array() as $row ) {
			$done[ (int) $row->user_id ] = (string) $row->comment_date_gmt;
		}
		$out = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$user  = (int) $row->post_author;
			$out[] = array(
				'user_id'         => $user,
				'enrolled_at'     => (string) $row->post_date_gmt,
				'completed_at'    => $done[ $user ] ?? null,
				'expires_at'      => null,
				'completed_items' => $this->completed_items( $user, $course_id ),
			);
		}
		return $out;
	}

	/**
	 * Items a student finished: lessons marked complete, quizzes passed, assignments passed.
	 *
	 * @param int $user_id   Student.
	 * @param int $course_id Course.
	 * @return list<int>
	 */
	private function completed_items( int $user_id, int $course_id ): array {
		global $wpdb;
		$items = array();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Reading Tutor's data.
		$keys = $wpdb->get_col( $wpdb->prepare( "SELECT meta_key FROM {$wpdb->usermeta} WHERE user_id = %d AND meta_key LIKE %s", $user_id, $wpdb->esc_like( '_tutor_completed_lesson_id_' ) . '%' ) );
		foreach ( is_array( $keys ) ? $keys : array() as $key ) {
			$items[] = (int) substr( (string) $key, strlen( '_tutor_completed_lesson_id_' ) );
		}
		if ( $this->has_table( 'tutor_quiz_attempts' ) ) {
			$attempts = $wpdb->get_results( $wpdb->prepare( "SELECT quiz_id, MAX( CASE WHEN total_marks > 0 THEN earned_marks / total_marks * 100 ELSE 0 END ) AS best FROM %i WHERE user_id = %d AND course_id = %d AND attempt_status = 'attempt_ended' GROUP BY quiz_id", $wpdb->prefix . 'tutor_quiz_attempts', $user_id, $course_id ) );
			foreach ( is_array( $attempts ) ? $attempts : array() as $attempt ) {
				$pass = (int) ( ( (array) $this->meta( (int) $attempt->quiz_id, 'tutor_quiz_option' ) )['passing_grade'] ?? 80 );
				if ( (float) $attempt->best >= $pass ) {
					$items[] = (int) $attempt->quiz_id;
				}
			}
		}
		$submissions = $wpdb->get_results( $wpdb->prepare( "SELECT c.comment_post_ID AS assignment, m.meta_value AS mark FROM {$wpdb->comments} c INNER JOIN {$wpdb->commentmeta} m ON m.comment_id = c.comment_ID AND m.meta_key = 'assignment_mark' WHERE c.comment_type = 'tutor_assignment' AND c.user_id = %d", $user_id ) );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
		foreach ( is_array( $submissions ) ? $submissions : array() as $row ) {
			$pass = (int) ( ( (array) $this->meta( (int) $row->assignment, 'assignment_option' ) )['pass_mark'] ?? 0 );
			if ( (float) $row->mark >= $pass ) {
				$items[] = (int) $row->assignment;
			}
		}
		return array_values( array_unique( $items ) );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $course_id Course.
	 */
	public function reviews( int $course_id ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT c.user_id, c.comment_content, m.meta_value AS rating FROM {$wpdb->comments} c LEFT JOIN {$wpdb->commentmeta} m ON m.comment_id = c.comment_ID AND m.meta_key = 'tutor_rating' WHERE c.comment_type = 'tutor_course_rating' AND c.comment_post_ID = %d AND c.comment_approved = 'approved'", $course_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Reading Tutor's data.
		$out  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$out[] = array(
				'user_id' => (int) $row->user_id,
				'rating'  => (int) round( (float) $row->rating ),
				'content' => (string) $row->comment_content,
			);
		}
		return $out;
	}

	/**
	 * A video's address from Tutor's video settings.
	 *
	 * @param array<string, mixed> $video Video settings.
	 */
	private static function video_url( array $video ): string {
		return (string) match ( (string) ( $video['source'] ?? '' ) ) {
			'youtube' => $video['source_youtube'] ?? '',
			'vimeo' => $video['source_vimeo'] ?? '',
			'external_url' => $video['source_external_url'] ?? '',
			default => '',
		};
	}
}
