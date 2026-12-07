<?php
/**
 * Runtime requirement checks.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Checks WordPress before anything boots. PHP is checked by the main file, before any PHP 8.1
 * syntax loads. Stores are optional: WooCommerce and Easy Digital Downloads each switch their
 * bridge on (see stores()).
 */
final class Requirements {

	public const STORE_WOOCOMMERCE = 'woocommerce';
	public const STORE_EDD         = 'edd';

	/**
	 * Find unmet requirements.
	 *
	 * @return list<array{code: string, required: string, current: string}>
	 */
	public function check(): array {
		$problems   = array();
		$wp_version = (string) get_bloginfo( 'version' );

		if ( version_compare( $wp_version, PUBLMS_MIN_WP, '<' ) ) {
			$problems[] = array(
				'code'     => 'wp_version',
				'required' => PUBLMS_MIN_WP,
				'current'  => $wp_version,
			);
		}

		return $problems;
	}

	/**
	 * Whether WooCommerce is active at a version the bridge supports.
	 */
	public static function woocommerce(): bool {
		return class_exists( 'WooCommerce' )
			&& defined( 'WC_VERSION' )
			&& version_compare( (string) WC_VERSION, PUBLMS_MIN_WC, '>=' );
	}

	/**
	 * Whether Easy Digital Downloads is active at a version the bridge supports (3.x, with its
	 * own order tables).
	 */
	public static function edd(): bool {
		return function_exists( 'EDD' )
			&& defined( 'EDD_VERSION' )
			&& version_compare( (string) EDD_VERSION, PUBLMS_MIN_EDD, '>=' );
	}

	/**
	 * Supported stores that are active, as STORE_ constants.
	 *
	 * @return list<string>
	 */
	public static function stores(): array {
		$stores = array();
		if ( self::woocommerce() ) {
			$stores[] = self::STORE_WOOCOMMERCE;
		}
		if ( self::edd() ) {
			$stores[] = self::STORE_EDD;
		}

		/**
		 * Filter the active stores courses may be sold through.
		 *
		 * @since 0.1.0
		 * @param list<string> $stores Store ids.
		 */
		return array_values( array_unique( array_map( 'strval', (array) apply_filters( 'publms_active_stores', $stores ) ) ) );
	}

	/**
	 * Show the problems to administrators.
	 *
	 * @param list<array{code: string, required: string, current: string}> $problems Unmet requirements.
	 */
	public function show_admin_notice( array $problems ): void {
		add_action(
			'admin_notices',
			function () use ( $problems ): void {
				$this->render_notice( $problems );
			}
		);
	}

	/**
	 * Print the notice.
	 *
	 * @param list<array{code: string, required: string, current: string}> $problems Unmet requirements.
	 */
	public function render_notice( array $problems ): void {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		echo '<div class="notice notice-error"><p><strong>';
		esc_html_e( 'WPInterface LMS is not running.', 'wpinterface-lms' );
		echo '</strong></p><ul>';
		foreach ( $problems as $problem ) {
			echo '<li>' . esc_html( $this->message( $problem ) ) . '</li>';
		}
		echo '</ul></div>';
	}

	/**
	 * Human-readable message for one problem.
	 *
	 * @param array{code: string, required: string, current: string} $problem Unmet requirement.
	 */
	public function message( array $problem ): string {
		if ( 'wp_version' === $problem['code'] ) {
			/* translators: 1: required WordPress version, 2: installed version. */
			return sprintf( __( 'It needs WordPress %1$s or newer. This site runs %2$s.', 'wpinterface-lms' ), $problem['required'], $problem['current'] );
		}
		return $problem['code'];
	}
}
