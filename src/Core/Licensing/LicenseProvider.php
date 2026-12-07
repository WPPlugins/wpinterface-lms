<?php
/**
 * License provider contract.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Core\Licensing;

defined( 'ABSPATH' ) || exit;

/**
 * Hides the licensing system (EDD Software Licensing on wpinterface.com) behind one call.
 */
interface LicenseProvider {

	/**
	 * Current license state, one of the LicenseStatus constants.
	 */
	public function status(): string;

	/**
	 * Whether the license is for the top plan, which also unlocks FeatureCatalog::TOP_PLAN
	 * (white label). Read from the EDD license's price id.
	 */
	public function top_plan(): bool;
}
