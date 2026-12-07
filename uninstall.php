<?php
/**
 * Uninstall: removes plugin data only when "Delete data on uninstall" is on.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// Free and Pro may both be deleted in one request; the second must not redeclare the
// autoloader. Registering again points it at this copy's files.
if ( ! class_exists( \PublicLMS\Autoloader::class, false ) ) {
	require_once __DIR__ . '/src/Autoloader.php';
}
\PublicLMS\Autoloader::register( 'PublicLMS\\', __DIR__ . '/src/' );

// Data is shared with the other edition: Uninstaller skips any site where it is still active.
\PublicLMS\Core\Install\Uninstaller::run( (string) WP_UNINSTALL_PLUGIN );
