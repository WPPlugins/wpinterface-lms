<?php
/**
 * Masteriyo.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Migration\Sources;

defined( 'ABSPATH' ) || exit;

/**
 * Reads Masteriyo: courses (mto-course) with sections (mto-section), lessons (mto-lesson) and
 * quizzes (mto-quiz) whose questions (mto-question) keep their answers as JSON in post_content;
 * enrollments in masteriyo_user_items (item_type user_course); progress in
 * masteriyo_user_activities (a course_progress row with lesson and quiz rows under it); reviews
 * are mto_course_review comments with the rating in comment_karma.
 */
final class MasteriyoSource extends BaseSource {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'masteriyo';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return 'Masteriyo';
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
		return $this->count_of( 'mto-course' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $offset Offset.
	 * @param int $limit  Limit.
	 */
	public function course_ids( int $offset, int $limit ): array {
		return $this->ids_of( 'mto-course', $offset, $limit );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $course_id Course.
	 */
	public function course( int $course_id ): ?array {
		$post = $this->post( $course_id );
		if ( null === $post || 'mto-course' !== $post->post_type ) {
			return null;
		}
		$warnings = array();
		$sections = array();
		foreach ( $this->posts( 'mto-section', $course_id ) as $section ) {
			$items = array_merge( $this->posts( 'mto-lesson', (int) $section->ID ), $this->posts( 'mto-quiz', (int) $section->ID ), $this->posts( 'mto-assignment', (int) $section->ID ) );
			usort( $items, static fn( $a, $b ): int => array( (int) $a->menu_order, (int) $a->ID ) <=> array( (int) $b->menu_order, (int) $b->ID ) );
			$rows = array();
			foreach ( $items as $item ) {
				$rows[] = $this->item( $item, $warnings );
			}
			$sections[] = array(
				'title' => (string) $section->post_title,
				'items' => $rows,
			);
		}
		$paid  = 'paid' === $this->meta( $course_id, '_price_type' ) || ( in_array( $this->meta( $course_id, '_access_mode' ), array( 'one_time', 'recurring' ), true ) && (float) $this->meta( $course_id, '_regular_price' ) > 0 );
		$level = $this->terms( $course_id, 'course_difficulty' );
		if ( 'recurring' === $this->meta( $course_id, '_access_mode' ) ) {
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
			'categories' => $this->terms( $course_id, 'course_cat' ),
			'tags'       => $this->terms( $course_id, 'course_tag' ),
			'level'      => $level[0] ?? '',
			'settings'   => array(
				'enrollment_mode'  => $paid ? 'paid' : 'free',
				'price'            => $paid ? (string) $this->meta( $course_id, '_regular_price' ) : '',
				'sale_price'       => $paid ? (string) $this->meta( $course_id, '_sale_price' ) : '',
				'duration_minutes' => (int) $this->meta( $course_id, '_duration' ),
				'max_students'     => (int) $this->meta( $course_id, '_enrollment_limit' ),
			),
			'sections'   => $sections,
			'warnings'   => $warnings,
		);
	}

	/**
	 * A lesson or quiz.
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
		if ( 'mto-lesson' === $post->post_type ) {
			$source = (string) $this->meta( $id, '_video_source' );
			$url    = (string) $this->meta( $id, '_video_source_url' );
			return $item + array(
				'type'     => 'lesson',
				'preview'  => (bool) $this->meta( $id, '_enable_preview' ),
				'settings' => array(
					'video_source'     => '' === $url ? 'none' : ( in_array( $source, array( 'youtube', 'vimeo' ), true ) ? $source : 'embed' ),
					'video_url'        => $url,
					'duration_minutes' => (int) ceil( (int) $this->meta( $id, '_video_playback_time' ) / 60 ),
				),
			);
		}
		if ( 'mto-assignment' === $post->post_type ) {
			return $item + array(
				'type'     => 'assignment',
				'settings' => array(
					'max_points'     => (int) ( $this->meta( $id, '_total_points' ) ? $this->meta( $id, '_total_points' ) : 10 ),
					'passing_points' => (int) $this->meta( $id, '_pass_points' ),
				),
			);
		}
		$full = (float) $this->meta( $id, '_full_mark' );
		$pass = (float) $this->meta( $id, '_pass_mark' );
		return $item + array(
			'type'      => 'quiz',
			'settings'  => array(
				'time_limit'       => (int) $this->meta( $id, '_duration' ),
				'attempts_allowed' => (int) $this->meta( $id, '_attempts_allowed' ),
				'passing_grade'    => $full > 0 ? (int) round( $pass / $full * 100 ) : 80,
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
		$out = array();
		foreach ( $this->posts( 'mto-question', $quiz_id ) as $post ) {
			$type    = (string) $this->meta( (int) $post->ID, '_type' );
			$answers = json_decode( (string) $post->post_content, true );
			$rows    = array();
			foreach ( is_array( $answers ) ? $answers : array() as $answer ) {
				$rows[] = array(
					'text'    => wp_strip_all_tags( (string) ( $answer['name'] ?? '' ) ),
					'correct' => ! empty( $answer['correct'] ),
				);
			}
			$base = array(
				'title'  => wp_strip_all_tags( (string) $post->post_title ),
				'points' => (float) $this->meta( (int) $post->ID, '_points' ) > 0 ? (float) $this->meta( (int) $post->ID, '_points' ) : 1,
			);
			if ( 'true-false' === $type ) {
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
			} elseif ( in_array( $type, array( 'single-choice', 'multiple-choice' ), true ) ) {
				list( $choices, $correct ) = self::choices( $rows );
				$single                    = 'single-choice' === $type;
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
		return $out;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $course_id Course.
	 */
	public function enrollments( int $course_id ): array {
		global $wpdb;
		if ( ! $this->has_table( 'masteriyo_user_items' ) ) {
			return array();
		}
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Reading Masteriyo's tables.
		$rows     = $wpdb->get_results( $wpdb->prepare( "SELECT user_id, date_start, date_end FROM %i WHERE item_type = 'user_course' AND item_id = %d AND status = 'active'", $wpdb->prefix . 'masteriyo_user_items', $course_id ) );
		$progress = $this->has_table( 'masteriyo_user_activities' ) ? $wpdb->get_results( $wpdb->prepare( "SELECT id, user_id, activity_status, completed_at FROM %i WHERE activity_type = 'course_progress' AND item_id = %d", $wpdb->prefix . 'masteriyo_user_activities', $course_id ) ) : array();
		$by_user  = array();
		foreach ( is_array( $progress ) ? $progress : array() as $row ) {
			$items                          = $wpdb->get_col( $wpdb->prepare( "SELECT item_id FROM %i WHERE parent_id = %d AND activity_status = 'completed'", $wpdb->prefix . 'masteriyo_user_activities', (int) $row->id ) );
			$by_user[ (int) $row->user_id ] = array(
				'completed_at' => 'completed' === $row->activity_status ? (string) $row->completed_at : null,
				'items'        => array_map( 'intval', is_array( $items ) ? $items : array() ),
			);
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
		$out = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$user  = (int) $row->user_id;
			$end   = (string) $row->date_end;
			$out[] = array(
				'user_id'         => $user,
				'enrolled_at'     => (string) $row->date_start,
				'completed_at'    => $by_user[ $user ]['completed_at'] ?? null,
				'expires_at'      => '' === $end || str_starts_with( $end, '0000' ) ? null : $end,
				'completed_items' => $by_user[ $user ]['items'] ?? array(),
			);
		}
		return $out;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $course_id Course.
	 */
	public function reviews( int $course_id ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT user_id, comment_content, comment_karma FROM {$wpdb->comments} WHERE comment_type = 'mto_course_review' AND comment_post_ID = %d AND comment_approved = '1'", $course_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Reading Masteriyo's data.
		$out  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$out[] = array(
				'user_id' => (int) $row->user_id,
				'rating'  => (int) $row->comment_karma,
				'content' => (string) $row->comment_content,
			);
		}
		return $out;
	}
}
