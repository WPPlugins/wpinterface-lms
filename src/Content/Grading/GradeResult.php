<?php
/**
 * The outcome of grading one answer.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Content\Grading;

defined( 'ABSPATH' ) || exit;

/**
 * Points awarded out of the question's points, whether the answer counts as correct (null while
 * an instructor still has to grade it), and an optional note.
 */
final class GradeResult {

	/**
	 * Constructor.
	 *
	 * @param float     $points   Points awarded.
	 * @param float     $max      Points possible.
	 * @param bool|null $correct  Whether the answer is correct; null when it needs review.
	 * @param string    $feedback Feedback to the student, optional.
	 */
	public function __construct(
		public readonly float $points,
		public readonly float $max,
		public readonly ?bool $correct,
		public readonly string $feedback = ''
	) {
	}

	/**
	 * Fully correct.
	 *
	 * @param float $max Points possible.
	 */
	public static function right( float $max ): self {
		return new self( $max, $max, true );
	}

	/**
	 * Wrong.
	 *
	 * @param float $max Points possible.
	 */
	public static function wrong( float $max ): self {
		return new self( 0.0, $max, false );
	}

	/**
	 * Partly right: a share of the points, counted as correct only when the share is 1.
	 *
	 * @param float $share Share between 0 and 1.
	 * @param float $max   Points possible.
	 */
	public static function partial( float $share, float $max ): self {
		$share = max( 0.0, min( 1.0, $share ) );
		return new self( round( $share * $max, 2 ), $max, $share >= 1.0 );
	}

	/**
	 * Needs an instructor.
	 *
	 * @param float $max Points possible.
	 */
	public static function pending( float $max ): self {
		return new self( 0.0, $max, null );
	}

	/**
	 * Whether an instructor has to grade it.
	 */
	public function needs_review(): bool {
		return null === $this->correct;
	}

	/**
	 * As stored and returned.
	 *
	 * @return array{points: float, max: float, correct: bool|null, feedback: string}
	 */
	public function to_array(): array {
		return array(
			'points'   => $this->points,
			'max'      => $this->max,
			'correct'  => $this->correct,
			'feedback' => $this->feedback,
		);
	}
}
