<?php
/**
 * Protected lesson downloads.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Learning\RestApi;

use PublicLMS\Content\PostTypes;
use PublicLMS\Learning\Assignments\PrivateUploads;
use PublicLMS\Learning\LessonFiles;
use PublicLMS\RestApi\RestController;

defined( 'ABSPATH' ) || exit;

/**
 * GET /lessons/{id}/files/{file}?viewer=&expires=&sig= (ADR 0010).
 */
final class LessonFilesController extends RestController {

	/**
	 * Constructor.
	 *
	 * @param LessonFiles $files Lesson files.
	 */
	public function __construct( private readonly LessonFiles $files ) {
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		register_rest_route(
			self::NAMESPACE,
			'/lessons/(?P<id>\d+)/files/(?P<file>\d+|p[a-f0-9]{16})',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'file' ),
				// The signed link is the permission: it names its viewer, and that viewer's access
				// to the lesson is checked again when it is used (a link opened from the page
				// carries cookies but no REST nonce).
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
						'required'          => true,
						'pattern'           => '^[a-f0-9]{64}$',
						'sanitize_callback' => 'sanitize_key',
					),
				),
			)
		);
		$this->register_uploads();
	}

	/**
	 * The protected-upload routes for the course builder.
	 */
	private function register_uploads(): void {
		$editor = static fn( \WP_REST_Request $request ) => PostTypes::LESSON === get_post_type( (int) $request['id'] ) && current_user_can( 'edit_post', (int) $request['id'] ) ? true : self::forbidden();
		register_rest_route(
			self::NAMESPACE,
			'/lessons/(?P<id>\d+)/private-files',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => fn( \WP_REST_Request $request ) => self::private_response( self::listing( (int) $request['id'] ) ),
					'permission_callback' => $editor,
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'upload' ),
					'permission_callback' => $editor,
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/lessons/(?P<id>\d+)/private-files/(?P<file>p[a-f0-9]{16})',
			array(
				array(
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => static function ( \WP_REST_Request $request ) {
						if ( ! LessonFiles::remove_private( (int) $request['id'], (string) $request['file'] ) ) {
							return self::not_found( __( 'That file is not on this lesson.', 'wpinterface-lms' ) );
						}
						return self::private_response( self::listing( (int) $request['id'] ) );
					},
					'permission_callback' => $editor,
				),
				// How the file is given: a download, or the lesson's audio, PDF or transcript.
				array(
					'methods'             => \WP_REST_Server::EDITABLE,
					'callback'            => static function ( \WP_REST_Request $request ) {
						$set = LessonFiles::set_use( (int) $request['id'], (string) $request['file'], (string) $request['use'] );
						if ( is_wp_error( $set ) ) {
							return $set;
						}
						return self::private_response( self::listing( (int) $request['id'] ) );
					},
					'permission_callback' => $editor,
					'args'                => array(
						'use' => array(
							'type'     => 'string',
							'required' => true,
							'enum'     => LessonFiles::USES,
						),
					),
				),
			)
		);
	}

	/**
	 * POST /lessons/{id}/private-files: one file in the "file" field.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function upload( \WP_REST_Request $request ) {
		$files = $request->get_file_params();
		if ( ! isset( $files['file'] ) || ! is_array( $files['file'] ) ) {
			return self::bad_request( 'publms_upload', __( 'Choose a file to upload.', 'wpinterface-lms' ) );
		}
		$added = LessonFiles::add_private( (int) $request['id'], $files['file'] );
		if ( is_wp_error( $added ) ) {
			return $added;
		}
		return self::private_response( self::listing( (int) $request['id'] ) );
	}

	/**
	 * A lesson's protected uploads as the builder shows them: never their stored paths.
	 *
	 * @param int $lesson_id Lesson.
	 * @return list<array{id: string, name: string, size: int, type: string, use: string}>
	 */
	private static function listing( int $lesson_id ): array {
		return array_map(
			static fn( array $row ): array => array(
				'id'   => $row['id'],
				'name' => $row['name'],
				'size' => $row['size'],
				'type' => $row['type'],
				'use'  => $row['use'],
			),
			LessonFiles::private_files( $lesson_id )
		);
	}

	/**
	 * Send the file and stop.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_Error The error when the link is not valid; on success the file is sent.
	 */
	public function file( \WP_REST_Request $request ) {
		$lesson  = (int) $request['id'];
		$key     = (string) $request['file'];
		$private = LessonFiles::is_private_key( $key );
		$file    = $private ? $key : (int) $key;
		if ( ! $this->files->verify( $lesson, $file, (int) $request['viewer'], (int) $request['expires'], (string) $request['sig'] ) ) {
			return self::not_found( __( 'This link is not valid any more. Open the lesson again to get a new one.', 'wpinterface-lms' ) );
		}
		if ( $private ) {
			$row    = (array) LessonFiles::private_file( $lesson, $key );
			$path   = PrivateUploads::path( (string) ( $row['file'] ?? '' ) );
			$record = array(
				'name' => (string) ( $row['name'] ?? '' ),
				'type' => (string) ( $row['type'] ?? '' ),
			);
		} else {
			$path   = get_attached_file( (int) $file );
			$record = array(
				'name' => is_string( $path ) ? wp_basename( $path ) : '',
				'type' => (string) get_post_mime_type( (int) $file ),
			);
		}
		if ( ! is_string( $path ) || '' === $path || ! is_readable( $path ) ) {
			return self::not_found( __( 'The file is gone.', 'wpinterface-lms' ) );
		}
		/** This filter is documented in src/Learning/RestApi/WorkController.php */
		if ( ! apply_filters( 'publms_send_private_file', true, $path, $record ) ) {
			return new \WP_Error( 'publms_file_ready', $path, array( 'status' => 200 ) );
		}
		nocache_headers();
		header( 'Content-Type: ' . ( '' !== $record['type'] ? sanitize_mime_type( $record['type'] ) : 'application/octet-stream' ) );
		header( 'Content-Length: ' . (string) filesize( $path ) );
		// The lesson's own audio and PDF play in the page; everything else is a download.
		$disposition = LessonFiles::shown_inline( $lesson, $file ) ? 'inline' : 'attachment';
		header( 'Content-Disposition: ' . $disposition . '; filename="' . str_replace( array( '"', "\r", "\n" ), '', $record['name'] ) . '"' );
		header( 'X-Content-Type-Options: nosniff' );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- Streaming a lesson file to a viewer who may open the lesson.
		exit;
	}
}
