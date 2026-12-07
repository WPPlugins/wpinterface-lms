<?php
/**
 * Front-end forms without JavaScript.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Frontend;

use PublicLMS\Learning\Assignments\SubmissionService;
use PublicLMS\Learning\Community\QuestionService;
use PublicLMS\Learning\Community\ReviewService;
use PublicLMS\Learning\EnrollmentService;
use PublicLMS\Learning\LessonService;
use PublicLMS\Learning\Quiz\AttemptService;
use PublicLMS\Learning\RestApi\WorkController;

defined( 'ABSPATH' ) || exit;

/**
 * Every action on the front end works as a plain form posted to admin-post.php (the
 * Interactivity API enhances the same forms through REST). Each action checks its own nonce,
 * calls the same service the REST route calls, and redirects back with a signed notice.
 */
final class FormHandler {

	/**
	 * Actions and their handler methods.
	 */
	// Enrollments whose rating invitation the student dismissed (adoption plan R11).
	public const RATING_DISMISSED = '_publms_rating_dismissed';

	public const ACTIONS = array(
		'publms_enroll'     => 'enroll',
		'publms_retake'     => 'retake',
		'publms_complete'   => 'complete',
		'publms_quiz_start' => 'quiz_start',
		'publms_quiz'       => 'quiz_submit',
		'publms_assignment' => 'assignment',
		'publms_review'     => 'review',
		'publms_rate_later' => 'rate_later',
		'publms_ask'        => 'ask',
		'publms_answer'     => 'answer',
		'publms_apply'      => 'apply',
		'publms_profile'    => 'profile',
		'publms_grade'      => 'grade',
		'publms_resolve'    => 'resolve',
	);

	/**
	 * Constructor.
	 *
	 * @param EnrollmentService $enrollment  Enrollment.
	 * @param LessonService     $lessons     Lessons.
	 * @param AttemptService    $attempts    Quizzes.
	 * @param SubmissionService $submissions Assignments.
	 * @param ReviewService     $reviews     Reviews.
	 * @param QuestionService   $questions   Q&A.
	 */
	public function __construct(
		private readonly EnrollmentService $enrollment,
		private readonly LessonService $lessons,
		private readonly AttemptService $attempts,
		private readonly SubmissionService $submissions,
		private readonly ReviewService $reviews,
		private readonly QuestionService $questions
	) {
	}

	/**
	 * Attach hooks.
	 */
	public function hooks(): void {
		foreach ( array_keys( self::ACTIONS ) as $action ) {
			add_action( 'admin_post_' . $action, array( $this, 'handle' ) );
			add_action( 'admin_post_nopriv_' . $action, array( $this, 'logged_out' ) );
		}
	}

	/**
	 * The hidden fields a form needs: action, nonce and where to come back.
	 *
	 * @param string $action      One of the ACTIONS keys.
	 * @param string $redirect_to Where to return; the current URL by default.
	 */
	public static function fields( string $action, string $redirect_to = '' ): string {
		$redirect_to = '' !== $redirect_to ? $redirect_to : self::current_url();
		return sprintf( '<input type="hidden" name="action" value="%s">', esc_attr( $action ) )
			. wp_nonce_field( $action, '_publms_nonce', false, false )
			. sprintf( '<input type="hidden" name="redirect_to" value="%s">', esc_url( $redirect_to ) );
	}

	/**
	 * Where forms post.
	 */
	public static function action_url(): string {
		return admin_url( 'admin-post.php' );
	}

	/**
	 * Visitors are sent to log in and come back.
	 */
	public function logged_out(): void {
		wp_safe_redirect( wp_login_url( $this->back() ) );
		exit;
	}

