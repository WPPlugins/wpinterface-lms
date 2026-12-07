<?php
/**
 * Enrolling students.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Learning;

use PublicLMS\Learning\Rules\CourseRules;

use PublicLMS\Content\Meta;
use PublicLMS\Content\PostTypes;
use PublicLMS\Core\Capabilities;
use PublicLMS\Core\Settings\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Enroll, cancel and retake (plan E1, E2). Every source goes through enroll(): free
 * self-enrollment, manual enrollment by staff, and (Phase 4, Pro) the store bridges, orders,
 * subscriptions and groups. The course's enrollment mode decides who may enroll themselves:
 * "free" lets anyone with an account in, "manual" and "closed" do not, "store" sends people to
 * the store (Phase 4).
 */
final class EnrollmentService {

	public const SOURCE_FREE   = 'free';
	public const SOURCE_MANUAL = 'manual';
	public const SOURCE_ORDER  = 'order';
	public const SOURCE_WOO    = 'woocommerce';
	public const SOURCE_EDD    = 'edd';

	/**
	 * Sources that place a student even in a full course: someone chose them, or they paid (Pro
	 * adds subscriptions, gifts and groups, ADR 0005).
	 */
	public const PAST_LIMIT = array( self::SOURCE_MANUAL, self::SOURCE_ORDER, self::SOURCE_WOO, self::SOURCE_EDD, 'subscription', 'gift', 'group' );

	/**
	 * Course meta holding its number of students, so course lists can sort by popularity.
	 */
	public const STUDENTS_META = '_publms_students';

	/**
	 * Constructor.
	 *
	 * @param EnrollmentRepository $enrollments Enrollments.
	 * @param ProgressService      $progress    Progress.
	 * @param ActivityLog          $activity    Activity log.
	 * @param Options              $options     Settings.
	 * @param CourseRules|null     $rules       Course rules (drip, prerequisites, access length).
	 */
	public function __construct(
		private readonly EnrollmentRepository $enrollments,
		private readonly ProgressService $progress,
		private readonly ActivityLog $activity,
		private readonly Options $options,
		private readonly ?CourseRules $rules = null
	) {
	}

	/**
	 * Enroll a user in a course from any source.
	 *
	 * @param int         $user_id    User.
	 * @param int         $course_id  Course.
	 * @param string      $source     Source.
	 * @param int         $source_id  Source id.
	 * @param string|null $expires_at GMT expiry or null.
	 * @return Enrollment|\WP_Error
	 */
	public function enroll( int $user_id, int $course_id, string $source = self::SOURCE_FREE, int $source_id = 0, ?string $expires_at = null ) {
		if ( $user_id <= 0 || false === get_userdata( $user_id ) ) {
			return new \WP_Error( 'publms_no_user', __( 'That user does not exist.', 'wpinterface-lms' ), array( 'status' => 400 ) );
		}
		if ( PostTypes::COURSE !== get_post_type( $course_id ) || 'trash' === get_post_status( $course_id ) ) {
			return new \WP_Error( 'publms_not_found', __( 'Course not found.', 'wpinterface-lms' ), array( 'status' => 404 ) );
		}
		$existing = $this->enrollments->find( $user_id, $course_id );
		if ( null !== $existing && $existing->grants_access() ) {
			return $existing;
		}
		$limit = (int) ( Meta::settings( $course_id )['max_students'] ?? 0 );
		if ( $limit > 0 && $this->enrollments->count_active( $course_id ) >= $limit && ! in_array( $source, self::PAST_LIMIT, true ) ) {
			return new \WP_Error( 'publms_course_full', __( 'This course is full.', 'wpinterface-lms' ), array( 'status' => 409 ) );
		}

		/**
		 * Filter whether a user may be enrolled. Return a WP_Error to refuse.
		 *
		 * @since 0.3.0
		 * @param true|\WP_Error $allowed   True to allow.
		 * @param int            $user_id   User.
		 * @param int            $course_id Course.
		 * @param string         $source    Source.
		 */
		$allowed = apply_filters( 'publms_can_enroll', true, $user_id, $course_id, $source );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}

