<?php
/**
 * Edition contract (Lite or Pro).
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Core\Edition;

use PublicLMS\Core\Licensing\LicenseProvider;
use PublicLMS\Core\Module;

defined( 'ABSPATH' ) || exit;

/**
 * Describes which build is running and what it adds on top of the shared core.
 */
interface Edition {

	public const LITE = 'lite';
	public const PRO  = 'pro';

	/**
	 * Edition slug, one of the class constants.
	 */
	public function name(): string;

	/**
	 * License state source for this edition.
	 */
	public function license(): LicenseProvider;

	/**
	 * Modules that only this edition ships.
	 *
	 * @return list<Module>
	 */
	public function modules(): array;
}
