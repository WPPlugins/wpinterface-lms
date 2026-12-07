<?php
/**
 * The one notice after activation.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Admin;

use PublicLMS\Content\PostTypes;
use PublicLMS\Core\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * One dismissible notice after activation, pointing to the setup and the first course, on the
 * Plugins screen and the plugin's own screens only, never the Dashboard (wordpress.org guideline
 * 11). It goes away for good when dismissed or once a course exists; the plugin shows no other
 * site-wide notices. Dismissing works without JavaScript (a link with a nonce).
 */
final class WelcomeNotice {

	public const OPTION = 'publms_welcome_dismissed';

	private const ACTION = 'publms_dismiss_welcome';

	/**
	 * Attach hooks.
	 */
	public function hooks(): void {
		add_action( 'admin_notices', array( $this, 'render' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'dismiss' ) );
	}

	/**
	 * Whether the notice shows on a screen.
	 *
	 * @param string $screen_id Screen id.
	 */
	public function shows_on( string $screen_id ): bool {
		// The Plugins screen (right after activation) and the plugin's own screens, never the dashboard.
		$own = ( str_contains( $screen_id, 'publms' ) || str_contains( $screen_id, PostTypes::COURSE ) ) && ! str_contains( $screen_id, 'setup' );
		if ( ( 'plugins' !== $screen_id && ! $own ) || ! current_user_can( Capabilities::MANAGE_COURSES ) || get_option( self::OPTION ) ) {
			return false;
		}
		$counts = wp_count_posts( PostTypes::COURSE );
		$total  = 0;
		foreach ( (array) $counts as $status => $count ) {
			if ( 'trash' !== $status && 'auto-draft' !== $status ) {
				$total += (int) $count;
			}
		}
		return 0 === $total;
	}

	/**
	 * Print the notice.
	 */
	public function render(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( null === $screen || ! $this->shows_on( (string) $screen->id ) ) {
			return;
		}
		$dismiss = wp_nonce_url( admin_url( 'admin-post.php?action=' . self::ACTION ), self::ACTION );
		echo '<div class="notice notice-info publms-welcome"><p>';
		echo '<strong>' . esc_html__( 'WPInterface LMS is ready.', 'wpinterface-lms' ) . '</strong> ';
		echo esc_html__( 'The setup takes two minutes: it creates the student pages, sets how learning works, and can add a sample course.', 'wpinterface-lms' );
		echo '</p><p><a class="button button-primary" href="' . esc_url( Menu::url( ManagePages::slug( 'setup' ) ) ) . '">' . esc_html__( 'Run the setup', 'wpinterface-lms' ) . '</a> ';
		echo '<a class="button" href="' . esc_url( admin_url( 'post-new.php?post_type=' . PostTypes::COURSE ) ) . '">' . esc_html__( 'Create a course', 'wpinterface-lms' ) . '</a> ';
		echo '<a class="button-link" href="' . esc_url( $dismiss ) . '">' . esc_html__( 'Dismiss', 'wpinterface-lms' ) . '</a></p></div>';
	}

	/**
	 * Dismiss for good and go back.
	 */
	public function dismiss(): void {
		check_admin_referer( self::ACTION );
		if ( current_user_can( Capabilities::MANAGE_COURSES ) ) {
			update_option( self::OPTION, 1, false );
		}
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}
}
