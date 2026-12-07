<?php
/**
 * License provider for the Lite edition.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Core\Licensing;

defined( 'ABSPATH' ) || exit;

/**
 * Lite has nothing to license.
 */
final class NoLicense implements LicenseProvider {

	/**
	 * {@inheritDoc}
	 */
	public function status(): string {
		return LicenseStatus::INACTIVE;
	}

	/**
	 * {@inheritDoc}
	 */
	public function top_plan(): bool {
		return false;
	}
}
