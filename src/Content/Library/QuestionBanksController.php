<?php
/**
 * /wp-json/wpinterface-lms/v1/banks.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Content\Library;

use PublicLMS\Content\PostTypes;
use PublicLMS\Content\Questions\Question;
use PublicLMS\Core\Capabilities;
use PublicLMS\RestApi\RestController;

defined( 'ABSPATH' ) || exit;

/**
 * Question banks: list, create, rename, delete, their questions, and copying questions into a
 * quiz or from one. Managing banks is for people who manage courses; copying into a quiz
 * needs edit rights on that quiz.
 */
final class QuestionBanksController extends RestController {

	/**
	 * Constructor.
	 *
	 * @param QuestionBankRepository $banks Banks.
	 */
	public function __construct( private readonly QuestionBankRepository $banks ) {
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		$manage = self::requires( Capabilities::MANAGE_COURSES );
		$teach  = self::requires( Capabilities::TEACH );
		register_rest_route(
			self::NAMESPACE,
			'/banks',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => fn(): \WP_REST_Response => self::private_response( $this->banks->all() ),
					'permission_callback' => $teach,
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create' ),
					'permission_callback' => $manage,
					'args'                => array(
						'name'        => array(
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_text_field',
							'required'          => true,
						),
						'description' => array(
							'type'    => 'string',
							'default' => '',
						),
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/banks/(?P<id>\d+)',
			array(
				array(
					'methods'             => \WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update' ),
					'permission_callback' => $manage,
				),
				array(
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete' ),
					'permission_callback' => $manage,
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/banks/(?P<id>\d+)/questions',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'questions' ),
					'permission_callback' => $teach,
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'add_question' ),
					'permission_callback' => $manage,
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/quizzes/(?P<id>\d+)/questions/from-bank',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'copy_to_quiz' ),
				'permission_callback' => array( $this, 'can_edit_quiz' ),
				'args'                => array(
					'questions' => array(
						'type'     => 'array',
						'required' => true,
						'items'    => array( 'type' => 'integer' ),
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/quizzes/(?P<id>\d+)/questions/(?P<question>\d+)/to-bank',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'copy_to_bank' ),
				'permission_callback' => array( $this, 'can_edit_quiz' ),
				'args'                => array(
					'bank' => array(
						'type'     => 'integer',
						'required' => true,
					),
				),
			)
		);
	}

	/**
	 * Whether the user may edit the quiz in the request.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return bool|\WP_Error
	 */
	public function can_edit_quiz( \WP_REST_Request $request ) {
		$id = (int) $request['id'];
		if ( PostTypes::QUIZ !== get_post_type( $id ) ) {
			return self::not_found( __( 'Quiz not found.', 'wpinterface-lms' ) );
		}
		return current_user_can( 'edit_post', $id ) ? true : self::forbidden();
	}

	/**
	 * POST /banks.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function create( \WP_REST_Request $request ) {
		$id = $this->banks->create( (string) $request['name'], (string) $request['description'] );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$response = self::private_response( $this->banks->find( $id ) );
		$response->set_status( 201 );
		return $response;
	}

	/**
	 * PATCH /banks/{id}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function update( \WP_REST_Request $request ) {
		$bank = $this->banks->find( (int) $request['id'] );
		if ( null === $bank ) {
			return self::not_found( __( 'Bank not found.', 'wpinterface-lms' ) );
		}
		$this->banks->update( $bank['id'], (string) ( $request['name'] ?? $bank['name'] ), (string) ( $request['description'] ?? $bank['description'] ) );
		return self::private_response( $this->banks->find( $bank['id'] ) );
	}

	/**
	 * DELETE /banks/{id}.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function delete( \WP_REST_Request $request ): \WP_REST_Response {
		return self::private_response( array( 'deleted' => $this->banks->delete( (int) $request['id'] ) ) );
	}

	/**
	 * GET /banks/{id}/questions.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function questions( \WP_REST_Request $request ) {
		$bank = $this->banks->find( (int) $request['id'] );
		if ( null === $bank ) {
			return self::not_found( __( 'Bank not found.', 'wpinterface-lms' ) );
		}
		return self::private_response( array_map( static fn( Question $q ): array => $q->to_array(), $this->banks->questions( $bank['id'] ) ) );
	}

	/**
	 * POST /banks/{id}/questions.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function add_question( \WP_REST_Request $request ) {
		$bank = $this->banks->find( (int) $request['id'] );
		if ( null === $bank ) {
			return self::not_found( __( 'Bank not found.', 'wpinterface-lms' ) );
		}
		$question = $this->banks->add_question( $bank['id'], (array) $request->get_json_params() + (array) $request->get_body_params() );
		if ( is_wp_error( $question ) ) {
			return $question;
		}
		$response = self::private_response( $question->to_array() );
		$response->set_status( 201 );
		return $response;
	}

	/**
	 * POST /quizzes/{id}/questions/from-bank.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function copy_to_quiz( \WP_REST_Request $request ): \WP_REST_Response {
		$copies = $this->banks->copy_to_quiz( (int) $request['id'], array_map( 'intval', (array) $request['questions'] ) );
		return self::private_response( array( 'questions' => array_map( static fn( Question $q ): array => $q->to_array(), $copies ) ) );
	}

	/**
	 * POST /quizzes/{id}/questions/{question}/to-bank.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function copy_to_bank( \WP_REST_Request $request ) {
		if ( ! current_user_can( Capabilities::MANAGE_COURSES ) ) {
			return self::forbidden();
		}
		$copy = $this->banks->import_from_quiz( (int) $request['bank'], (int) $request['question'] );
		if ( is_wp_error( $copy ) ) {
			return $copy;
		}
		return self::private_response( $copy->to_array() );
	}
}
