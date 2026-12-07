<?php
/**
 * Opening and completing items.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Learning;

use PublicLMS\Content\ItemType;
use PublicLMS\Content\Meta;
use PublicLMS\Core\Settings\Options;

defined( 'ABSPATH' ) || exit;

/**
 * What happens when a student opens an item (it is marked started, and a lesson completes at
 * once when the site completes lessons automatically) and when they mark a lesson complete.
 * Quizzes and assignments complete through their own engines, never by a click.
 */
final class LessonService {

	/**
	 * Constructor.
	 *
	 * @param AccessPolicy         $access      Access.
	 * @param EnrollmentRepository $enrollments Enrollments.
	 * @param ProgressService      $progress    Progress.
	 * @param Options              $options     Settings.
	 */
	public function __construct(
		private readonly AccessPolicy $access,
		private readonly EnrollmentRepository $enrollments,
		private readonly ProgressService $progress,
		private readonly Options $options
	) {
	}

	/**
	 * Record that a student opened an item.
	 *
	 * @param int $user_id User.
	 * @param int $item_id Item.
	 */
	public function opened( int $user_id, int $item_id ): void {
		$type       = ItemType::from_post_type( (string) get_post_type( $item_id ) );
		$course_id  = (int) get_post_meta( $item_id, Meta::COURSE_ID, true );
		$enrollment = $this->enrollments->find( $user_id, $course_id );
		if ( null === $type || null === $enrollment || ! $enrollment->grants_access() ) {
			return;
		}
		$this->progress->start( $enrollment, $item_id, $type->value );
		if ( ItemType::Lesson === $type && 'automatic' === $this->options->get( 'learning', 'complete_mode' ) ) {
			$this->complete( $user_id, $item_id );
		}
	}

	/**
	 * Whether a user may mark a lesson complete: an enrolled student who may open it. The REST
	 * route checks this before it runs, and complete() again.
	 *
	 * @param int $user_id User.
	 * @param int $item_id Lesson.
	 * @return true|\WP_Error
	 */
	public function may_complete( int $user_id, int $item_id ): bool|\WP_Error {
		if ( ItemType::Lesson !== ItemType::from_post_type( (string) get_post_type( $item_id ) ) ) {
			return new \WP_Error( 'publms_not_lesson', __( 'Only lessons are marked complete; quizzes and assignments complete when you pass them.', 'wpinterface-lms' ), array( 'status' => 400 ) );
		}
		$course_id  = (int) get_post_meta( $item_id, Meta::COURSE_ID, true );
		$enrollment = $this->enrollments->find( $user_id, $course_id );
		$decision   = $this->access->can_access_item( $user_id, $item_id );
		if ( null === $enrollment || ! $enrollment->grants_access() || ! $decision->granted ) {
			return new \WP_Error( 'publms_forbidden', $user_id <= 0 ? __( 'Log in to save your progress.', 'wpinterface-lms' ) : __( 'Enroll in the course to save your progress.', 'wpinterface-lms' ), array( 'status' => $user_id <= 0 ? 401 : 403 ) );
		}
		return true;
	}

	/**
	 * Mark a lesson complete.
	 *
	 * @param int $user_id User.
	 * @param int $item_id Lesson.
	 * @return Enrollment|\WP_Error The enrollment after the change.
	 */
	public function complete( int $user_id, int $item_id ) {
		$allowed = $this->may_complete( $user_id, $item_id );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}
		$course_id  = (int) get_post_meta( $item_id, Meta::COURSE_ID, true );
		$enrollment = $this->enrollments->find( $user_id, $course_id );
		if ( null === $enrollment ) {
			return new \WP_Error( 'publms_forbidden', __( 'Enroll in the course to save your progress.', 'wpinterface-lms' ), array( 'status' => 403 ) );
		}
		if ( ProgressService::COMPLETED === ( $this->progress->statuses( $enrollment )[ $item_id ] ?? '' ) ) {
			return $enrollment;
		}

		/**
		 * Filters whether a student may mark a lesson complete now (Pro: watch-time rules).
		 *
		 * @since 0.7.0
		 * @param true|\WP_Error $allowed True, or why not.
		 * @param int            $user_id Student.
		 * @param int            $item_id Lesson.
		 */
		$allowed = apply_filters( 'publms_can_complete_lesson', true, $user_id, $item_id );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}
		return $this->progress->set( $enrollment, $item_id, 'lesson', ProgressService::COMPLETED );
	}
}
