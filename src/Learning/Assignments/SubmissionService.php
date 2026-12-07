<?php
/**
 * Submitting and grading assignments.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Learning\Assignments;

use PublicLMS\Content\Meta;
use PublicLMS\Content\PostTypes;
use PublicLMS\Core\Capabilities;
use PublicLMS\Learning\AccessPolicy;
use PublicLMS\Learning\ActivityLog;
use PublicLMS\Learning\EnrollmentRepository;
use PublicLMS\Learning\ProgressService;
use PublicLMS\RestApi\RestController;

defined( 'ABSPATH' ) || exit;

/**
 * Assignments (plan L3): a student submits text and files as the assignment allows; an
 * instructor grades it; a grade at or above the passing points completes the assignment in the
 * student's progress. Files are kept private and handed out through links signed for one viewer
 * that expire after an hour.
 */
final class SubmissionService {

	public const LINK_TTL = HOUR_IN_SECONDS;

	/**
	 * Constructor.
	 *
	 * @param SubmissionRepository $submissions Submissions.
	 * @param AccessPolicy         $access      Access.
	 * @param EnrollmentRepository $enrollments Enrollments.
	 * @param ProgressService      $progress    Progress.
	 * @param ActivityLog          $activity    Activity log.
	 */
	public function __construct(
		private readonly SubmissionRepository $submissions,
		private readonly AccessPolicy $access,
		private readonly EnrollmentRepository $enrollments,
		private readonly ProgressService $progress,
		private readonly ActivityLog $activity
	) {
	}

	/**
	 * Submit an assignment.
	 *
	 * @param int                        $user_id       Student.
	 * @param int                        $assignment_id Assignment.
	 * @param string                     $content       Text answer.
	 * @param list<array<string, mixed>> $files         Uploaded files ($_FILES entries).
	 * @param bool                       $from_request  Whether the files came with this request.
	 * @return Submission|\WP_Error
	 */
	public function submit( int $user_id, int $assignment_id, string $content, array $files, bool $from_request = true ) {
		$allowed = $this->may_submit( $user_id, $assignment_id );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}
		$course_id  = (int) get_post_meta( $assignment_id, Meta::COURSE_ID, true );
		$enrollment = $this->enrollments->find( $user_id, $course_id );
		if ( null === $enrollment ) {
			return new \WP_Error( 'publms_forbidden', __( 'Enroll in the course to submit this assignment.', 'wpinterface-lms' ), array( 'status' => 403 ) );
		}
		$settings = Meta::settings( $assignment_id );
		$latest   = $this->submissions->latest( $user_id, $assignment_id );
		if ( null !== $latest && empty( $settings['allow_resubmit'] ) ) {
			return new \WP_Error( 'publms_already_submitted', __( 'You already submitted this assignment.', 'wpinterface-lms' ), array( 'status' => 409 ) );
		}
		if ( null !== $latest && Submission::GRADED === $latest->status && null !== $latest->grade && $latest->grade >= (float) $settings['passing_points'] ) {
			return new \WP_Error( 'publms_already_passed', __( 'You already passed this assignment.', 'wpinterface-lms' ), array( 'status' => 409 ) );
		}
		// Plain text, as typed into the answer box: no markup from students.
		$content = empty( $settings['allow_text'] ) ? '' : sanitize_textarea_field( $content );
		$files   = array_values( array_filter( $files, static fn( $f ): bool => is_array( $f ) && UPLOAD_ERR_NO_FILE !== (int) ( $f['error'] ?? UPLOAD_ERR_NO_FILE ) ) );
		if ( array() !== $files && empty( $settings['allow_files'] ) ) {
			return new \WP_Error( 'publms_no_files', __( 'This assignment does not take files.', 'wpinterface-lms' ), array( 'status' => 400 ) );
		}
		if ( count( $files ) > (int) $settings['max_files'] ) {
			/* translators: %d: number of files. */
			return new \WP_Error( 'publms_too_many_files', sprintf( _n( 'You can attach %d file.', 'You can attach up to %d files.', (int) $settings['max_files'], 'wpinterface-lms' ), (int) $settings['max_files'] ), array( 'status' => 400 ) );
		}
		if ( '' === trim( wp_strip_all_tags( $content ) ) && array() === $files ) {
			return new \WP_Error( 'publms_empty_submission', __( 'Write an answer or attach a file.', 'wpinterface-lms' ), array( 'status' => 400 ) );
		}

