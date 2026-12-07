<?php
/**
 * Graders by question type.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Content\Grading;

use PublicLMS\Content\Questions\QuestionType;

defined( 'ABSPATH' ) || exit;

/**
 * The question types a site may use: the free graders, plus whatever registers through the
 * publms_graders filter (an add-on's own types). An unknown type cannot be created or graded.
 */
final class GraderRegistry {

	/**
	 * Graders keyed by type value.
	 *
	 * @var array<string, Grader>|null
	 */
	private ?array $graders = null;

	/**
	 * Every available grader.
	 *
	 * @return array<string, Grader>
	 */
	public function all(): array {
		if ( null === $this->graders ) {
			$graders = array();
			foreach ( array( new TrueFalseGrader(), new SingleChoiceGrader(), new MultipleChoiceGrader(), new ShortAnswerGrader(), new OpenEndedGrader(), new MatchingGrader(), new ImageMatchingGrader(), new OrderingGrader(), new FillBlanksGrader(), new ImageAnsweringGrader() ) as $grader ) {
				$graders[ $grader->type()->value ] = $grader;
			}

			/**
			 * Filter the graders, keyed by question type. Add-ons add their own types.
			 *
			 * @since 0.2.0
			 * @param array<string, Grader> $graders Graders.
			 */
			$filtered      = apply_filters( 'publms_graders', $graders );
			$this->graders = array();
			foreach ( (array) $filtered as $grader ) {
				if ( $grader instanceof Grader ) {
					$this->graders[ $grader->type()->value ] = $grader;
				}
			}
		}
		return $this->graders;
	}

	/**
	 * Whether a type is available.
	 *
	 * @param QuestionType $type Type.
	 */
	public function supports( QuestionType $type ): bool {
		return isset( $this->all()[ $type->value ] );
	}

	/**
	 * The grader of a type.
	 *
	 * @param QuestionType $type Type.
	 *
	 * @throws \InvalidArgumentException When the type is not available.
	 */
	public function for( QuestionType $type ): Grader {
		$grader = $this->all()[ $type->value ] ?? null;
		if ( null === $grader ) {
			throw new \InvalidArgumentException( esc_html( sprintf( 'No grader for question type %s.', $type->value ) ) );
		}
		return $grader;
	}

	/**
	 * Available types with labels, for the builder.
	 *
	 * @return list<array{value: string, label: string}>
	 */
	public function types(): array {
		$types = array();
		foreach ( $this->all() as $value => $grader ) {
			$types[] = array(
				'value' => $value,
				'label' => $grader->type()->label(),
			);
		}
		return $types;
	}
}
