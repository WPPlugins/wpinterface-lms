<?php
/**
 * One small Divi module class per block.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Frontend\Builders\Divi;

defined( 'ABSPATH' ) || exit;

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound, Squiz.Commenting.ClassComment.Missing -- The classes differ only by name.

final class CourseGrid extends Module {
	/**
	 * Slug.
	 *
	 * @var string
	 */
	public $slug = 'publms_course_grid';
}

final class CourseFilters extends Module {
	/**
	 * Slug.
	 *
	 * @var string
	 */
	public $slug = 'publms_course_filters';
}

final class CourseHero extends Module {
	/**
	 * Slug.
	 *
	 * @var string
	 */
	public $slug = 'publms_course_hero';
}

final class EnrollButton extends Module {
	/**
	 * Slug.
	 *
	 * @var string
	 */
	public $slug = 'publms_enroll_button';
}

final class CourseCurriculum extends Module {
	/**
	 * Slug.
	 *
	 * @var string
	 */
	public $slug = 'publms_course_curriculum';
}

final class CourseProgress extends Module {
	/**
	 * Slug.
	 *
	 * @var string
	 */
	public $slug = 'publms_course_progress';
}

final class CourseMeta extends Module {
	/**
	 * Slug.
	 *
	 * @var string
	 */
	public $slug = 'publms_course_meta';
}

final class CourseOutcomes extends Module {
	/**
	 * Slug.
	 *
	 * @var string
	 */
	public $slug = 'publms_course_outcomes';
}

final class CourseFaq extends Module {
	/**
	 * Slug.
	 *
	 * @var string
	 */
	public $slug = 'publms_course_faq';
}

final class CourseInstructors extends Module {
	/**
	 * Slug.
	 *
	 * @var string
	 */
	public $slug = 'publms_course_instructors';
}

final class CourseReviews extends Module {
	/**
	 * Slug.
	 *
	 * @var string
	 */
	public $slug = 'publms_course_reviews';
}

final class StudentDashboard extends Module {
	/**
	 * Slug.
	 *
	 * @var string
	 */
	public $slug = 'publms_student_dashboard';
}

final class InstructorDashboard extends Module {
	/**
	 * Slug.
	 *
	 * @var string
	 */
	public $slug = 'publms_instructor_dashboard';
}

final class CertificateVerify extends Module {
	/**
	 * Slug.
	 *
	 * @var string
	 */
	public $slug = 'publms_certificate_verify';
}

final class Login extends Module {
	/**
	 * Slug.
	 *
	 * @var string
	 */
	public $slug = 'publms_login';
}

final class Profile extends Module {
	/**
	 * Slug.
	 *
	 * @var string
	 */
	public $slug = 'publms_profile';
}

final class Checkout extends Module {
	/**
	 * Slug.
	 *
	 * @var string
	 */
	public $slug = 'publms_checkout';
}
