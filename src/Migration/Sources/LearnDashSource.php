<?php
/**
 * LearnDash.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Migration\Sources;

defined( 'ABSPATH' ) || exit;

/**
 * Reads LearnDash: courses (sfwd-courses) with lessons (sfwd-lessons), topics (sfwd-topic) and
 * quizzes (sfwd-quiz). Each LearnDash lesson becomes a section that opens with the lesson itself,
 * followed by its topics and quizzes; course-level quizzes go in a last section. Settings come
 * from the _sfwd-* arrays; choice questions from the learndash_pro_quiz_question table (other
 * types are listed as skipped). Access and progress come from user meta (course_{id}_access_from,
 * _sfwd-course_progress, _sfwd-quizzes, course_completed_{id}).
 */
final class LearnDashSource extends BaseSource {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'learndash';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return 'LearnDash';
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
		return $this->count_of( 'sfwd-courses' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $offset Offset.
	 * @param int $limit  Limit.
	 */
	public function course_ids( int $offset, int $limit ): array {
		return $this->ids_of( 'sfwd-courses', $offset, $limit );
	}

	/**
	 * Children of a course by the course_id (and lesson_id) meta LearnDash keeps on each step.
	 *
	 * @param string $post_type Post type.
	 * @param int    $course_id Course.
	 * @param int    $lesson_id Lesson (0: attached to the course itself).
	 * @return list<\stdClass>
	 */
	private function steps( string $post_type, int $course_id, int $lesson_id ): array {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Reading LearnDash's content.
		$rows = $lesson_id > 0
			? $wpdb->get_results( $wpdb->prepare( "SELECT p.ID, p.post_title, p.post_content, p.post_status, p.menu_order, p.post_type FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} c ON c.post_id = p.ID AND c.meta_key = 'course_id' AND c.meta_value = %d INNER JOIN {$wpdb->postmeta} l ON l.post_id = p.ID AND l.meta_key = 'lesson_id' AND l.meta_value = %d WHERE p.post_type = %s AND p.post_status NOT IN ( 'trash', 'auto-draft' ) ORDER BY p.menu_order, p.ID", $course_id, $lesson_id, $post_type ) )
			: $wpdb->get_results( $wpdb->prepare( "SELECT p.ID, p.post_title, p.post_content, p.post_status, p.menu_order, p.post_type FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} c ON c.post_id = p.ID AND c.meta_key = 'course_id' AND c.meta_value = %d LEFT JOIN {$wpdb->postmeta} l ON l.post_id = p.ID AND l.meta_key = 'lesson_id' WHERE p.post_type = %s AND p.post_status NOT IN ( 'trash', 'auto-draft' ) AND ( l.meta_value IS NULL OR l.meta_value = '0' ) ORDER BY p.menu_order, p.ID", $course_id, $post_type ) );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * A LearnDash settings array.
	 *
	 * @param int    $id   Post.
	 * @param string $type Post type (sfwd-courses, sfwd-lessons, sfwd-quiz).
	 * @return array<string, mixed> Keys without the type prefix.
	 */
	private function settings( int $id, string $type ): array {
		$out = array();
		foreach ( (array) $this->meta( $id, '_' . $type ) as $key => $value ) {
			$out[ (string) preg_replace( '/^' . preg_quote( $type, '/' ) . '_/', '', (string) $key ) ] = $value;
		}
		return $out;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $course_id Course.
	 */
	public function course( int $course_id ): ?array {
		$post = $this->post( $course_id );
		if ( null === $post || 'sfwd-courses' !== $post->post_type ) {
			return null;
		}
		$warnings = array();
		$sections = array();
		foreach ( $this->steps( 'sfwd-lessons', $course_id, 0 ) as $lesson ) {
			$items = array( $this->lesson( $lesson ) );
			foreach ( $this->steps( 'sfwd-topic', $course_id, (int) $lesson->ID ) as $topic ) {
				$items[] = $this->lesson( $topic );
			}
			foreach ( $this->steps( 'sfwd-quiz', $course_id, (int) $lesson->ID ) as $quiz ) {
				$items[] = $this->quiz( $quiz, $warnings );
			}
			$sections[] = array(
				'title' => (string) $lesson->post_title,
				'items' => $items,
			);
		}
		$finals = array();
		foreach ( $this->steps( 'sfwd-quiz', $course_id, 0 ) as $quiz ) {
			$finals[] = $this->quiz( $quiz, $warnings );
		}
		if ( array() !== $finals ) {
			$sections[] = array(
				'title' => __( 'Final quiz', 'wpinterface-lms' ),
				'items' => $finals,
			);
		}
		$settings = $this->settings( $course_id, 'sfwd-courses' );
		$type     = (string) ( $settings['course_price_type'] ?? 'open' );
		$mode     = array(
			'paynow'    => 'paid',
			'subscribe' => 'paid',
			'closed'    => 'closed',
		)[ $type ] ?? 'free';
		if ( 'subscribe' === $type ) {
			$warnings[] = __( 'A subscription course was brought over as a one-time purchase.', 'wpinterface-lms' );
		}
		return array(
			'title'      => (string) $post->post_title,
			'content'    => (string) $post->post_content,
			'excerpt'    => (string) $post->post_excerpt,
			'status'     => (string) $post->post_status,
			'author'     => (int) $post->post_author,
			'date'       => (string) $post->post_date,
			'thumbnail'  => (int) get_post_thumbnail_id( $course_id ),
			'categories' => $this->terms( $course_id, 'ld_course_category' ),
			'tags'       => $this->terms( $course_id, 'ld_course_tag' ),
			'level'      => '',
			'settings'   => array(
				'enrollment_mode' => $mode,
				'price'           => 'paid' === $mode ? (string) preg_replace( '/[^0-9.]/', '', (string) ( $settings['course_price'] ?? '' ) ) : '',
				'access_days'     => (int) ( $settings['expire_access_days'] ?? 0 ),
				'drip'            => 'on' === ( $settings['course_disable_lesson_progression'] ?? '' ) ? 'none' : 'sequential',
			),
			'sections'   => $sections,
			'warnings'   => $warnings,
		);
	}

	/**
	 * A lesson or topic as a lesson.
	 *
	 * @param \stdClass $post Post.
	 * @return array<string, mixed>
	 */
	private function lesson( \stdClass $post ): array {
		$settings = $this->settings( (int) $post->ID, (string) $post->post_type );
		$video    = (string) ( $settings['lesson_video_url'] ?? ( $settings['topic_video_url'] ?? '' ) );
		return array(
			'id'       => (int) $post->ID,
			'type'     => 'lesson',
			'title'    => (string) $post->post_title,
			'content'  => (string) $post->post_content,
			'status'   => (string) $post->post_status,
			'preview'  => 'on' === ( $settings['sample_lesson'] ?? '' ),
			'settings' => array(
				'video_source' => '' === $video ? 'none' : ( str_contains( $video, 'youtu' ) ? 'youtube' : ( str_contains( $video, 'vimeo' ) ? 'vimeo' : 'embed' ) ),
				'video_url'    => filter_var( $video, FILTER_VALIDATE_URL ) ? $video : '',
			),
		);
	}

	/**
	 * A quiz and its choice questions.
	 *
	 * @param \stdClass    $post     Quiz.
	 * @param list<string> $warnings Warnings, added to.
	 * @return array<string, mixed>
	 */
	private function quiz( \stdClass $post, array &$warnings ): array {
		$settings = $this->settings( (int) $post->ID, 'sfwd-quiz' );
		return array(
			'id'        => (int) $post->ID,
			'type'      => 'quiz',
			'title'     => (string) $post->post_title,
			'content'   => (string) $post->post_content,
			'status'    => (string) $post->post_status,
			'settings'  => array(
				'passing_grade' => (int) ( $settings['passingpercentage'] ?? 80 ),
			),
			'questions' => $this->questions( (int) ( $settings['quiz_pro'] ?? 0 ), (string) $post->post_title, $warnings ),
		);
	}

	/**
	 * Choice questions of a LearnDash pro quiz. Answers are stored as serialised objects; they are
	 * read without loading any class (allowed_classes false), from their private properties.
	 *
	 * @param int          $pro_id   Pro quiz id.
	 * @param string       $quiz     Quiz title, for warnings.
	 * @param list<string> $warnings Warnings, added to.
	 * @return list<array<string, mixed>>
	 */
	private function questions( int $pro_id, string $quiz, array &$warnings ): array {
		global $wpdb;
		if ( $pro_id <= 0 || ! $this->has_table( 'learndash_pro_quiz_question' ) ) {
			return array();
		}
		$rows    = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE quiz_id = %d ORDER BY sort, id', $wpdb->prefix . 'learndash_pro_quiz_question', $pro_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Reading LearnDash's table.
		$out     = array();
		$skipped = 0;
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$type = (string) $row->answer_type;
			if ( ! in_array( $type, array( 'single', 'multiple' ), true ) ) {
				++$skipped;
				continue;
			}
			$answers                   = self::answers( (string) $row->answer_data );
			list( $choices, $correct ) = self::choices( $answers );
			$out[]                     = array(
				'type'    => 'single' === $type ? 'single_choice' : 'multiple_choice',
				'title'   => wp_strip_all_tags( (string) ( '' !== (string) $row->question ? $row->question : $row->title ) ),
				'points'  => (float) $row->points > 0 ? (float) $row->points : 1,
				'options' => array( 'choices' => $choices ),
				'answer'  => array( 'correct' => 'single' === $type ? ( $correct[0] ?? '' ) : $correct ),
			);
		}//end foreach
		if ( $skipped > 0 ) {
			/* translators: 1: number of questions, 2: quiz title. */
			$warnings[] = sprintf( _n( '%1$d question in “%2$s” has a type without an equivalent and was skipped.', '%1$d questions in “%2$s” have types without an equivalent and were skipped.', $skipped, 'wpinterface-lms' ), $skipped, $quiz );
		}
		return $out;
	}

	/**
	 * Answers from LearnDash's serialised answer objects, read as text: each object holds an
	 * _answer string and a _correct flag. Nothing is unserialised, so no class can be loaded.
	 *
	 * @param string $data Serialised answers.
	 * @return list<array{text: string, correct: bool}>
	 */
	public static function answers( string $data ): array {
		$answer  = "\0*\0_answer\";";
		$correct = "\0*\0_correct\";";
		$out     = array();
		$at      = strpos( $data, $answer );
		while ( false !== $at ) {
			$pos = $at + strlen( $answer );
			$at  = false;
			if ( ! preg_match( '/\Gs:(\d+):"/', $data, $match, 0, $pos ) ) {
				break;
			}
			$text = substr( $data, $pos + strlen( $match[0] ), (int) $match[1] );
			$pos += strlen( $match[0] ) + (int) $match[1];
			$next = strpos( $data, $answer, $pos );
			$at   = $next;
			$flag = strpos( $data, $correct, $pos );
			$yes  = false;
			if ( false !== $flag && ( false === $next || $flag < $next ) ) {
				$yes = 1 === preg_match( '/\Gb:1;/', $data, $unused, 0, $flag + strlen( $correct ) );
			}
			$out[] = array(
				'text'    => wp_strip_all_tags( $text ),
				'correct' => $yes,
			);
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
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Reading LearnDash's user data.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT user_id, meta_value FROM {$wpdb->usermeta} WHERE meta_key = %s", 'course_' . $course_id . '_access_from' ) );
		$out  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$user     = (int) $row->user_id;
			$progress = (array) get_user_meta( $user, '_sfwd-course_progress', true );
			$mine     = (array) ( $progress[ $course_id ] ?? array() );
			$items    = array_map( 'intval', array_keys( array_filter( (array) ( $mine['lessons'] ?? array() ) ) ) );
			foreach ( (array) ( $mine['topics'] ?? array() ) as $topics ) {
				$items = array_merge( $items, array_map( 'intval', array_keys( array_filter( (array) $topics ) ) ) );
			}
			foreach ( (array) get_user_meta( $user, '_sfwd-quizzes', true ) as $attempt ) {
				if ( is_array( $attempt ) && (int) ( $attempt['course'] ?? 0 ) === $course_id && ! empty( $attempt['pass'] ) ) {
					$items[] = (int) $attempt['quiz'];
				}
			}
			$completed = (int) get_user_meta( $user, 'course_completed_' . $course_id, true );
			$out[]     = array(
				'user_id'         => $user,
				'enrolled_at'     => gmdate( 'Y-m-d H:i:s', (int) $row->meta_value > 0 ? (int) $row->meta_value : time() ),
				'completed_at'    => $completed > 0 ? gmdate( 'Y-m-d H:i:s', $completed ) : null,
				'expires_at'      => null,
				'completed_items' => array_values( array_unique( $items ) ),
			);
		}//end foreach
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
		return $out;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $course_id Course.
	 */
	public function reviews( int $course_id ): array {
		unset( $course_id );
		return array();
	}
}
