<?php
/**
 * Questions storage.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Content\Questions;

use PublicLMS\Content\Grading\GraderRegistry;
use PublicLMS\Core\Install\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * CRUD for the questions table. Definitions pass through the type's grader on the way in, so
 * stored options and answers always have the expected shape.
 */
final class QuestionRepository {

	/**
	 * Constructor.
	 *
	 * @param GraderRegistry $graders Graders by type.
	 */
	public function __construct( private readonly GraderRegistry $graders ) {
	}

	/**
	 * A question, or null.
	 *
	 * @param int $id Id.
	 */
	public function find( int $id ): ?Question {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Schema::table( 'questions' ), $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
		return is_array( $row ) ? Question::from_row( $row ) : null;
	}

	/**
	 * A quiz's questions in order.
	 *
	 * @param int $quiz_id Quiz id.
	 * @return list<Question>
	 */
	public function for_quiz( int $quiz_id ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE quiz_id = %d ORDER BY sort_order ASC, id ASC', Schema::table( 'questions' ), $quiz_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
		return array_map( array( Question::class, 'from_row' ), is_array( $rows ) ? $rows : array() );
	}

	/**
	 * Several questions by id, in the order given.
	 *
	 * @param list<int> $ids Ids.
	 * @return array<int, Question> Keyed by id.
	 */
	public function find_many( array $ids ): array {
		global $wpdb;
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
		if ( array() === $ids ) {
			return array();
		}
		$placeholders = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );
		$rows         = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE id IN ( {$placeholders} )", Schema::table( 'questions' ), ...$ids ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- One placeholder per id.
		$out          = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$question             = Question::from_row( $row );
			$out[ $question->id ] = $question;
		}
		return $out;
	}

	/**
	 * Question count and total points of a quiz.
	 *
	 * @param int $quiz_id Quiz id.
	 * @return array{count: int, points: float}
	 */
	public function totals( int $quiz_id ): array {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT COUNT(*) AS n, COALESCE( SUM( points ), 0 ) AS p FROM %i WHERE quiz_id = %d', Schema::table( 'questions' ), $quiz_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
		return array(
			'count'  => (int) ( $row['n'] ?? 0 ),
			'points' => (float) ( $row['p'] ?? 0 ),
		);
	}

	/**
	 * Why raw question data could not be saved, or null when it could. Writes nothing; create()
	 * runs the same checks.
	 *
	 * @param array<string, mixed> $data As for create().
	 */
	public function validate( array $data ): ?\WP_Error {
		$checked = $this->checked( $data );
		return is_wp_error( $checked ) ? $checked : null;
	}

	/**
	 * The type, title and sanitised definition of raw question data.
	 *
	 * @param array<string, mixed> $data As for create().
	 * @return array{0: QuestionType, 1: string, 2: array{options: array<string, mixed>, answer: array<string, mixed>}}|\WP_Error
	 */
	private function checked( array $data ) {
		$type = QuestionType::from_value( $data['type'] ?? '' );
		if ( null === $type || ! $this->graders->supports( $type ) ) {
			return new \WP_Error( 'publms_question_type', __( 'That question type is not available.', 'wpinterface-lms' ), array( 'status' => 400 ) );
		}
		$title = sanitize_text_field( (string) ( $data['title'] ?? '' ) );
		if ( '' === $title ) {
			return new \WP_Error( 'publms_question_title', __( 'A question needs its text.', 'wpinterface-lms' ), array( 'status' => 400 ) );
		}
		$definition = $this->graders->for( $type )->sanitize_definition( (array) ( $data['options'] ?? array() ), (array) ( $data['answer'] ?? array() ) );
		if ( is_wp_error( $definition ) ) {
			return $definition;
		}
		$definition = self::with_media( $definition, (array) ( $data['options'] ?? array() ) );
		if ( is_wp_error( $definition ) ) {
			return $definition;
		}
		return array( $type, $title, $definition );
	}

	/**
	 * Create a question from raw data.
	 *
	 * @param int                  $quiz_id Quiz id (0 for a bank question).
	 * @param array<string, mixed> $data    type, title, content, options, answer, points, explanation, sort_order, bank_id.
	 * @return Question|\WP_Error
	 */
	public function create( int $quiz_id, array $data ) {
		$checked = $this->checked( $data );
		if ( is_wp_error( $checked ) ) {
			return $checked;
		}
		[ $type, $title, $definition ] = $checked;
		$order                         = isset( $data['sort_order'] ) ? (int) $data['sort_order'] : $this->next_order( $quiz_id );
		global $wpdb;
		$now = current_time( 'mysql', true );
		$ok  = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
			Schema::table( 'questions' ),
			array(
				'quiz_id'     => $quiz_id,
				'type'        => $type->value,
				'title'       => $title,
				'content'     => wp_kses_post( (string) ( $data['content'] ?? '' ) ),
				'options'     => (string) wp_json_encode( $definition['options'] ),
				'answer'      => (string) wp_json_encode( $definition['answer'] ),
				'points'      => max( 0, (float) ( $data['points'] ?? 1 ) ),
				'sort_order'  => $order,
				'explanation' => sanitize_textarea_field( (string) ( $data['explanation'] ?? '' ) ),
				'bank_id'     => max( 0, (int) ( $data['bank_id'] ?? 0 ) ),
				'created_at'  => $now,
				'updated_at'  => $now,
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s', '%f', '%d', '%s', '%d', '%s', '%s' )
		);
		if ( false === $ok ) {
			return new \WP_Error( 'publms_db', __( 'The question could not be saved.', 'wpinterface-lms' ), array( 'status' => 500 ) );
		}
		$question = $this->find( (int) $wpdb->insert_id );
		if ( null === $question ) {
			return new \WP_Error( 'publms_db', __( 'The question could not be saved.', 'wpinterface-lms' ), array( 'status' => 500 ) );
		}

		/**
		 * Fires after a question is created.
		 *
		 * @since 0.2.0
		 * @param Question $question The question.
		 */
		do_action( 'publms_question_created', $question );
		return $question;
	}

	/**
	 * Update a question. Absent fields are kept; a type change re-validates the definition.
	 *
	 * @param int                  $id   Id.
	 * @param array<string, mixed> $data As create().
	 * @return Question|\WP_Error
	 */
	public function update( int $id, array $data ) {
		$current = $this->find( $id );
		if ( null === $current ) {
			return new \WP_Error( 'publms_not_found', __( 'Question not found.', 'wpinterface-lms' ), array( 'status' => 404 ) );
		}
		$type = isset( $data['type'] ) ? QuestionType::from_value( $data['type'] ) : $current->type;
		if ( null === $type || ! $this->graders->supports( $type ) ) {
			return new \WP_Error( 'publms_question_type', __( 'That question type is not available.', 'wpinterface-lms' ), array( 'status' => 400 ) );
		}
		$fields = array( 'updated_at' => current_time( 'mysql', true ) );
		$format = array( '%s' );
		if ( isset( $data['title'] ) ) {
			$title = sanitize_text_field( (string) $data['title'] );
			if ( '' === $title ) {
				return new \WP_Error( 'publms_question_title', __( 'A question needs its text.', 'wpinterface-lms' ), array( 'status' => 400 ) );
			}
			$fields['title'] = $title;
			$format[]        = '%s';
		}
		if ( isset( $data['content'] ) ) {
			$fields['content'] = wp_kses_post( (string) $data['content'] );
			$format[]          = '%s';
		}
		if ( isset( $data['options'] ) || isset( $data['answer'] ) || $type !== $current->type ) {
			$definition = $this->graders->for( $type )->sanitize_definition(
				(array) ( $data['options'] ?? ( $type === $current->type ? $current->options : array() ) ),
				(array) ( $data['answer'] ?? ( $type === $current->type ? $current->answer : array() ) )
			);
			if ( is_wp_error( $definition ) ) {
				return $definition;
			}
			$definition = self::with_media( $definition, (array) ( $data['options'] ?? ( $type === $current->type ? $current->options : array() ) ) );
			if ( is_wp_error( $definition ) ) {
				return $definition;
			}
			$fields['type']    = $type->value;
			$fields['options'] = (string) wp_json_encode( $definition['options'] );
			$fields['answer']  = (string) wp_json_encode( $definition['answer'] );
			array_push( $format, '%s', '%s', '%s' );
		}
		if ( isset( $data['points'] ) ) {
			$fields['points'] = max( 0, (float) $data['points'] );
			$format[]         = '%f';
		}
		if ( isset( $data['explanation'] ) ) {
			$fields['explanation'] = sanitize_textarea_field( (string) $data['explanation'] );
			$format[]              = '%s';
		}
		if ( isset( $data['sort_order'] ) ) {
			$fields['sort_order'] = (int) $data['sort_order'];
			$format[]             = '%d';
		}
		global $wpdb;
		$wpdb->update( Schema::table( 'questions' ), $fields, array( 'id' => $id ), $format, array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
		$question = $this->find( $id );

		/**
		 * Fires after a question is updated.
		 *
		 * @since 0.2.0
		 * @param Question $question The question.
		 */
		do_action( 'publms_question_updated', $question );
		return $question;
	}

	/**
	 * Delete a question and its attempt answers' link (answers keep their rows for history).
	 *
	 * @param int $id Id.
	 */
	public function delete( int $id ): bool {
		global $wpdb;
		$deleted = (int) $wpdb->delete( Schema::table( 'questions' ), array( 'id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
		if ( $deleted > 0 ) {
			/**
			 * Fires after a question is deleted.
			 *
			 * @since 0.2.0
			 * @param int $id Question id.
			 */
			do_action( 'publms_question_deleted', $id );
		}
		return $deleted > 0;
	}

	/**
	 * Delete every question of a quiz (when the quiz is deleted for good).
	 *
	 * @param int $quiz_id Quiz id.
	 */
	public function delete_for_quiz( int $quiz_id ): int {
		global $wpdb;
		return (int) $wpdb->delete( Schema::table( 'questions' ), array( 'quiz_id' => $quiz_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
	}

	/**
	 * Apply an order of question ids.
	 *
	 * @param int       $quiz_id Quiz id.
	 * @param list<int> $ids     Ids in order; ids of other quizzes are ignored.
	 */
	public function reorder( int $quiz_id, array $ids ): void {
		global $wpdb;
		$own = array_fill_keys( array_map( static fn( Question $q ): int => $q->id, $this->for_quiz( $quiz_id ) ), true );
		$i   = 0;
		foreach ( $ids as $id ) {
			$id = (int) $id;
			if ( isset( $own[ $id ] ) ) {
				$wpdb->update( Schema::table( 'questions' ), array( 'sort_order' => ++$i ), array( 'id' => $id ), array( '%d' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
			}
		}
	}

	/**
	 * Copy a quiz's questions to another quiz.
	 *
	 * @param int $from Source quiz id.
	 * @param int $to   Target quiz id.
	 * @return int Questions copied.
	 */
	public function copy_quiz( int $from, int $to ): int {
		global $wpdb;
		$copied = 0;
		$now    = current_time( 'mysql', true );
		foreach ( $this->for_quiz( $from ) as $question ) {
			$ok = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
				Schema::table( 'questions' ),
				array(
					'quiz_id'     => $to,
					'type'        => $question->type->value,
					'title'       => $question->title,
					'content'     => $question->content,
					'options'     => (string) wp_json_encode( $question->options ),
					'answer'      => (string) wp_json_encode( $question->answer ),
					'points'      => $question->points,
					'sort_order'  => $question->sort_order,
					'explanation' => $question->explanation,
					'bank_id'     => $question->bank_id,
					'created_at'  => $now,
					'updated_at'  => $now,
				),
				array( '%d', '%s', '%s', '%s', '%s', '%s', '%f', '%d', '%s', '%d', '%s', '%s' )
			);
			if ( false !== $ok ) {
				++$copied;
			}
		}//end foreach
		return $copied;
	}

	/**
	 * The next sort order in a quiz.
	 *
	 * @param int $quiz_id Quiz id.
	 */
	private function next_order( int $quiz_id ): int {
		global $wpdb;
		return 1 + (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE( MAX( sort_order ), 0 ) FROM %i WHERE quiz_id = %d', Schema::table( 'questions' ), $quiz_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
	}

	/**
	 * A question's definition with its media (adoption plan R4): one image or sound from the
	 * Media Library shown between the question and its answers, kept in `options.media` as
	 * { attachment_id, kind, alt }. Every question type takes it; graders never read it.
	 *
	 * @param array{options: array<string, mixed>, answer: array<string, mixed>} $definition Sanitised definition.
	 * @param array<string, mixed>                                               $raw        Raw options.
	 * @return array{options: array<string, mixed>, answer: array<string, mixed>}|\WP_Error
	 */
	public static function with_media( array $definition, array $raw ) {
		unset( $definition['options']['media'] );
		$media = is_array( $raw['media'] ?? null ) ? $raw['media'] : array();
		$id    = absint( $media['attachment_id'] ?? 0 );
		if ( 0 === $id ) {
			return $definition;
		}
		$mime = (string) get_post_mime_type( $id );
		$kind = str_starts_with( $mime, 'image/' ) ? 'image' : ( str_starts_with( $mime, 'audio/' ) ? 'audio' : '' );
		if ( 'attachment' !== get_post_type( $id ) || '' === $kind ) {
			return new \WP_Error( 'publms_question_media', __( 'A question can show an image or a sound from the Media Library.', 'wpinterface-lms' ), array( 'status' => 400 ) );
		}
		$alt = mb_substr( sanitize_text_field( (string) ( $media['alt'] ?? '' ) ), 0, 300 );
		if ( 'image' === $kind && '' === $alt ) {
			return new \WP_Error( 'publms_question_alt', __( 'Describe the image for people who cannot see it.', 'wpinterface-lms' ), array( 'status' => 400 ) );
		}
		$definition['options']['media'] = array(
			'attachment_id' => $id,
			'kind'          => $kind,
			'alt'           => $alt,
		);
		return $definition;
	}

	/**
	 * Stored media as the quiz page shows it, or null: the file's address, kind and text.
	 *
	 * @param mixed $media options.media.
	 * @return array{kind: string, url: string, alt: string}|null
	 */
	public static function media_for_display( $media ): ?array {
		if ( ! is_array( $media ) || empty( $media['attachment_id'] ) ) {
			return null;
		}
		$url = (string) wp_get_attachment_url( (int) $media['attachment_id'] );
		if ( '' === $url ) {
			return null;
		}
		return array(
			'kind' => 'audio' === ( $media['kind'] ?? '' ) ? 'audio' : 'image',
			'url'  => $url,
			'alt'  => (string) ( $media['alt'] ?? '' ),
		);
	}
}
