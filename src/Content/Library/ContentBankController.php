<?php
/**
 * /wp-json/wpinterface-lms/v1/content-bank.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Content\Library;

use PublicLMS\Content\Curriculum;
use PublicLMS\Content\PostTypes;
use PublicLMS\Core\Capabilities;
use PublicLMS\RestApi\RestController;

defined( 'ABSPATH' ) || exit;

/**
 * The content bank: list it, save a course item to it, insert a bank item into a course.
 */
final class ContentBankController extends RestController {

	/**
	 * Constructor.
	 *
	 * @param ContentBank $bank       Bank.
	 * @param Curriculum  $curriculum Curriculum.
	 */
	public function __construct(
		private readonly ContentBank $bank,
		private readonly Curriculum $curriculum
	) {
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		register_rest_route(
			self::NAMESPACE,
			'/content-bank',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => fn( \WP_REST_Request $request ): \WP_REST_Response => self::private_response( $this->bank->all( (string) ( $request['search'] ?? '' ) ) ),
					'permission_callback' => self::requires( Capabilities::TEACH ),
					'args'                => array(
						'search' => array(
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_text_field',
							'default'           => '',
						),
					),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'save' ),
					'permission_callback' => self::requires( Capabilities::TEACH ),
					'args'                => array(
						'item' => array(
							'type'     => 'integer',
							'required' => true,
						),
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/courses/(?P<id>\d+)/curriculum/from-bank',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'insert' ),
				'permission_callback' => array( $this, 'can_edit' ),
				'args'                => array(
					'item'    => array(
						'type'     => 'integer',
						'required' => true,
					),
					'section' => array(
						'type'     => 'integer',
						'required' => true,
					),
					'version' => array(
						'type'    => 'integer',
						'default' => 0,
					),
				),
			)
		);
	}

	/**
	 * Whether the user may edit the course in the request.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return bool|\WP_Error
	 */
	public function can_edit( \WP_REST_Request $request ) {
		$id = (int) $request['id'];
		if ( PostTypes::COURSE !== get_post_type( $id ) ) {
			return self::not_found( __( 'Course not found.', 'wpinterface-lms' ) );
		}
		return current_user_can( 'edit_post', $id ) ? true : self::forbidden();
	}

	/**
	 * POST /content-bank: save a course item to the bank.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function save( \WP_REST_Request $request ) {
		$item = (int) $request['item'];
		if ( ! current_user_can( 'edit_post', $item ) ) {
			return self::forbidden();
		}
		$copy = $this->bank->save( $item );
		if ( is_wp_error( $copy ) ) {
			return $copy;
		}
		$response = self::private_response( array( 'id' => $copy ) );
		$response->set_status( 201 );
		return $response;
	}

	/**
	 * POST /courses/{id}/curriculum/from-bank.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function insert( \WP_REST_Request $request ) {
		$course_id = (int) $request['id'];
		if ( ! $this->curriculum->is_current( $course_id, (int) $request['version'] ) ) {
			return new \WP_Error(
				'publms_conflict',
				__( 'This course changed since you opened it. Reload to see the latest version.', 'wpinterface-lms' ),
				array(
					'status'  => 409,
					'version' => $this->curriculum->version( $course_id ),
				)
			);
		}
		$copy = $this->bank->insert( (int) $request['item'], $course_id, (int) $request['section'] );
		if ( is_wp_error( $copy ) ) {
			return $copy;
		}
		$response = self::private_response( array( 'id' => $copy ) + $this->curriculum->tree( $course_id ) );
		$response->set_status( 201 );
		return $response;
	}
}
