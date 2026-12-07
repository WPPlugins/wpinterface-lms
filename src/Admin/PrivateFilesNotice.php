<?php
/**
 * A warning, on the plugin's own screens, when private files can be fetched directly.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Admin;

use PublicLMS\Content\PostTypes;
use PublicLMS\Learning\Assignments\PrivateUploads;

defined( 'ABSPATH' ) || exit;

/**
 * Students' uploads and protected lesson files live in a folder an .htaccess file closes. A
 * server that ignores it (usually nginx) serves those files to anyone who has their address. The
 * Status screen has always said so; this notice says it where site owners look, on the LMS
 * screens only (never site-wide), to people who can change the server, until it is fixed or
 * dismissed. Dismissing works without JavaScript.
 */
final class PrivateFilesNotice {

	public const OPTION = 'publms_private_files_notice_dismissed';

	private const ACTION = 'publms_dismiss_private_files';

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
		$own = str_contains( $screen_id, 'publms' ) || str_contains( $screen_id, PostTypes::COURSE );
		// The Status screen explains it in full already.
		if ( ! $own || str_contains( $screen_id, StatusPage::SLUG ) || ! current_user_can( 'manage_options' ) || get_option( self::OPTION ) ) {
			return false;
		}
		return PrivateUploads::exposed();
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
		echo '<div class="notice notice-warning publms-private-files-notice"><p>';
		echo '<strong>' . esc_html__( 'Students’ private files can be downloaded directly.', 'wpinterface-lms' ) . '</strong> ';
		echo esc_html__( 'This web server ignores the rule that closes the folder for assignment uploads and protected lesson files. Their names are random, so a file is exposed only if its address leaks, but one line in the server’s configuration closes the folder.', 'wpinterface-lms' );
		echo '</p><p><a class="button" href="' . esc_url( Menu::url( StatusPage::SLUG ) ) . '">' . esc_html__( 'See the fix on the Status screen', 'wpinterface-lms' ) . '</a> ';
		echo '<a class="button-link" href="' . esc_url( $dismiss ) . '">' . esc_html__( 'Dismiss', 'wpinterface-lms' ) . '</a></p></div>';
	}

	/**
	 * Dismiss for good and go back.
	 */
	public function dismiss(): void {
		check_admin_referer( self::ACTION );
		if ( current_user_can( 'manage_options' ) ) {
			update_option( self::OPTION, 1, false );
		}
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}
}
