<?php
/**
 * Question banks.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Content\Library;

use PublicLMS\Content\Questions\Question;
use PublicLMS\Content\Questions\QuestionRepository;
use PublicLMS\Core\Install\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Named pools of questions (plan B12). A bank's questions live in the questions table with
 * quiz_id 0 and bank_id set; adding one to a quiz copies it, so later edits in the bank never
 * change a quiz that students already took.
 */
final class QuestionBankRepository {

	/**
	 * Constructor.
	 *
	 * @param QuestionRepository $questions Questions.
	 */
	public function __construct( private readonly QuestionRepository $questions ) {
	}

	/**
	 * Every bank with its question count.
	 *
	 * @return list<array{id: int, name: string, description: string, count: int}>
	 */
	public function all(): array {
		global $wpdb;
		$rows  = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
			$wpdb->prepare(
				'SELECT b.id, b.name, b.description, ( SELECT COUNT(*) FROM %i q WHERE q.bank_id = b.id AND q.quiz_id = 0 ) AS count FROM %i b ORDER BY b.name ASC',
				Schema::table( 'questions' ),
				Schema::table( 'question_banks' )
			),
			ARRAY_A
		);
		$banks = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$banks[] = array(
				'id'          => (int) $row['id'],
				'name'        => (string) $row['name'],
				'description' => (string) $row['description'],
				'count'       => (int) $row['count'],
			);
		}
		return $banks;
	}

	/**
	 * A bank, or null.
	 *
	 * @param int $id Bank id.
	 * @return array{id: int, name: string, description: string}|null
	 */
	public function find( int $id ): ?array {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT id, name, description FROM %i WHERE id = %d', Schema::table( 'question_banks' ), $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
		return is_array( $row ) ? array(
			'id'          => (int) $row['id'],
			'name'        => (string) $row['name'],
			'description' => (string) $row['description'],
		) : null;
	}

	/**
	 * Create a bank.
	 *
	 * @param string $name        Name.
	 * @param string $description Description.
	 * @return int|\WP_Error Bank id.
	 */
	public function create( string $name, string $description = '' ) {
		$name = sanitize_text_field( $name );
		if ( '' === $name ) {
			return new \WP_Error( 'publms_bank_name', __( 'A bank needs a name.', 'wpinterface-lms' ), array( 'status' => 400 ) );
		}
		global $wpdb;
		$now = current_time( 'mysql', true );
		$ok  = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
			Schema::table( 'question_banks' ),
			array(
				'name'        => $name,
				'description' => sanitize_textarea_field( $description ),
				'created_at'  => $now,
				'updated_at'  => $now,
			),
			array( '%s', '%s', '%s', '%s' )
		);
		return false === $ok ? new \WP_Error( 'publms_db', __( 'The bank could not be saved.', 'wpinterface-lms' ), array( 'status' => 500 ) ) : (int) $wpdb->insert_id;
	}

	/**
	 * Rename a bank.
	 *
	 * @param int    $id          Bank id.
	 * @param string $name        Name.
	 * @param string $description Description.
	 */
	public function update( int $id, string $name, string $description ): bool {
		global $wpdb;
		$name = sanitize_text_field( $name );
		if ( '' === $name ) {
			return false;
		}
		return false !== $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
			Schema::table( 'question_banks' ),
			array(
				'name'        => $name,
				'description' => sanitize_textarea_field( $description ),
				'updated_at'  => current_time( 'mysql', true ),
			),
			array( 'id' => $id ),
			array( '%s', '%s', '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Delete a bank and its own questions. Copies in quizzes keep their bank_id as provenance.
	 *
	 * @param int $id Bank id.
	 */
	public function delete( int $id ): bool {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Custom tables.
		$wpdb->delete(
			Schema::table( 'questions' ),
			array(
				'bank_id' => $id,
				'quiz_id' => 0,
			),
			array( '%d', '%d' )
		);
		$deleted = (int) $wpdb->delete( Schema::table( 'question_banks' ), array( 'id' => $id ), array( '%d' ) ) > 0;
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
		return $deleted;
	}

	/**
	 * A bank's questions.
	 *
	 * @param int $id Bank id.
	 * @return list<Question>
	 */
	public function questions( int $id ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE bank_id = %d AND quiz_id = 0 ORDER BY sort_order ASC, id ASC', Schema::table( 'questions' ), $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
		return array_map( array( Question::class, 'from_row' ), is_array( $rows ) ? $rows : array() );
	}

	/**
	 * Add a question to a bank.
	 *
	 * @param int                  $id   Bank id.
	 * @param array<string, mixed> $data Question data.
	 * @return Question|\WP_Error
	 */
	public function add_question( int $id, array $data ) {
		return $this->questions->create( 0, array( 'bank_id' => $id ) + $data );
	}

	/**
	 * Copy a quiz question into a bank.
	 *
	 * @param int $id          Bank id.
	 * @param int $question_id Quiz question id.
	 * @return Question|\WP_Error
	 */
	public function import_from_quiz( int $id, int $question_id ) {
		$question = $this->questions->find( $question_id );
		if ( null === $question ) {
			return new \WP_Error( 'publms_not_found', __( 'Question not found.', 'wpinterface-lms' ), array( 'status' => 404 ) );
		}
		return $this->questions->create( 0, array( 'bank_id' => $id ) + $question->to_array() );
	}

	/**
	 * Copy bank questions into a quiz.
	 *
	 * @param int       $quiz_id      Quiz id.
	 * @param list<int> $question_ids Bank question ids.
	 * @return list<Question> The copies.
	 */
	public function copy_to_quiz( int $quiz_id, array $question_ids ): array {
		$copies = array();
		foreach ( $this->questions->find_many( $question_ids ) as $question ) {
			if ( 0 !== $question->quiz_id ) {
				continue;
			}
			$data = $question->to_array();
			unset( $data['id'], $data['quiz_id'], $data['sort_order'] );
			$copy = $this->questions->create( $quiz_id, $data );
			if ( ! is_wp_error( $copy ) ) {
				$copies[] = $copy;
			}
		}
		return $copies;
	}
}