		$extensions = array_values( array_filter( array_map( static fn( string $e ): string => strtolower( trim( $e, " .\t" ) ), explode( ',', (string) $settings['file_types'] ) ) ) );
		$stored     = array();
		foreach ( $files as $file ) {
			$result = PrivateUploads::store( $file, $extensions, (int) $settings['max_file_mb'] * MB_IN_BYTES, $from_request );
			if ( is_wp_error( $result ) ) {
				PrivateUploads::delete( $stored );
				return $result;
			}
			$stored[] = $result;
		}
		$submission = $this->submissions->create( $user_id, $assignment_id, $course_id, $content, $stored );
		if ( null === $submission ) {
			PrivateUploads::delete( $stored );
			return new \WP_Error( 'publms_db', __( 'The submission could not be saved.', 'wpinterface-lms' ), array( 'status' => 500 ) );
		}
		$this->activity->record( $user_id, 'assignment_submitted', $course_id, $assignment_id, array( 'submission' => $submission->id ) );
		$current = $this->progress->statuses( $enrollment )[ $assignment_id ] ?? '';
		if ( ProgressService::COMPLETED !== $current ) {
			$this->progress->set( $enrollment, $assignment_id, 'assignment', ProgressService::SUBMITTED, array( 'submission' => $submission->id ) );
		}

