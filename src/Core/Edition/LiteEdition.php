<?php
/**
 * The default edition when no Pro bootstrap is present.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Core\Edition;

use PublicLMS\Core\Licensing\LicenseProvider;
use PublicLMS\Core\Licensing\NoLicense;

defined( 'ABSPATH' ) || exit;

/**
 * Lite edition: shared core only.
 */
final class LiteEdition implements Edition {

	/**
	 * {@inheritDoc}
	 */
	public function name(): string {
		return self::LITE;
	}

	/**
	 * {@inheritDoc}
	 */
	public function license(): LicenseProvider {
		return new NoLicense();
	}

	/**
	 * {@inheritDoc}
	 */
	public function modules(): array {
		return array();
	}
}
