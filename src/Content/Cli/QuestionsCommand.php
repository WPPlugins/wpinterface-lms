<?php
/**
 * WP-CLI: wp publms question.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Content\Cli;

use PublicLMS\Container\Container;
use PublicLMS\Content\Grading\GraderRegistry;
use PublicLMS\Content\PostTypes;
use PublicLMS\Content\Questions\Question;
use PublicLMS\Content\Questions\QuestionRepository;
use WP_CLI;

defined( 'ABSPATH' ) || exit;

/**
 * Quiz questions.
 */
final class QuestionsCommand {

	/**
	 * Constructor.
	 *
	 * @param Container $container Service container.
	 */
	public function __construct( private readonly Container $container ) {
	}

	/**
	 * List a quiz's questions.
	 *
	 * ## OPTIONS
	 *
	 * <quiz>
	 * : Quiz id.
	 *
	 * [--format=<format>]
	 * : table (default), json, csv or yaml.
	 *
	 * @subcommand list
	 *
	 * @param list<string>          $args       Positional arguments.
	 * @param array<string, string> $assoc_args Named arguments.
	 */
	public function list_( array $args, array $assoc_args ): void {
		$quiz = $this->quiz_id( $args );
		$rows = array_map(
			static fn( Question $q ): array => array(
				'id'     => $q->id,
				'order'  => $q->sort_order,
				'type'   => $q->type->value,
				'title'  => $q->title,
				'points' => $q->points,
			),
			$this->questions()->for_quiz( $quiz )
		);
		WP_CLI\Utils\format_items( (string) ( $assoc_args['format'] ?? 'table' ), $rows, array( 'id', 'order', 'type', 'title', 'points' ) );
	}

	/**
	 * Add a question from JSON.
	 *
	 * ## OPTIONS
	 *
	 * <quiz>
	 * : Quiz id.
	 *
	 * <json>
	 * : The question as JSON ({"type","title","options","answer","points","explanation"}), or a path to a JSON file holding one question or a list of them.
	 *
	 * ## EXAMPLES
	 *
	 *     wp publms question add 12 '{"type":"true_false","title":"The sky is blue.","answer":{"correct":true}}'
	 *     wp publms question add 12 questions.json
	 *
	 * @param list<string>          $args       Positional arguments.
	 * @param array<string, string> $assoc_args Named arguments.
	 */
	public function add( array $args, array $assoc_args ): void {
		unset( $assoc_args );
		$quiz = $this->quiz_id( $args );
		$raw  = (string) ( $args[1] ?? '' );
		if ( '' !== $raw && is_readable( $raw ) ) {
			$raw = (string) file_get_contents( $raw ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file given on the command line.
		}
		$data = json_decode( $raw, true );
		if ( ! is_array( $data ) ) {
			WP_CLI::error( 'The question must be JSON.' );
		}
		$list  = isset( $data['type'] ) ? array( $data ) : $data;
		$added = 0;
		foreach ( $list as $item ) {
			$question = $this->questions()->create( $quiz, is_array( $item ) ? $item : array() );
			if ( is_wp_error( $question ) ) {
				WP_CLI::warning( $question->get_error_message() );
				continue;
			}
			++$added;
			WP_CLI::log( sprintf( 'Question %d: %s', $question->id, $question->title ) );
		}
		WP_CLI::success( sprintf( '%d questions added.', $added ) );
	}

	/**
	 * Delete a question.
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : Question id.
	 *
	 * @param list<string>          $args       Positional arguments.
	 * @param array<string, string> $assoc_args Named arguments.
	 */
	public function delete( array $args, array $assoc_args ): void {
		unset( $assoc_args );
		$id = (int) ( $args[0] ?? 0 );
		if ( ! $this->questions()->delete( $id ) ) {
			WP_CLI::error( sprintf( 'Question %d not found.', $id ) );
		}
		WP_CLI::success( sprintf( 'Question %d deleted.', $id ) );
	}

	/**
	 * The question types this site can use.
	 *
	 * @param list<string>          $args       Positional arguments.
	 * @param array<string, string> $assoc_args Named arguments.
	 */
	public function types( array $args, array $assoc_args ): void {
		unset( $args );
		WP_CLI\Utils\format_items( (string) ( $assoc_args['format'] ?? 'table' ), $this->container->get( GraderRegistry::class )->types(), array( 'value', 'label' ) );
	}

	/**
	 * A quiz id from the first argument, or an error.
	 *
	 * @param list<string> $args Positional arguments.
	 */
	private function quiz_id( array $args ): int {
		$id = (int) ( $args[0] ?? 0 );
		if ( PostTypes::QUIZ !== get_post_type( $id ) ) {
			WP_CLI::error( sprintf( 'Quiz %d not found.', $id ) );
		}
		return $id;
	}

	/**
	 * Questions.
	 */
	private function questions(): QuestionRepository {
		return $this->container->get( QuestionRepository::class );
	}
}