		/**
		 * Fires after an assignment is submitted.
		 *
		 * @since 0.3.0
		 * @param Submission $submission The submission.
		 */
		do_action( 'publms_assignment_submitted', $submission );
		return $submission;
	}

	/**
	 * Grade a submission.
	 *
	 * @param int    $submission_id Submission.
	 * @param float  $grade         Points.
	 * @param string $feedback      Feedback.
	 * @param int    $grader_id     Instructor.
	 * @return Submission|\WP_Error
	 */
	public function grade( int $submission_id, float $grade, string $feedback, int $grader_id ) {
		$submission = $this->submissions->get( $submission_id );
		if ( null === $submission ) {
			return new \WP_Error( 'publms_not_found', __( 'Submission not found.', 'wpinterface-lms' ), array( 'status' => 404 ) );
		}
		if ( ! $this->may_grade( $grader_id, $submission->course_id ) ) {
			return new \WP_Error( 'publms_forbidden', __( 'Sorry, you are not allowed to grade this.', 'wpinterface-lms' ), array( 'status' => 403 ) );
		}
		$settings = Meta::settings( $submission->assignment_id );
		$max      = (float) $settings['max_points'];
		$grade    = max( 0.0, min( $max, round( $grade, 2 ) ) );
		$graded   = $this->submissions->grade( $submission->id, $grade, sanitize_textarea_field( $feedback ), $grader_id ) ?? $submission;
		$passed   = $grade >= (float) $settings['passing_points'];
		$this->activity->record(
			$submission->user_id,
			'assignment_graded',
			$submission->course_id,
			$submission->assignment_id,
			array(
				'grade'  => $grade,
				'passed' => $passed,
			)
		);
		$enrollment = $this->enrollments->find( $submission->user_id, $submission->course_id );
		if ( null !== $enrollment ) {
			$current = $this->progress->statuses( $enrollment )[ $submission->assignment_id ] ?? '';
			if ( ProgressService::COMPLETED !== $current ) {
				$this->progress->set(
					$enrollment,
					$submission->assignment_id,
					'assignment',
					$passed ? ProgressService::COMPLETED : ProgressService::FAILED,
					array(
						'submission' => $submission->id,
						'grade'      => $grade,
					)
				);
			}
		}

		/**
		 * Fires after a submission is graded.
		 *
		 * @since 0.3.0
		 * @param Submission $submission The graded submission.
		 * @param bool       $passed     Whether the grade passes.
		 */
		do_action( 'publms_assignment_graded', $graded, $passed );
		return $graded;
	}

	/**
	 * Whether a user may submit an assignment: a logged-in, enrolled student who may open it. The
	 * REST route checks this before it runs, and submit() again.
	 *
	 * @param int $user_id       User.
	 * @param int $assignment_id Assignment.
	 * @return true|\WP_Error
	 */
	public function may_submit( int $user_id, int $assignment_id ): bool|\WP_Error {
		if ( PostTypes::ASSIGNMENT !== get_post_type( $assignment_id ) ) {
			return new \WP_Error( 'publms_not_found', __( 'Assignment not found.', 'wpinterface-lms' ), array( 'status' => 404 ) );
		}
		$course_id  = (int) get_post_meta( $assignment_id, Meta::COURSE_ID, true );
		$enrollment = $this->enrollments->find( $user_id, $course_id );
		$decision   = $this->access->can_access_item( $user_id, $assignment_id );
		if ( $user_id <= 0 || ! $decision->granted || null === $enrollment ) {
			return new \WP_Error( 'publms_forbidden', $user_id <= 0 ? __( 'Log in to submit.', 'wpinterface-lms' ) : __( 'Enroll in the course to submit this assignment.', 'wpinterface-lms' ), array( 'status' => $user_id <= 0 ? 401 : 403 ) );
		}
		return true;
	}

	/**
	 * Whether a user may see a submission: its student, or a grader of its course.
	 *
	 * @param int        $user_id    User.
	 * @param Submission $submission Submission.
	 */
	public function may_view( int $user_id, Submission $submission ): bool {
		return $user_id > 0 && ( $submission->user_id === $user_id || $this->may_grade( $user_id, $submission->course_id ) );
	}

	/**
	 * Whether a user may grade a course's assignments.
	 *
	 * @param int $user_id   User.
	 * @param int $course_id Course.
	 */
	public function may_grade( int $user_id, int $course_id ): bool {
		return user_can( $user_id, Capabilities::GRADE ) && user_can( $user_id, 'edit_post', $course_id );
	}

	/**
	 * A download link for one file, signed for one viewer and valid for an hour.
	 *
	 * @param Submission $submission Submission.
	 * @param int        $index      File index.
	 * @param int        $viewer_id  The user the link is for.
	 */
	public function file_url( Submission $submission, int $index, int $viewer_id ): string {
		$expires = time() + self::LINK_TTL;
		return add_query_arg(
			array(
				'viewer'  => $viewer_id,
				'expires' => $expires,
				'sig'     => self::signature( $submission->id, $index, $viewer_id, $expires ),
			),
			rest_url( RestController::NAMESPACE . '/submissions/' . $submission->id . '/files/' . $index )
		);
	}

	/**
	 * Whether a signed link is valid: the signature matches, it has not expired, and the viewer
	 * may still see the submission.
	 *
	 * @param Submission $submission Submission.
	 * @param int        $index      File index.
	 * @param int        $viewer_id  Viewer from the link.
	 * @param int        $expires    Expiry from the link.
	 * @param string     $sig        Signature from the link.
	 */
	public function verify_link( Submission $submission, int $index, int $viewer_id, int $expires, string $sig ): bool {
		return $expires >= time()
			&& hash_equals( self::signature( $submission->id, $index, $viewer_id, $expires ), $sig )
			&& $this->may_view( $viewer_id, $submission );
	}

	/**
	 * The HMAC of a link's fields with the site's own secret.
	 *
	 * @param int $submission_id Submission.
	 * @param int $index         File index.
	 * @param int $viewer_id     Viewer.
	 * @param int $expires       Expiry.
	 */
	private static function signature( int $submission_id, int $index, int $viewer_id, int $expires ): string {
		return hash_hmac( 'sha256', implode( '|', array( 'submission-file', $submission_id, $index, $viewer_id, $expires ) ), wp_salt( 'auth' ) );
	}
}
