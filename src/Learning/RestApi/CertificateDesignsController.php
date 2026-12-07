<?php
/**
 * Certificate designs for staff.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Learning\RestApi;

use PublicLMS\Core\Capabilities;
use PublicLMS\Learning\Certificates\CertificateLayout;
use PublicLMS\Learning\Certificates\CertificateTemplates;
use PublicLMS\RestApi\RestController;

defined( 'ABSPATH' ) || exit;

/**
 * - GET /certificate-designs, POST /certificate-designs (name, layout or preset);
 * - GET, PUT, DELETE /certificate-designs/{id};
 * - GET /certificate-designs/presets: starting designs, sample values and field names.
 *
 * Reading the list is open to anyone who teaches (the builder offers it per course); changing
 * designs needs publms_manage_courses.
 */
final class CertificateDesignsController extends RestController {

	/**
	 * Constructor.
	 *
	 * @param CertificateTemplates $designs Designs.
	 */
	public function __construct( private readonly CertificateTemplates $designs ) {
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		$read   = static fn() => current_user_can( 'edit_publms_courses' ) ? true : self::forbidden();
		$manage = self::requires( Capabilities::MANAGE_COURSES );
		register_rest_route(
			self::NAMESPACE,
			'/certificate-designs',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => fn() => self::private_response( $this->designs->all() ),
					'permission_callback' => $read,
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create' ),
					'permission_callback' => $manage,
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/certificate-designs/presets',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'presets' ),
				'permission_callback' => $read,
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/certificate-designs/(?P<id>\d+)',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'show' ),
					'permission_callback' => $read,
				),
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
	}

	/**
	 * GET /certificate-designs/presets.
	 */
	public function presets(): \WP_REST_Response {
		return self::private_response(
			array(
				'presets' => CertificateLayout::presets(),
				'sample'  => CertificateLayout::sample(),
				'fields'  => array(
					'student'    => __( 'Student name', 'wpinterface-lms' ),
					'course'     => __( 'Course title', 'wpinterface-lms' ),
					'completed'  => __( 'Completion date', 'wpinterface-lms' ),
					'issued'     => __( 'Issue date', 'wpinterface-lms' ),
					'code'       => __( 'Certificate code', 'wpinterface-lms' ),
					'instructor' => __( 'Instructor name', 'wpinterface-lms' ),
					'site'       => __( 'Site name', 'wpinterface-lms' ),
					'hours'      => __( 'Course length', 'wpinterface-lms' ),
					'verify_url' => __( 'Verification link', 'wpinterface-lms' ),
				),
			)
		);
	}

	/**
	 * GET /certificate-designs/{id}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function show( \WP_REST_Request $request ) {
		$design = $this->designs->get( (int) $request['id'] );
		return null === $design ? self::not_found( __( 'Design not found.', 'wpinterface-lms' ) ) : self::private_response( $design );
	}

	/**
	 * POST /certificate-designs: a new design from a layout or a preset.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function create( \WP_REST_Request $request ) {
		$preset = (string) $request['preset'];
		$layout = $request['layout'];
		if ( null === $layout && '' !== $preset ) {
			$layout = CertificateLayout::presets()[ $preset ]['layout'] ?? null;
		}
		$id = $this->designs->save( 0, (string) $request['name'], $layout );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$response = self::private_response( $this->designs->get( $id ) );
		$response->set_status( 201 );
		return $response;
	}

	/**
	 * PUT /certificate-designs/{id}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function update( \WP_REST_Request $request ) {
		$current = $this->designs->get( (int) $request['id'] );
		if ( null === $current ) {
			return self::not_found( __( 'Design not found.', 'wpinterface-lms' ) );
		}
		$id = $this->designs->save( $current['id'], null !== $request['name'] ? (string) $request['name'] : $current['name'], $request['layout'] ?? $current['layout'] );
		return is_wp_error( $id ) ? $id : self::private_response( $this->designs->get( $id ) );
	}

	/**
	 * DELETE /certificate-designs/{id}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function delete( \WP_REST_Request $request ) {
		return $this->designs->delete( (int) $request['id'] ) ? self::private_response( array( 'deleted' => true ) ) : self::not_found( __( 'Design not found.', 'wpinterface-lms' ) );
	}
}
