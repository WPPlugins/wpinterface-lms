<?php
/**
 * Quiz attempt and assignment routes.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Learning\RestApi;

use PublicLMS\Learning\Assignments\PrivateUploads;
use PublicLMS\Learning\Assignments\Submission;
use PublicLMS\Learning\Assignments\SubmissionRepository;
use PublicLMS\Learning\Assignments\SubmissionService;
use PublicLMS\Learning\Quiz\Attempt;
use PublicLMS\Learning\Quiz\AttemptRepository;
use PublicLMS\Learning\Quiz\AttemptService;
use PublicLMS\RestApi\RestController;

defined( 'ABSPATH' ) || exit;

/**
 * Students' work and its grading:
 *
 * - GET, POST /quizzes/{id}/attempts: my attempts and the open one; start or resume one.
 * - POST /attempts/{id}/submit; GET /attempts/{id}: the result (owner or grader).
 * - POST /attempts/{id}/grade: grade one answer that needs a person.
 * - POST /assignments/{id}/submissions (multipart); GET /assignments/{id}/submissions/me.
 * - GET /submissions/{id}; POST /submissions/{id}/grade.
 * - GET /submissions/{id}/files/{index}: a file, through a link signed for one viewer.
 */
final class WorkController extends RestController {

	/**
	 * Constructor.
	 *
	 * @param AttemptService       $attempts        Attempts.
	 * @param AttemptRepository    $attempt_store   Attempt storage.
	 * @param SubmissionService    $submissions     Submissions.
	 * @param SubmissionRepository $submission_store Submission storage.
	 */
	public function __construct(
		private readonly AttemptService $attempts,
		private readonly AttemptRepository $attempt_store,
		private readonly SubmissionService $submissions,
		private readonly SubmissionRepository $submission_store
	) {
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		register_rest_route(
			self::NAMESPACE,
			'/quizzes/(?P<id>\d+)/attempts',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'my_attempts' ),
					'permission_callback' => array( $this, 'can_take_quiz' ),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'start' ),
					'permission_callback' => array( $this, 'can_take_quiz' ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/attempts/(?P<id>\d+)',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'attempt' ),
				'permission_callback' => array( $this, 'can_view_attempt' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/attempts/(?P<id>\d+)/draft',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => function ( \WP_REST_Request $request ) {
					$saved = $this->attempts->save_draft( (int) $request['id'], get_current_user_id(), array_values( (array) $request['answers'] ) );
					return is_wp_error( $saved ) ? $saved : self::private_response( array( 'saved' => true ) );
				},
				'permission_callback' => array( $this, 'owns_attempt' ),
				'args'                => array(
					'answers' => array(
						'type'    => 'array',
						'default' => array(),
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/attempts/(?P<id>\d+)/submit',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'submit' ),
				'permission_callback' => array( $this, 'owns_attempt' ),
				'args'                => array(
					'answers' => array(
						'type'    => 'object',
						'default' => array(),
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/attempts/(?P<id>\d+)/grade',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'grade_attempt' ),
				'permission_callback' => array( $this, 'can_grade_attempt' ),
				'args'                => array(
					'question' => array(
						'type'     => 'integer',
						'required' => true,
					),
					'points'   => array(
						'type'     => 'number',
						'required' => true,
					),
					'feedback' => array(
						'type'    => 'string',
						'default' => '',
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/assignments/(?P<id>\d+)/submissions',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'submit_assignment' ),
				'permission_callback' => array( $this, 'can_submit' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/assignments/(?P<id>\d+)/submissions/me',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'my_submission' ),
				'permission_callback' => array( $this, 'can_submit' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/submissions/(?P<id>\d+)',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'submission' ),
				'permission_callback' => array( $this, 'can_view_submission' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/submissions/(?P<id>\d+)/grade',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'grade_submission' ),
				'permission_callback' => array( $this, 'can_grade_submission' ),
				'args'                => array(
					'grade'    => array(
						'type'     => 'number',
						'required' => true,
					),
					'feedback' => array(
						'type'    => 'string',
						'default' => '',
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/submissions/(?P<id>\d+)/files/(?P<index>\d+)',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'file' ),
				// The signed link is the permission: it names its viewer, and that viewer's rights
				// are checked again when it is used (cookie requests carry no REST nonce).
				'permission_callback' => '__return_true',
				'args'                => array(
					'viewer'  => array(
						'type'     => 'integer',
						'required' => true,
					),
					'expires' => array(
						'type'     => 'integer',
						'required' => true,
					),
					'sig'     => array(
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_key',
						'required'          => true,
					),
				),
			)
		);
	}

	/**
	 * Permission for /quizzes/{id}/attempts: a logged-in user who may open the quiz.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return bool|\WP_Error
	 */
	public function can_take_quiz( \WP_REST_Request $request ) {
		return $this->attempts->may_take( get_current_user_id(), (int) $request['id'] );
	}

	/**
	 * Permission for GET /attempts/{id}: the attempt's student, or a grader of its course.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return bool|\WP_Error
	 */
	public function can_view_attempt( \WP_REST_Request $request ) {
		$user = get_current_user_id();
		if ( $user <= 0 ) {
			return self::forbidden();
		}
		$attempt = $this->attempt_store->get( (int) $request['id'] );
		if ( null === $attempt || ( $attempt->user_id !== $user && ! $this->attempts->may_grade( $user, $attempt->course_id ) ) ) {
			return self::not_found( __( 'Attempt not found.', 'wpinterface-lms' ) );
		}
		return true;
	}

	/**
	 * Permission for saving and submitting an attempt: the attempt's own student.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return bool|\WP_Error
	 */
	public function owns_attempt( \WP_REST_Request $request ) {
		return is_user_logged_in() ? $this->attempts->owns( get_current_user_id(), (int) $request['id'] ) : self::forbidden();
	}

	/**
	 * Permission for /assignments/{id}/submissions: an enrolled student who may open the assignment.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return bool|\WP_Error
	 */
	public function can_submit( \WP_REST_Request $request ) {
		return $this->submissions->may_submit( get_current_user_id(), (int) $request['id'] );
	}

	/**
	 * Permission for GET /submissions/{id}: the submission's student, or a grader of its course.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return bool|\WP_Error
	 */
	public function can_view_submission( \WP_REST_Request $request ) {
		$user = get_current_user_id();
		if ( $user <= 0 ) {
			return self::forbidden();
		}
		$submission = $this->submission_store->get( (int) $request['id'] );
		if ( null === $submission || ! $this->submissions->may_view( $user, $submission ) ) {
			return self::not_found( __( 'Submission not found.', 'wpinterface-lms' ) );
		}
		return true;
	}

	/**
	 * Permission for POST /attempts/{id}/grade: the user grades in the attempt's course.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return true|\WP_Error
	 */
	public function can_grade_attempt( \WP_REST_Request $request ) {
		$attempt = $this->attempt_store->get( (int) $request['id'] );
		return is_user_logged_in() && null !== $attempt && $this->attempts->may_grade( get_current_user_id(), $attempt->course_id ) ? true : self::forbidden();
	}

	/**
	 * Permission for POST /submissions/{id}/grade: the user grades in the submission's course.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return true|\WP_Error
	 */
	public function can_grade_submission( \WP_REST_Request $request ) {
		$submission = $this->submission_store->get( (int) $request['id'] );
		return null !== $submission && $this->submissions->may_grade( get_current_user_id(), $submission->course_id ) ? true : self::forbidden();
	}

	/**
	 * GET /quizzes/{id}/attempts.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function my_attempts( \WP_REST_Request $request ): \WP_REST_Response {
		$user = get_current_user_id();
		$quiz = (int) $request['id'];
		$open = $this->attempts->open( $user, $quiz );
		return self::private_response(
			array(
				'usage'    => $this->attempts->usage( $user, $quiz ),
				'open'     => null === $open ? null : $open->to_array() + array( 'questions' => $this->attempts->public_questions( $open ) ),
				'attempts' => array_map( static fn( Attempt $a ): array => $a->to_array(), array_values( array_filter( $this->attempt_store->for_user( $user, $quiz ), static fn( Attempt $a ): bool => Attempt::STARTED !== $a->status ) ) ),
			)
		);
	}

	/**
	 * POST /quizzes/{id}/attempts.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function start( \WP_REST_Request $request ) {
		$attempt = $this->attempts->start( get_current_user_id(), (int) $request['id'] );
		if ( is_wp_error( $attempt ) ) {
			return $attempt;
		}
		$response = self::private_response( $attempt->to_array() + array( 'questions' => $this->attempts->public_questions( $attempt ) ) );
		$response->set_status( 201 );
		return $response;
	}

	/**
	 * GET /attempts/{id}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function attempt( \WP_REST_Request $request ) {
		$attempt = $this->attempt_store->get( (int) $request['id'] );
		$user    = get_current_user_id();
		if ( null === $attempt || ( $attempt->user_id !== $user && ! $this->attempts->may_grade( $user, $attempt->course_id ) ) ) {
			return self::not_found( __( 'Attempt not found.', 'wpinterface-lms' ) );
		}
		if ( Attempt::STARTED === $attempt->status ) {
			return self::private_response( $attempt->to_array() + array( 'questions' => $this->attempts->public_questions( $attempt ) ) );
		}
		return self::private_response( $this->attempts->result( $attempt ) );
	}

	/**
	 * POST /attempts/{id}/submit.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function submit( \WP_REST_Request $request ) {
		$answers = array();
		foreach ( (array) $request['answers'] as $question => $answer ) {
			$answers[ (int) $question ] = $answer;
		}
		$attempt = $this->attempts->submit( (int) $request['id'], get_current_user_id(), $answers );
		return is_wp_error( $attempt ) ? $attempt : self::private_response( $this->attempts->result( $attempt ) );
	}

	/**
	 * POST /attempts/{id}/grade.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function grade_attempt( \WP_REST_Request $request ) {
		$attempt = $this->attempts->grade_answer( (int) $request['id'], (int) $request['question'], (float) $request['points'], (string) $request['feedback'], get_current_user_id() );
		return is_wp_error( $attempt ) ? $attempt : self::private_response( $this->attempts->result( $attempt ) );
	}

	/**
	 * POST /assignments/{id}/submissions, as multipart form data: content and files[].
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function submit_assignment( \WP_REST_Request $request ) {
		$submission = $this->submissions->submit( get_current_user_id(), (int) $request['id'], (string) $request['content'], self::files( $request->get_file_params() ) );
		if ( is_wp_error( $submission ) ) {
			return $submission;
		}
		$response = self::private_response( $this->with_links( $submission ) );
		$response->set_status( 201 );
		return $response;
	}

	/**
	 * GET /assignments/{id}/submissions/me.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function my_submission( \WP_REST_Request $request ): \WP_REST_Response {
		$submission = $this->submission_store->latest( get_current_user_id(), (int) $request['id'] );
		return self::private_response( null === $submission ? null : $this->with_links( $submission ) );
	}

	/**
	 * GET /submissions/{id}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function submission( \WP_REST_Request $request ) {
		$submission = $this->submission_store->get( (int) $request['id'] );
		if ( null === $submission || ! $this->submissions->may_view( get_current_user_id(), $submission ) ) {
			return self::not_found( __( 'Submission not found.', 'wpinterface-lms' ) );
		}
		return self::private_response( $this->with_links( $submission ) );
	}

	/**
	 * POST /submissions/{id}/grade.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function grade_submission( \WP_REST_Request $request ) {
		$submission = $this->submissions->grade( (int) $request['id'], (float) $request['grade'], (string) $request['feedback'], get_current_user_id() );
		return is_wp_error( $submission ) ? $submission : self::private_response( $this->with_links( $submission ) );
	}

	/**
	 * GET /submissions/{id}/files/{index}: send the file and stop.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_Error The error when the link is not valid; on success the file is sent.
	 */
	public function file( \WP_REST_Request $request ) {
		$submission = $this->submission_store->get( (int) $request['id'] );
		$index      = (int) $request['index'];
		if ( null === $submission || ! isset( $submission->attachments[ $index ] ) || ! $this->submissions->verify_link( $submission, $index, (int) $request['viewer'], (int) $request['expires'], (string) $request['sig'] ) ) {
			return self::not_found( __( 'This link is not valid any more.', 'wpinterface-lms' ) );
		}
		$file = $submission->attachments[ $index ];
		$path = PrivateUploads::path( (string) $file['file'] );
		if ( '' === $path ) {
			return self::not_found( __( 'The file is gone.', 'wpinterface-lms' ) );
		}
		/**
		 * Filter whether the file is sent by this request (false lets a test or a proxy take it).
		 *
		 * @since 0.3.0
		 * @param bool                 $send Whether to send.
		 * @param string               $path Absolute path.
		 * @param array<string, mixed> $file File record.
		 */
		if ( ! apply_filters( 'publms_send_private_file', true, $path, $file ) ) {
			return new \WP_Error( 'publms_file_ready', $path, array( 'status' => 200 ) );
		}
		nocache_headers();
		header( 'Content-Type: ' . sanitize_mime_type( (string) $file['type'] ) );
		header( 'Content-Length: ' . (string) filesize( $path ) );
		header( 'Content-Disposition: attachment; filename="' . str_replace( array( '"', "\r", "\n" ), '', (string) $file['name'] ) . '"' );
		header( 'X-Content-Type-Options: nosniff' );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- Streaming a private file to its rightful viewer.
		exit;
	}

	/**
	 * A submission with download links signed for the current user.
	 *
	 * @param Submission $submission Submission.
	 * @return array<string, mixed>
	 */
	private function with_links( Submission $submission ): array {
		$data   = $submission->to_array();
		$viewer = get_current_user_id();
		foreach ( array_keys( $data['files'] ) as $index ) {
			$data['files'][ $index ]['url'] = $this->submissions->file_url( $submission, (int) $index, $viewer );
		}
		return $data;
	}

	/**
	 * Uploaded files as a list of sanitized $_FILES entries, whether sent as files[] or one field per
	 * file.
	 *
	 * @param array<string, mixed> $params File params.
	 * @return list<array<string, mixed>>
	 */
	public static function files( array $params ): array {
		$out = array();
		foreach ( $params as $field ) {
			if ( ! is_array( $field ) || ! isset( $field['name'] ) ) {
				continue;
			}
			if ( is_array( $field['name'] ) ) {
				foreach ( array_keys( $field['name'] ) as $i ) {
					$out[] = PrivateUploads::clean(
						array(
							'name'     => $field['name'][ $i ],
							'type'     => $field['type'][ $i ] ?? '',
							'tmp_name' => $field['tmp_name'][ $i ] ?? '',
							'error'    => $field['error'][ $i ] ?? UPLOAD_ERR_NO_FILE,
							'size'     => $field['size'][ $i ] ?? 0,
						)
					);
				}
				continue;
			}
			$out[] = PrivateUploads::clean( $field );
		}
		return $out;
	}
}
