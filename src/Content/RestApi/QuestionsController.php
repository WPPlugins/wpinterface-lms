<?php
/**
 * /wp-json/wpinterface-lms/v1/quizzes/{id}/questions.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Content\RestApi;

use PublicLMS\Content\Grading\GraderRegistry;
use PublicLMS\Content\Meta;
use PublicLMS\Content\PostTypes;
use PublicLMS\Content\Questions\Question;
use PublicLMS\Content\Questions\QuestionRepository;
use PublicLMS\RestApi\RestController;

defined( 'ABSPATH' ) || exit;

/**
 * A quiz's questions for the builder: list, create, update, delete and reorder. Editing the
 * quiz post is the permission; students never reach these routes (the attempt routes of
 * Phase 2 serve them the public view).
 */
final class QuestionsController extends RestController {

	/**
	 * Constructor.
	 *
	 * @param QuestionRepository $questions Questions.
	 * @param GraderRegistry     $graders   Graders.
	 */
	public function __construct(
		private readonly QuestionRepository $questions,
		private readonly GraderRegistry $graders
	) {
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		register_rest_route(
			self::NAMESPACE,
			'/quizzes/(?P<id>\d+)/questions',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'index' ),
					'permission_callback' => array( $this, 'can_edit' ),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create' ),
					'permission_callback' => array( $this, 'can_edit' ),
				),
				array(
					'methods'             => 'PUT',
					'callback'            => array( $this, 'reorder' ),
					'permission_callback' => array( $this, 'can_edit' ),
					'args'                => array(
						'order' => array(
							'type'     => 'array',
							'required' => true,
							'items'    => array( 'type' => 'integer' ),
						),
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/quizzes/(?P<id>\d+)/questions/(?P<question>\d+)',
			array(
				array(
					'methods'             => \WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update' ),
					'permission_callback' => array( $this, 'can_edit' ),
				),
				array(
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete' ),
					'permission_callback' => array( $this, 'can_edit' ),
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
	public function can_edit( \WP_REST_Request $request ) {
		$id = (int) $request['id'];
		if ( PostTypes::QUIZ !== get_post_type( $id ) || 'trash' === get_post_status( $id ) ) {
			return self::not_found( __( 'Quiz not found.', 'wpinterface-lms' ) );
		}
		return current_user_can( 'edit_post', $id ) ? true : self::forbidden();
	}

	/**
	 * GET /quizzes/{id}/questions.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function index( \WP_REST_Request $request ): \WP_REST_Response {
		$id = (int) $request['id'];
		return self::private_response(
			array(
				'questions' => array_map( static fn( Question $q ): array => $q->to_array(), $this->questions->for_quiz( $id ) ),
				'totals'    => $this->questions->totals( $id ),
				'settings'  => Meta::settings( $id ),
				'types'     => $this->graders->types(),
			)
		);
	}

	/**
	 * POST /quizzes/{id}/questions.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function create( \WP_REST_Request $request ) {
		$question = $this->questions->create( (int) $request['id'], (array) $request->get_json_params() + (array) $request->get_body_params() );
		if ( is_wp_error( $question ) ) {
			return $question;
		}
		$response = self::private_response( $question->to_array() );
		$response->set_status( 201 );
		return $response;
	}

	/**
	 * PUT/PATCH /quizzes/{id}/questions/{question}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function update( \WP_REST_Request $request ) {
		$question = $this->questions->find( (int) $request['question'] );
		if ( null === $question || $question->quiz_id !== (int) $request['id'] ) {
			return self::not_found( __( 'Question not found.', 'wpinterface-lms' ) );
		}
		$updated = $this->questions->update( $question->id, (array) $request->get_json_params() + (array) $request->get_body_params() );
		if ( is_wp_error( $updated ) ) {
			return $updated;
		}
		return self::private_response( $updated->to_array() );
	}

	/**
	 * DELETE /quizzes/{id}/questions/{question}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function delete( \WP_REST_Request $request ) {
		$question = $this->questions->find( (int) $request['question'] );
		if ( null === $question || $question->quiz_id !== (int) $request['id'] ) {
			return self::not_found( __( 'Question not found.', 'wpinterface-lms' ) );
		}
		return self::private_response( array( 'deleted' => $this->questions->delete( $question->id ) ) );
	}

	/**
	 * PUT /quizzes/{id}/questions: the order.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function reorder( \WP_REST_Request $request ): \WP_REST_Response {
		$id = (int) $request['id'];
		$this->questions->reorder( $id, array_map( 'intval', (array) $request['order'] ) );
		return self::private_response( array( 'questions' => array_map( static fn( Question $q ): array => $q->to_array(), $this->questions->for_quiz( $id ) ) ) );
	}
}
