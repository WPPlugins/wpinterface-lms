<?php
/**
 * Drip rules.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Learning\Rules;

defined( 'ABSPATH' ) || exit;

/**
 * The maths of content drip (ADR 0002), free of WordPress so it is tested against a calendar
 * (tests/vectors/drip.json).
 */
final class Drip {

	public const NONE       = 'none';
	public const SEQUENTIAL = 'sequential';
	public const SCHEDULE   = 'schedule';

	/**
	 * When an item opens under a schedule, as a Unix timestamp, or null when no rule applies.
	 *
	 * @param string        $unlock_date  Site-time "Y-m-d H:i" ('' for none).
	 * @param int           $unlock_days  Days after enrollment (0 for none).
	 * @param string|null   $enrolled_gmt Enrollment time, GMT "Y-m-d H:i:s", or null.
	 * @param \DateTimeZone $zone         The site's time zone.
	 */
	public static function unlock_time( string $unlock_date, int $unlock_days, ?string $enrolled_gmt, \DateTimeZone $zone ): ?int {
		$times = array();
		if ( '' !== $unlock_date ) {
			$date = \DateTimeImmutable::createFromFormat( '!Y-m-d H:i', $unlock_date, $zone );
			if ( false !== $date ) {
				$times[] = $date->getTimestamp();
			}
		}
		if ( $unlock_days > 0 && null !== $enrolled_gmt && '' !== $enrolled_gmt ) {
			$enrolled = \DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $enrolled_gmt, new \DateTimeZone( 'UTC' ) );
			if ( false !== $enrolled ) {
				// Calendar days in the site's zone: the wall-clock time stays the same across DST.
				$times[] = $enrolled->setTimezone( $zone )->modify( '+' . $unlock_days . ' days' )->getTimestamp();
			}
		}
		return array() === $times ? null : max( $times );
	}

	/**
	 * Under sequential drip, the first earlier item still to complete, or 0 when the item is open.
	 *
	 * @param list<int>        $ordered   Required items in course order.
	 * @param array<int, bool> $completed Completed items (id => true).
	 * @param int              $item_id   Item asked about.
	 */
	public static function blocking_item( array $ordered, array $completed, int $item_id ): int {
		if ( ! in_array( $item_id, $ordered, true ) ) {
			return 0;
		}
		foreach ( $ordered as $id ) {
			if ( $id === $item_id ) {
				return 0;
			}
			if ( empty( $completed[ $id ] ) ) {
				return $id;
			}
		}
		return 0;
	}
}
