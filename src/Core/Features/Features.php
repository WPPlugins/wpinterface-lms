<?php
/**
 * Feature availability.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Core\Features;

use PublicLMS\Core\Edition\Edition;
use PublicLMS\Core\Licensing\LicenseStatus;

defined( 'ABSPATH' ) || exit;

/**
 * Answers "may this feature run here?" from the edition, license and catalogue.
 */
final class Features {

	/**
	 * License status, read once per request.
	 *
	 * @var string|null
	 */
	private ?string $license_status = null;

	/**
	 * Whether the license is for the top plan, read once per request.
	 *
	 * @var bool|null
	 */
	private ?bool $top_plan = null;

	/**
	 * Running edition.
	 *
	 * @var Edition
	 */
	private Edition $edition;

	/**
	 * Feature catalogue.
	 *
	 * @var array<string, array{tier: string, plan: string, release: string}>
	 */
	private array $catalog;

	/**
	 * Constructor.
	 *
	 * @param Edition                                                           $edition Running edition.
	 * @param array<string, array{tier: string, plan: string, release: string}> $catalog Feature catalogue.
	 */
	public function __construct(
		Edition $edition,
		array $catalog
	) {
		$this->edition = $edition;
		$this->catalog = $catalog;
	}

	/**
	 * Running edition slug.
	 */
	public function edition(): string {
		return $this->edition->name();
	}

	/**
	 * Whether the Pro edition is running.
	 */
	public function is_pro_edition(): bool {
		return Edition::PRO === $this->edition->name();
	}

	/**
	 * Current license status, one of the LicenseStatus constants.
	 */
	public function license_status(): string {
		$this->license_status ??= $this->edition->license()->status();
		return $this->license_status;
	}

	/**
	 * Whether the catalogue knows a feature.
	 *
	 * @param string $feature Feature id.
	 */
	public function exists( string $feature ): bool {
		return isset( $this->catalog[ $feature ] );
	}

	/**
	 * Tier of a feature, or null when unknown.
	 *
	 * @param string $feature Feature id.
	 */
	public function tier( string $feature ): ?string {
		return $this->catalog[ $feature ]['tier'] ?? null;
	}

	/**
	 * Whether a feature is missing only because this is Lite: Lite shows it with a Pro badge
	 * instead of hiding it. Features a site switched off stay hidden.
	 *
	 * @param string $feature Feature id.
	 */
	public function is_locked( string $feature ): bool {
		return FeatureCatalog::PRO === $this->tier( $feature ) && ! $this->is_pro_edition();
	}

	/**
	 * Whether a feature may run. Unknown features are never available.
	 *
	 * @param string $feature Feature id.
	 */
	public function is_available( string $feature ): bool {
		$tier = $this->tier( $feature );
		if ( null === $tier ) {
			return false;
		}

		$available = FeatureCatalog::LITE === $tier
			|| ( $this->is_pro_edition() && LicenseStatus::unlocks_pro_features( $this->license_status() ) );
		if ( $available && in_array( $feature, FeatureCatalog::TOP_PLAN, true ) ) {
			$this->top_plan ??= $this->edition->license()->top_plan();
			$available        = $this->top_plan;
		}

		/**
		 * Filter whether a feature is available, e.g. to switch one off on a site.
		 *
		 * @since 0.1.0
		 * @param bool   $available Whether the feature is available.
		 * @param string $feature   Feature id.
		 * @param string $edition   Running edition slug.
		 */
		return (bool) apply_filters( 'publms_feature_available', $available, $feature, $this->edition() );
	}

	/**
	 * Catalogue rows with availability, for status screens and the CLI.
	 *
	 * @return array<string, array{tier: string, plan: string, release: string, available: bool}>
	 */
	public function report(): array {
		$report = array();
		foreach ( $this->catalog as $id => $row ) {
			$report[ $id ] = $row + array( 'available' => $this->is_available( $id ) );
		}
		return $report;
	}
}
