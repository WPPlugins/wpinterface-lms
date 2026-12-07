<?php
/**
 * Base REST controller.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\RestApi;

defined( 'ABSPATH' ) || exit;

/**
 * Shared pieces of every controller under wpinterface-lms/v1 (plan Section
 * 5.8): the namespace, capability-based permission callbacks, pagination arguments and headers,
 * and consistent errors.
 */
abstract class RestController {

	public const NAMESPACE = 'wpinterface-lms/v1';

	public const MAX_PER_PAGE = 100;

	/**
	 * Register the controller's routes. Hooked to rest_api_init.
	 */
	abstract public function register(): void;

	/**
	 * A permission callback that checks one capability.
	 *
	 * @param string $capability Capability.
	 * @return callable(): (bool|\WP_Error)
	 */
	protected static function requires( string $capability ): callable {
		return static function () use ( $capability ) {
			if ( current_user_can( $capability ) ) {
				return true;
			}
			return self::forbidden();
		};
	}

	/**
	 * The error for a request the user may not make: 401 for a visitor, 403 for a user.
	 */
	protected static function forbidden(): \WP_Error {
		return new \WP_Error(
			'publms_forbidden',
			__( 'Sorry, you are not allowed to do that.', 'wpinterface-lms' ),
			array( 'status' => is_user_logged_in() ? 403 : 401 )
		);
	}

	/**
	 * A 404 error.
	 *
	 * @param string $message Message.
	 */
	protected static function not_found( string $message ): \WP_Error {
		return new \WP_Error( 'publms_not_found', $message, array( 'status' => 404 ) );
	}

	/**
	 * A 400 error.
	 *
	 * @param string $code    Error code without the prefix.
	 * @param string $message Message.
	 */
	protected static function bad_request( string $code, string $message ): \WP_Error {
		return new \WP_Error( 'publms_' . $code, $message, array( 'status' => 400 ) );
	}

	/**
	 * Pagination arguments for a collection route.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	protected static function pagination_args(): array {
		return array(
			'page'     => array(
				'type'    => 'integer',
				'default' => 1,
				'minimum' => 1,
			),
			'per_page' => array(
				'type'    => 'integer',
				'default' => 20,
				'minimum' => 1,
				'maximum' => self::MAX_PER_PAGE,
			),
		);
	}

	/**
	 * A collection response with the total headers WordPress's own routes send.
	 *
	 * @param list<mixed> $items    Items on this page.
	 * @param int         $total    Items in all.
	 * @param int         $per_page Items per page.
	 */
	protected static function collection( array $items, int $total, int $per_page ): \WP_REST_Response {
		$response = rest_ensure_response( $items );
		$response->header( 'X-WP-Total', (string) $total );
		$response->header( 'X-WP-TotalPages', (string) (int) ceil( $total / max( 1, $per_page ) ) );
		return $response;
	}

	/**
	 * A response that must never be cached.
	 *
	 * @param mixed $data Response data.
	 */
	protected static function private_response( $data ): \WP_REST_Response {
		$response = rest_ensure_response( $data );
		$response->header( 'Cache-Control', 'no-store, private' );
		return $response;
	}
}