	/**
	 * Route a posted form to its handler.
	 */
	public function handle(): void {
		$action = sanitize_key( (string) current_action() );
		$action = (string) preg_replace( '/^admin_post_/', '', $action );
		if ( ! isset( self::ACTIONS[ $action ] ) ) {
			wp_die( esc_html__( 'Unknown action.', 'wpinterface-lms' ), '', array( 'response' => 400 ) );
		}
		if ( ! isset( $_POST['_publms_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['_publms_nonce'] ) ), $action ) ) {
			$this->finish( new \WP_Error( 'publms_nonce', __( 'This form expired. Load the page again and retry.', 'wpinterface-lms' ) ), '' );
		}
		$method = self::ACTIONS[ $action ];
		$this->{$method}( get_current_user_id() );
	}

	/**
	 * Enroll in a course.
	 *
	 * @param int $user_id User.
	 */
	private function enroll( int $user_id ): void {
		$course = self::int( 'course_id' );
		$result = $this->enrollment->self_enroll( $user_id, $course );
		if ( is_wp_error( $result ) ) {
			$this->finish( $result, '' );
		}
		/**
		 * Filter where a student goes after enrolling: the first item by default.
		 *
		 * @since 0.3.0
		 * @param string $url       URL.
		 * @param int    $course_id Course.
		 */
		$next = (string) apply_filters( 'publms_after_enroll_url', $this->first_item_url( $course ), $course );
		// The next page tells analytics tools about the enrollment (adoption plan I12).
		$to = add_query_arg(
			array(
				'publms_event'  => 'enrolled',
				'publms_course' => $course,
			),
			'' !== $next ? $next : $this->back()
		);
		$this->finish( true, __( 'You are enrolled. Start learning whenever you are ready.', 'wpinterface-lms' ), $to );
	}

	/**
	 * Retake a completed course.
	 *
	 * @param int $user_id User.
	 */
	private function retake( int $user_id ): void {
		$course = self::int( 'course_id' );
		$result = $this->enrollment->retake( $user_id, $course );
		$this->finish( is_wp_error( $result ) ? $result : true, __( 'Your progress was reset. Start the course again from the top.', 'wpinterface-lms' ), is_wp_error( $result ) ? null : $this->first_item_url( $course ) );
	}

	/**
	 * Mark a lesson complete, then go to the next item when asked.
	 *
	 * @param int $user_id User.
	 */
	private function complete( int $user_id ): void {
		$result = $this->lessons->complete( $user_id, self::int( 'item_id' ) );
		$next   = esc_url_raw( wp_unslash( (string) ( $_POST['next'] ?? '' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in handle().
		$this->finish( is_wp_error( $result ) ? $result : true, __( 'Lesson completed.', 'wpinterface-lms' ), '' !== $next ? $next : null );
	}

	/**
	 * Start (or resume) a quiz attempt.
	 *
	 * @param int $user_id User.
	 */
	private function quiz_start( int $user_id ): void {
		$result = $this->attempts->start( $user_id, self::int( 'quiz_id' ) );
		$this->finish( is_wp_error( $result ) ? $result : true, '' );
	}

	/**
	 * Submit a quiz attempt; the result shows on the quiz page.
	 *
	 * @param int $user_id User.
	 */
	private function quiz_submit( int $user_id ): void {
		$answers = array();
		// Plain text (choices are ids, written answers are text); each grader checks its own shape too.
		$posted = isset( $_POST['answers'] ) ? map_deep( wp_unslash( (array) $_POST['answers'] ), 'sanitize_textarea_field' ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in handle().
		foreach ( (array) $posted as $question => $answer ) {
			$answers[ (int) $question ] = $answer;
		}
		$result = $this->attempts->submit( self::int( 'attempt_id' ), $user_id, $answers );
		if ( is_wp_error( $result ) ) {
			$this->finish( $result, '' );
		}
		$back = add_query_arg( 'attempt', $result->id, $this->back() );
		$this->finish( true, $result->passed ? __( 'Quiz submitted. You passed.', 'wpinterface-lms' ) : __( 'Quiz submitted.', 'wpinterface-lms' ), $back );
	}

	/**
	 * Submit an assignment, with files.
	 *
	 * @param int $user_id User.
	 */
	private function assignment( int $user_id ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in handle().
		$content = isset( $_POST['content'] ) && is_string( $_POST['content'] ) ? sanitize_textarea_field( wp_unslash( $_POST['content'] ) ) : '';
		$files   = WorkController::files( $_FILES ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotValidated -- Nonce verified in handle(); each file's fields sanitized by PrivateUploads::clean() and its type checked by PrivateUploads::store().
		$result  = $this->submissions->submit( $user_id, self::int( 'assignment_id' ), $content, $files );
		$this->finish( is_wp_error( $result ) ? $result : true, __( 'Your work was submitted. You will get an email when it is graded.', 'wpinterface-lms' ) );
	}

	/**
	 * Review a course.
	 *
	 * @param int $user_id User.
	 */
	private function review( int $user_id ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in handle().
		$text   = sanitize_textarea_field( wp_unslash( (string) ( $_POST['text'] ?? '' ) ) );
		$result = $this->reviews->submit( $user_id, self::int( 'course_id' ), self::int( 'rating' ), $text );
		$this->finish( is_wp_error( $result ) ? $result : true, __( 'Thank you for your review.', 'wpinterface-lms' ) );
	}

	/**
	 * "Not now" on the rating invitation (adoption plan R11): not shown again for this enrollment.
	 *
	 * @param int $user_id User.
	 */
	private function rate_later( int $user_id ): void {
		$enrollment = self::int( 'enrollment_id' );
		$dismissed  = (array) get_user_meta( $user_id, self::RATING_DISMISSED, true );
		if ( $enrollment > 0 && ! in_array( $enrollment, $dismissed, true ) ) {
			$dismissed[] = $enrollment;
			update_user_meta( $user_id, self::RATING_DISMISSED, array_slice( array_values( array_map( 'intval', $dismissed ) ), -200 ) );
		}
		$this->finish( true, '' );
	}

	/**
	 * Whether a student said "Not now" to rating a course they finished.
	 *
	 * @param int $user_id       User.
	 * @param int $enrollment_id Enrollment.
	 */
	public static function rating_dismissed( int $user_id, int $enrollment_id ): bool {
		return in_array( $enrollment_id, array_map( 'intval', (array) get_user_meta( $user_id, self::RATING_DISMISSED, true ) ), true );
	}

	/**
	 * Ask a question.
	 *
	 * @param int $user_id User.
	 */
	private function ask( int $user_id ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in handle().
		$text   = sanitize_textarea_field( wp_unslash( (string) ( $_POST['text'] ?? '' ) ) );
		$result = $this->questions->ask( $user_id, self::int( 'course_id' ), $text, self::int( 'item_id' ) );
		$this->finish( is_wp_error( $result ) ? $result : true, __( 'Your question was posted.', 'wpinterface-lms' ) );
	}

	/**
	 * Answer a question.
	 *
	 * @param int $user_id User.
	 */
	private function answer( int $user_id ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in handle().
		$text   = sanitize_textarea_field( wp_unslash( (string) ( $_POST['text'] ?? '' ) ) );
		$result = $this->questions->answer( $user_id, self::int( 'question_id' ), $text );
		$this->finish( is_wp_error( $result ) ? $result : true, __( 'Your answer was posted.', 'wpinterface-lms' ) );
	}

	/**
	 * Apply to teach.
	 *
	 * @param int $user_id User.
	 */
	private function apply( int $user_id ): void {
		$service = View::service( \PublicLMS\People\InstructorService::class );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in handle().
		$message = sanitize_textarea_field( wp_unslash( (string) ( $_POST['message'] ?? '' ) ) );
		$result  = null === $service ? new \WP_Error( 'publms_closed', __( 'This site does not take instructor applications.', 'wpinterface-lms' ) ) : $service->apply( $user_id, $message );
		$this->finish( $result, __( 'Thank you. Your application was sent; you will get an email with the decision.', 'wpinterface-lms' ) );
	}

	/**
	 * Save the student's own profile: the bio and whether it is public.
	 *
	 * @param int $user_id User.
	 */
	private function profile( int $user_id ): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified in handle().
		$bio    = sanitize_textarea_field( wp_unslash( (string) ( $_POST['bio'] ?? '' ) ) );
		$public = ! empty( $_POST['public'] );
		$emails = isset( $_POST['emails'] ) && is_array( $_POST['emails'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['emails'] ) ) : array();
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		\PublicLMS\Learning\Emails\EmailTemplates::set_preferences( $user_id, array_values( $emails ) );
		wp_update_user(
			array(
				'ID'          => $user_id,
				'description' => mb_substr( $bio, 0, 2000 ),
			)
		);
		update_user_meta( $user_id, \PublicLMS\People\Profiles::PUBLIC_META, $public ? 1 : 0 );
		$this->finish( true, __( 'Your profile was saved.', 'wpinterface-lms' ) );
	}

	/**
	 * Grade an assignment submission from the front-end instructor area.
	 *
	 * @param int $user_id Grader.
	 */
	private function grade( int $user_id ): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified in handle().
		$grade    = isset( $_POST['grade'] ) ? (float) sanitize_text_field( wp_unslash( (string) $_POST['grade'] ) ) : -1.0;
		$feedback = sanitize_textarea_field( wp_unslash( (string) ( $_POST['feedback'] ?? '' ) ) );
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		$service = View::service( SubmissionService::class );
		$result  = null === $service ? new \WP_Error( 'publms_missing', __( 'Grading is not available.', 'wpinterface-lms' ) ) : $service->grade( self::int( 'submission_id' ), $grade, $feedback, $user_id );
		$this->finish( is_wp_error( $result ) ? $result : true, __( 'Grade saved. The student gets an email.', 'wpinterface-lms' ) );
	}

	/**
	 * Mark a question answered (or open again).
	 *
	 * @param int $user_id User.
	 */
	private function resolve( int $user_id ): void {
		$result = $this->questions->resolve( $user_id, self::int( 'question_id' ), ! empty( $_POST['resolved'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in handle().
		$this->finish( is_wp_error( $result ) ? $result : true, __( 'Question updated.', 'wpinterface-lms' ) );
	}

	/**
	 * Redirect with the outcome and stop.
	 *
	 * @param true|\WP_Error $result  Outcome.
	 * @param string         $success Message on success ('' for none).
	 * @param string|null    $to      Destination on success; back by default.
	 * @return never
	 */
	private function finish( $result, string $success, ?string $to = null ) {
		if ( is_wp_error( $result ) ) {
			wp_safe_redirect( Notices::url( $this->back(), $result->get_error_message(), 'error' ) );
			exit;
		}
		$url = $to ?? $this->back();
		wp_safe_redirect( '' === $success ? $url : Notices::url( $url, $success ) );
		exit;
	}

	/**
	 * The page the form came from, on this site only.
	 */
	private function back(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- A destination, validated below.
		$raw = isset( $_REQUEST['redirect_to'] ) ? esc_url_raw( wp_unslash( (string) $_REQUEST['redirect_to'] ) ) : '';
		$url = wp_validate_redirect( $raw, '' );
		if ( '' === $url ) {
			$url = (string) wp_get_referer();
		}
		return '' !== $url ? $url : home_url( '/' );
	}

	/**
	 * The first item of a course.
	 *
	 * @param int $course_id Course.
	 */
	private function first_item_url( int $course_id ): string {
		$tree = get_post_meta( $course_id, \PublicLMS\Content\Meta::CURRICULUM, true );
		foreach ( is_array( $tree ) ? (array) ( $tree['sections'] ?? array() ) : array() as $section ) {
			foreach ( (array) ( $section['items'] ?? array() ) as $item ) {
				if ( 'publish' === ( $item['status'] ?? 'publish' ) ) {
					return (string) get_permalink( (int) $item['id'] );
				}
			}
		}
		return '';
	}

	/**
	 * An integer from the posted form.
	 *
	 * @param string $key Field.
	 */
	private static function int( string $key ): int {
		return isset( $_POST[ $key ] ) ? absint( wp_unslash( $_POST[ $key ] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in handle().
	}

	/**
	 * The URL of the current request.
	 */
	public static function current_url(): string {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( (string) $_SERVER['REQUEST_URI'] ) ) : '/';
		$home = wp_parse_url( home_url( '/' ) );
		$base = ( $home['scheme'] ?? 'http' ) . '://' . ( $home['host'] ?? '' ) . ( isset( $home['port'] ) ? ':' . $home['port'] : '' );
		return remove_query_arg( array( 'publms_msg', 'publms_type', 'publms_sig', 'attempt' ), esc_url_raw( $base . $uri ) );
	}
}
