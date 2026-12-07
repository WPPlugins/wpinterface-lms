<?php
/**
 * License states.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Core\Licensing;

defined( 'ABSPATH' ) || exit;

/**
 * Normalised license state, independent of the licensing vendor.
 */
final class LicenseStatus {

	public const ACTIVE   = 'active';
	public const EXPIRED  = 'expired';
	public const INACTIVE = 'inactive';
	public const INVALID  = 'invalid';

	/**
	 * Every status.
	 *
	 * @return list<string>
	 */
	public static function all(): array {
		return array( self::ACTIVE, self::EXPIRED, self::INACTIVE, self::INVALID );
	}

	/**
	 * Map any value to a known status; unknown values become invalid.
	 *
	 * @param mixed $status Raw status.
	 */
	public static function normalize( $status ): string {
		return is_string( $status ) && in_array( $status, self::all(), true ) ? $status : self::INVALID;
	}

	/**
	 * Pro features keep working after expiry so a lapsed license never breaks a live store.
	 * Expiry only stops updates and support.
	 *
	 * @param string $status Status.
	 */
	public static function unlocks_pro_features( string $status ): bool {
		return self::ACTIVE === $status || self::EXPIRED === $status;
	}
}