		// Access length (ADR 0002): a new period from today when the course limits access.
		$expires_at ??= $this->rules?->expiry_for( $course_id );
		$enrollment   = $this->enrollments->upsert( $user_id, $course_id, sanitize_key( $source ), $source_id, $expires_at );
		if ( null === $enrollment ) {
			return new \WP_Error( 'publms_db', __( 'The enrollment could not be saved.', 'wpinterface-lms' ), array( 'status' => 500 ) );
		}
		$this->activity->record( $user_id, 'enrolled', $course_id, 0, array( 'source' => $source ) );
		$enrollment = $this->progress->recompute( $enrollment );
		$this->count_students( $course_id );

		/**
		 * Fires after a user is enrolled (or re-enrolled) in a course.
		 *
		 * @since 0.3.0
		 * @param Enrollment $enrollment The enrollment.
		 */
		do_action( 'publms_enrolled', $enrollment );
		return $enrollment;
	}

	/**
	 * Whether a user may try to enroll themselves: a logged-in user who may learn, in a published
	 * course. The REST route checks this before it runs; self_enroll() checks it again and then
	 * applies the course's enrollment mode.
	 *
	 * @param int $user_id   User.
	 * @param int $course_id Course.
	 * @return true|\WP_Error
	 */
	public function may_self_enroll( int $user_id, int $course_id ): bool|\WP_Error {
		if ( $user_id <= 0 ) {
			return new \WP_Error( 'publms_logged_out', __( 'Log in to enroll.', 'wpinterface-lms' ), array( 'status' => 401 ) );
		}
		if ( PostTypes::COURSE !== get_post_type( $course_id ) || 'publish' !== get_post_status( $course_id ) ) {
			return new \WP_Error( 'publms_not_found', __( 'Course not found.', 'wpinterface-lms' ), array( 'status' => 404 ) );
		}
		if ( ! user_can( $user_id, Capabilities::LEARN ) && ! user_can( $user_id, 'read' ) ) {
			return new \WP_Error( 'publms_forbidden', __( 'Sorry, you are not allowed to enroll.', 'wpinterface-lms' ), array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * A student enrolls themselves, as the course's enrollment mode allows.
	 *
	 * @param int $user_id   User.
	 * @param int $course_id Course.
	 * @return Enrollment|\WP_Error
	 */
	public function self_enroll( int $user_id, int $course_id ) {
		$allowed = $this->may_self_enroll( $user_id, $course_id );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}
		$mode = (string) ( Meta::settings( $course_id )['enrollment_mode'] ?? 'free' );
		if ( 'free' !== $mode ) {
			$messages = array(
				'manual' => __( 'An instructor enrolls students in this course.', 'wpinterface-lms' ),
				'closed' => __( 'Enrollment in this course is closed.', 'wpinterface-lms' ),
				'store'  => __( 'Buy this course to enroll.', 'wpinterface-lms' ),
				'paid'   => __( 'Buy this course to enroll.', 'wpinterface-lms' ),
			);
			return new \WP_Error( 'publms_enrollment_' . $mode, $messages[ $mode ] ?? $messages['closed'], array( 'status' => 403 ) );
		}
		$joinable = null === $this->rules ? true : $this->rules->can_join( $user_id, $course_id );
		if ( is_wp_error( $joinable ) ) {
			return $joinable;
		}
		return $this->enroll( $user_id, $course_id, self::SOURCE_FREE );
	}

	/**
	 * Cancel an enrollment: access ends, progress stays for the record.
	 *
	 * @param Enrollment $enrollment Enrollment.
	 * @param string     $reason     Why (manual, refund, expired...).
	 */
	public function cancel( Enrollment $enrollment, string $reason = 'manual' ): Enrollment {
		$updated = $this->enrollments->update( $enrollment, array( 'status' => Enrollment::CANCELLED ) ) ?? $enrollment;
		$this->activity->record( $enrollment->user_id, 'enrollment_cancelled', $enrollment->course_id, 0, array( 'reason' => $reason ) );
		$this->count_students( $enrollment->course_id );

		/**
		 * Fires after an enrollment is cancelled.
		 *
		 * @since 0.3.0
		 * @param Enrollment $enrollment The enrollment.
		 * @param string     $reason     Reason.
		 */
		do_action( 'publms_enrollment_cancelled', $updated, $reason );
		return $updated;
	}

	/**
	 * Cancel every enrollment an order (or another source) gave, e.g. after a full refund.
	 *
	 * @param string $source    Source.
	 * @param int    $source_id Source id.
	 * @param string $reason    Reason.
	 * @return int Enrollments cancelled.
	 */
	public function cancel_source( string $source, int $source_id, string $reason ): int {
		$count = 0;
		foreach ( $this->enrollments->by_source( $source, $source_id ) as $enrollment ) {
			if ( Enrollment::CANCELLED !== $enrollment->status ) {
				$this->cancel( $enrollment, $reason );
				++$count;
			}
		}
		return $count;
	}

	/**
	 * Start a completed course again, when the site allows retakes.
	 *
	 * @param int $user_id   User.
	 * @param int $course_id Course.
	 * @return Enrollment|\WP_Error
	 */
	public function retake( int $user_id, int $course_id ) {
		$allowed = $this->may_retake( $user_id, $course_id );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}
		$enrollment = $this->enrollments->find( $user_id, $course_id );
		if ( null === $enrollment ) {
			return new \WP_Error( 'publms_not_completed', __( 'Only a completed course can be retaken.', 'wpinterface-lms' ), array( 'status' => 400 ) );
		}
		return $this->progress->reset( $enrollment );
	}

	/**
	 * Whether a user may start a completed course again: their own completed enrollment, on a site
	 * that allows retakes. The REST route checks this before it runs, and retake() again.
	 *
	 * @param int $user_id   User.
	 * @param int $course_id Course.
	 * @return true|\WP_Error
	 */
	public function may_retake( int $user_id, int $course_id ): bool|\WP_Error {
		if ( $user_id <= 0 ) {
			return new \WP_Error( 'publms_logged_out', __( 'Log in to retake this course.', 'wpinterface-lms' ), array( 'status' => 401 ) );
		}
		$enrollment = $this->enrollments->find( $user_id, $course_id );
		if ( null === $enrollment || Enrollment::COMPLETED !== $enrollment->status ) {
			return new \WP_Error( 'publms_not_completed', __( 'Only a completed course can be retaken.', 'wpinterface-lms' ), array( 'status' => 400 ) );
		}
		/**
		 * Filter whether a student may start a completed course again (Pro: to renew an expiring
		 * certificate even when retakes are off).
		 *
		 * @since 0.7.0
		 * @param bool $allowed   Whether the site allows retakes.
		 * @param int  $user_id   User.
		 * @param int  $course_id Course.
		 */
		if ( ! apply_filters( 'publms_allow_retake', (bool) $this->options->get( 'learning', 'allow_retake' ), $user_id, $course_id ) ) {
			return new \WP_Error( 'publms_no_retake', __( 'Retaking courses is turned off on this site.', 'wpinterface-lms' ), array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * The enrollment of a user in a course, or null.
	 *
	 * @param int $user_id   User.
	 * @param int $course_id Course.
	 */
	public function find( int $user_id, int $course_id ): ?Enrollment {
		return $this->enrollments->find( $user_id, $course_id );
	}

	/**
	 * Store a course's number of students.
	 *
	 * @param int $course_id Course.
	 */
	public function count_students( int $course_id ): void {
		update_post_meta( $course_id, self::STUDENTS_META, $this->enrollments->count_active( $course_id ) );
	}
}
