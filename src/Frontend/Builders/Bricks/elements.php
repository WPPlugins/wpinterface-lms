<?php
/**
 * One small Bricks element class per block.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Frontend\Builders\Bricks;

defined( 'ABSPATH' ) || exit;

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound, Squiz.Commenting.ClassComment.Missing -- The classes differ only by name.

final class CourseGrid extends Element {
	/**
	 * Name.
	 *
	 * @var string
	 */
	public $name = 'publms-course-grid';
}

final class CourseFilters extends Element {
	/**
	 * Name.
	 *
	 * @var string
	 */
	public $name = 'publms-course-filters';
}

final class CourseHero extends Element {
	/**
	 * Name.
	 *
	 * @var string
	 */
	public $name = 'publms-course-hero';
}

final class EnrollButton extends Element {
	/**
	 * Name.
	 *
	 * @var string
	 */
	public $name = 'publms-enroll-button';
}

final class CourseCurriculum extends Element {
	/**
	 * Name.
	 *
	 * @var string
	 */
	public $name = 'publms-course-curriculum';
}

final class CourseProgress extends Element {
	/**
	 * Name.
	 *
	 * @var string
	 */
	public $name = 'publms-course-progress';
}

final class CourseMeta extends Element {
	/**
	 * Name.
	 *
	 * @var string
	 */
	public $name = 'publms-course-meta';
}

final class CourseOutcomes extends Element {
	/**
	 * Name.
	 *
	 * @var string
	 */
	public $name = 'publms-course-outcomes';
}

final class CourseFaq extends Element {
	/**
	 * Name.
	 *
	 * @var string
	 */
	public $name = 'publms-course-faq';
}

final class CourseInstructors extends Element {
	/**
	 * Name.
	 *
	 * @var string
	 */
	public $name = 'publms-course-instructors';
}

final class CourseReviews extends Element {
	/**
	 * Name.
	 *
	 * @var string
	 */
	public $name = 'publms-course-reviews';
}

final class StudentDashboard extends Element {
	/**
	 * Name.
	 *
	 * @var string
	 */
	public $name = 'publms-student-dashboard';
}

final class InstructorDashboard extends Element {
	/**
	 * Name.
	 *
	 * @var string
	 */
	public $name = 'publms-instructor-dashboard';
}

final class CertificateVerify extends Element {
	/**
	 * Name.
	 *
	 * @var string
	 */
	public $name = 'publms-certificate-verify';
}

final class Login extends Element {
	/**
	 * Name.
	 *
	 * @var string
	 */
	public $name = 'publms-login';
}

final class Profile extends Element {
	/**
	 * Name.
	 *
	 * @var string
	 */
	public $name = 'publms-profile';
}

final class Checkout extends Element {
	/**
	 * Name.
	 *
	 * @var string
	 */
	public $name = 'publms-checkout';
}
