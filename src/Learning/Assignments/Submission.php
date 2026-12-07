<?php
/**
 * An assignment submission.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Learning\Assignments;

defined( 'ABSPATH' ) || exit;

/**
 * One row of submissions. attachments lists the uploaded files: name (as uploaded), file (path
 * relative to the private folder), size and type.
 */
final class Submission {

	public const SUBMITTED = 'submitted';
	public const GRADED    = 'graded';

	/**
	 * Constructor.
	 *
	 * @param int                                                              $id            Id.
	 * @param int                                                              $user_id       Student.
	 * @param int                                                              $assignment_id Assignment.
	 * @param int                                                              $course_id     Course.
	 * @param string                                                           $status        One of the class constants.
	 * @param string                                                           $content       Text answer.
	 * @param list<array{name: string, file: string, size: int, type: string}> $attachments Files.
	 * @param string                                                           $submitted_at  GMT.
	 * @param string|null                                                      $graded_at     GMT.
	 * @param float|null                                                       $grade         Points.
	 * @param string                                                           $feedback      Instructor's feedback.
	 * @param int                                                              $grader_id     Instructor.
	 */
	public function __construct(
		public readonly int $id,
		public readonly int $user_id,
		public readonly int $assignment_id,
		public readonly int $course_id,
		public readonly string $status,
		public readonly string $content,
		public readonly array $attachments,
		public readonly string $submitted_at,
		public readonly ?string $graded_at,
		public readonly ?float $grade,
		public readonly string $feedback,
		public readonly int $grader_id
	) {
	}

	/**
	 * From a database row.
	 *
	 * @param array<string, mixed> $row Row.
	 */
	public static function from_row( array $row ): self {
		$files = json_decode( (string) ( $row['attachments'] ?? '' ), true );
		return new self(
			(int) $row['id'],
			(int) $row['user_id'],
			(int) $row['assignment_id'],
			(int) $row['course_id'],
			(string) $row['status'],
			(string) ( $row['content'] ?? '' ),
			is_array( $files ) ? array_values( $files ) : array(),
			(string) $row['submitted_at'],
			null === $row['graded_at'] ? null : (string) $row['graded_at'],
			null === $row['grade'] ? null : (float) $row['grade'],
			(string) ( $row['feedback'] ?? '' ),
			(int) $row['grader_id']
		);
	}

	/**
	 * As the REST API returns it; file links are added by the caller (they are signed per viewer).
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return array(
			'id'            => $this->id,
			'user_id'       => $this->user_id,
			'assignment_id' => $this->assignment_id,
			'course_id'     => $this->course_id,
			'status'        => $this->status,
			'content'       => $this->content,
			'files'         => array_map(
				static fn( array $file ): array => array(
					'name' => $file['name'],
					'size' => $file['size'],
					'type' => $file['type'],
				),
				$this->attachments
			),
			'submitted_at'  => $this->submitted_at,
			'graded_at'     => $this->graded_at,
			'grade'         => $this->grade,
			'feedback'      => $this->feedback,
		);
	}
}
