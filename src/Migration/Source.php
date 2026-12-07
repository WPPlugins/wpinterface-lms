<?php
/**
 * Migration source contract.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Migration;

defined( 'ABSPATH' ) || exit;

/**
 * Another LMS plugin's data, read-only, in one shape the Importer understands (plan G7). Sources
 * read the other plugin's tables and posts directly, so they work while that plugin is
 * deactivated, and never write to them.
 *
 * Course shape: title, content, excerpt, status, author, date, thumbnail, categories, tags,
 * level, settings (the course settings schema), sections (title, items).
 * Item shape: id (source id), type (lesson, quiz or assignment), title, content, status,
 * preview, settings, questions (quizzes).
 * Question shape: type (one of ours), title, content, points, options, answer, explanation.
 * Enrollment shape: user_id, enrolled_at, completed_at, expires_at, completed_items (source
 * item ids).
 */
interface Source {

	/**
	 * Id: lower case letters, digits, dashes.
	 */
	public function id(): string;

	/**
	 * The other plugin's name.
	 */
	public function label(): string;

	/**
	 * Whether this site holds the other plugin's courses (active or not).
	 */
	public function detected(): bool;

	/**
	 * How many courses there are to bring over.
	 */
	public function count(): int;

	/**
	 * A page of source course ids, oldest first.
	 *
	 * @param int $offset Courses to skip.
	 * @param int $limit  Most to return.
	 * @return list<int>
	 */
	public function course_ids( int $offset, int $limit ): array;

	/**
	 * A course in the common shape, or null when it cannot be read.
	 *
	 * @param int $course_id Source course.
	 * @return array<string, mixed>|null
	 */
	public function course( int $course_id ): ?array;

	/**
	 * Enrollments of a course with each student's progress.
	 *
	 * @param int $course_id Source course.
	 * @return list<array{user_id: int, enrolled_at: string, completed_at: string|null, expires_at: string|null, completed_items: list<int>}>
	 */
	public function enrollments( int $course_id ): array;

	/**
	 * Reviews of a course.
	 *
	 * @param int $course_id Source course.
	 * @return list<array{user_id: int, rating: int, content: string}>
	 */
	public function reviews( int $course_id ): array;
}
