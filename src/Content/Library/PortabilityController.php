<?php
/**
 * /wp-json/wpinterface-lms/v1/courses/{id}/export and /courses/import.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Content\Library;

use PublicLMS\Content\PostTypes;
use PublicLMS\RestApi\RestController;

defined( 'ABSPATH' ) || exit;

/**
 * Export a course as JSON (a download when ?download=1) and import one.
 */
final class PortabilityController extends RestController {

	/**
	 * Constructor.
	 *
	 * @param Portability $portability Export and import.
	 */
	public function __construct( private readonly Portability $portability ) {
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		register_rest_route(
			self::NAMESPACE,
			'/courses/(?P<id>\d+)/export',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'export' ),
				'permission_callback' => array( $this, 'can_edit' ),
				'args'                => array(
					'download' => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/courses/import',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'import' ),
				// Importing starts a course: not for teaching assistants (adoption plan R10).
				'permission_callback' => self::requires( \PublicLMS\Content\PostTypes::CREATE_CAP ),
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
	 * GET /courses/{id}/export.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function export( \WP_REST_Request $request ) {
		$document = $this->portability->export( (int) $request['id'] );
		if ( is_wp_error( $document ) ) {
			return $document;
		}
		$response = self::private_response( $document );
		if ( $request['download'] ) {
			$response->header( 'Content-Disposition', 'attachment; filename="course-' . (int) $request['id'] . '.json"' );
		}
		return $response;
	}

	/**
	 * POST /courses/import with the document as the JSON body, or a `document` field.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function import( \WP_REST_Request $request ) {
		$document = $request->get_json_params();
		if ( isset( $document['document'] ) ) {
			$document = is_string( $document['document'] ) ? json_decode( $document['document'], true ) : $document['document'];
		}
		if ( ! is_array( $document ) ) {
			return self::bad_request( 'import_format', __( 'Send the exported course as JSON.', 'wpinterface-lms' ) );
		}
		$id = $this->portability->import( $document );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$response = self::private_response(
			array(
				'id'          => $id,
				'builder_url' => \PublicLMS\Admin\BuilderPage::url( $id ),
			)
		);
		$response->set_status( 201 );
		return $response;
	}
}
