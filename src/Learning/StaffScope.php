<?php
/**
 * Which courses a member of staff manages.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Learning;

use PublicLMS\Content\PostTypes;
use PublicLMS\Core\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Every staff list (students, enrollments, grading, Q&A, reviews) is limited to the courses the
 * viewer manages: all of them for people who may edit others' courses, otherwise the courses
 * they wrote. Pro's co-instructors extend the list through the publms_staff_courses filter.
 */
final class StaffScope {

	/**
	 * Courses the user manages: null for every course, a list of ids otherwise (possibly empty).
	 *
	 * @param int $user_id User.
	 * @return list<int>|null
	 */
	public static function courses( int $user_id ): ?array {
		if ( $user_id <= 0 ) {
			return array();
		}
		if ( user_can( $user_id, 'edit_others_publms_courses' ) ) {
			return null;
		}
		if ( ! user_can( $user_id, Capabilities::TEACH ) && ! user_can( $user_id, Capabilities::GRADE ) ) {
			return array();
		}
		$ids = get_posts(
			array(
				'post_type'      => PostTypes::COURSE,
				'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'author'         => $user_id,
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);

		/**
		 * Filter the courses a member of staff manages (Pro adds co-taught courses).
		 *
		 * @since 0.4.0
		 * @param list<int> $course_ids Courses.
		 * @param int       $user_id    User.
		 */
		$ids = (array) apply_filters( 'publms_staff_courses', array_map( 'intval', $ids ), $user_id );
		return array_values( array_unique( array_map( 'intval', $ids ) ) );
	}

	/**
	 * Whether the user may see staff lists at all.
	 *
	 * @param int $user_id User.
	 */
	public static function is_staff( int $user_id ): bool {
		return null === self::courses( $user_id ) || array() !== self::courses( $user_id ) || user_can( $user_id, Capabilities::TEACH );
	}

	/**
	 * Whether the user manages a course.
	 *
	 * @param int $user_id   User.
	 * @param int $course_id Course.
	 */
	public static function manages( int $user_id, int $course_id ): bool {
		$courses = self::courses( $user_id );
		return null === $courses || in_array( $course_id, $courses, true );
	}

	/**
	 * Arguments for a scoped SQL filter: a flag for "every course" and a non-empty id list, so
	 * queries can be written as `( %d = 1 OR course_id IN ( … ) )` with fixed SQL.
	 *
	 * @param list<int>|null $courses Scope from courses().
	 * @return array{0: int, 1: list<int>}
	 */
	public static function sql_args( ?array $courses ): array {
		if ( null === $courses ) {
			return array( 1, array( 0 ) );
		}
		return array( 0, array() === $courses ? array( 0 ) : $courses );
	}
}
