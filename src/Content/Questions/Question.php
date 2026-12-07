<?php
/**
 * A question.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Content\Questions;

defined( 'ABSPATH' ) || exit;

/**
 * One row of the questions table. options and answer are the type's own shapes (see each
 * grader); public_array() leaves the answer out for students.
 */
final class Question {

	/**
	 * Constructor.
	 *
	 * @param int                  $id          Id (0 before saving).
	 * @param int                  $quiz_id     Quiz post id (0 for a bank question).
	 * @param QuestionType         $type        Type.
	 * @param string               $title       The question text.
	 * @param string               $content     Longer content (HTML), optional.
	 * @param array<string, mixed> $options     Choices and type settings.
	 * @param array<string, mixed> $answer      The correct answer.
	 * @param float                $points      Points when fully correct.
	 * @param int                  $sort_order  Order in the quiz.
	 * @param string               $explanation Shown after answering, optional.
	 * @param int                  $bank_id     Question bank (Pro), 0 for none.
	 */
	public function __construct(
		public readonly int $id,
		public readonly int $quiz_id,
		public readonly QuestionType $type,
		public readonly string $title,
		public readonly string $content,
		public readonly array $options,
		public readonly array $answer,
		public readonly float $points,
		public readonly int $sort_order,
		public readonly string $explanation,
		public readonly int $bank_id
	) {
	}

	/**
	 * From a database row.
	 *
	 * @param array<string, mixed> $row Row.
	 */
	public static function from_row( array $row ): self {
		$options = json_decode( (string) ( $row['options'] ?? '' ), true );
		$answer  = json_decode( (string) ( $row['answer'] ?? '' ), true );
		return new self(
			(int) $row['id'],
			(int) $row['quiz_id'],
			QuestionType::from_value( $row['type'] ?? '' ) ?? QuestionType::SingleChoice,
			(string) $row['title'],
			(string) ( $row['content'] ?? '' ),
			is_array( $options ) ? $options : array(),
			is_array( $answer ) ? $answer : array(),
			(float) $row['points'],
			(int) $row['sort_order'],
			(string) ( $row['explanation'] ?? '' ),
			(int) ( $row['bank_id'] ?? 0 )
		);
	}

	/**
	 * Everything, for the builder.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return array(
			'id'          => $this->id,
			'quiz_id'     => $this->quiz_id,
			'type'        => $this->type->value,
			'title'       => $this->title,
			'content'     => $this->content,
			'options'     => $this->options,
			'answer'      => $this->answer,
			'points'      => $this->points,
			'sort_order'  => $this->sort_order,
			'explanation' => $this->explanation,
			'bank_id'     => $this->bank_id,
		);
	}

	/**
	 * What a student taking the quiz sees: no answer, and options through the grader's
	 * public view (which strips anything revealing).
	 *
	 * @param array<string, mixed> $public_options Options as the grader shows them.
	 * @return array<string, mixed>
	 */
	public function public_array( array $public_options ): array {
		return array(
			'id'      => $this->id,
			'type'    => $this->type->value,
			'title'   => $this->title,
			'content' => $this->content,
			'options' => $public_options,
			'points'  => $this->points,
		);
	}

	/**
	 * A copy with some fields changed.
	 *
	 * @param array<string, mixed> $changes Fields.
	 */
	public function with( array $changes ): self {
		return new self(
			(int) ( $changes['id'] ?? $this->id ),
			(int) ( $changes['quiz_id'] ?? $this->quiz_id ),
			$changes['type'] ?? $this->type,
			(string) ( $changes['title'] ?? $this->title ),
			(string) ( $changes['content'] ?? $this->content ),
			(array) ( $changes['options'] ?? $this->options ),
			(array) ( $changes['answer'] ?? $this->answer ),
			(float) ( $changes['points'] ?? $this->points ),
			(int) ( $changes['sort_order'] ?? $this->sort_order ),
			(string) ( $changes['explanation'] ?? $this->explanation ),
			(int) ( $changes['bank_id'] ?? $this->bank_id )
		);
	}
}
