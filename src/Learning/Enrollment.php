<?php
/**
 * An enrollment.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Learning;

defined( 'ABSPATH' ) || exit;

/**
 * One row of the enrollments table: a user in a course, how they got in and how far they are.
 */
final class Enrollment {

	public const ACTIVE    = 'active';
	public const COMPLETED = 'completed';
	public const EXPIRED   = 'expired';
	public const CANCELLED = 'cancelled';

	/**
	 * Constructor.
	 *
	 * @param int         $id           Id.
	 * @param int         $user_id      User.
	 * @param int         $course_id    Course.
	 * @param string      $status       One of the class constants.
	 * @param string      $source       How they got in: free, manual, woocommerce, edd (Pro: order, subscription, group, gift).
	 * @param int         $source_id    The order, subscription or group behind it, or 0.
	 * @param int         $progress     Percentage of required items done.
	 * @param string      $enrolled_at  GMT.
	 * @param string|null $completed_at GMT.
	 * @param string|null $expires_at   GMT.
	 */
	public function __construct(
		public readonly int $id,
		public readonly int $user_id,
		public readonly int $course_id,
		public readonly string $status,
		public readonly string $source,
		public readonly int $source_id,
		public readonly int $progress,
		public readonly string $enrolled_at,
		public readonly ?string $completed_at,
		public readonly ?string $expires_at
	) {
	}

	/**
	 * From a database row.
	 *
	 * @param array<string, mixed> $row Row.
	 */
	public static function from_row( array $row ): self {
		return new self(
			(int) $row['id'],
			(int) $row['user_id'],
			(int) $row['course_id'],
			(string) $row['status'],
			(string) $row['source'],
			(int) $row['source_id'],
			(int) $row['progress_cached'],
			(string) $row['enrolled_at'],
			null === $row['completed_at'] ? null : (string) $row['completed_at'],
			null === $row['expires_at'] ? null : (string) $row['expires_at']
		);
	}

	/**
	 * Whether the enrollment gives access now: active or completed, and not past its expiry.
	 */
	public function grants_access(): bool {
		if ( ! in_array( $this->status, array( self::ACTIVE, self::COMPLETED ), true ) ) {
			return false;
		}
		return null === $this->expires_at || strtotime( $this->expires_at . ' UTC' ) > time();
	}

	/**
	 * As the REST API returns it.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return array(
			'id'           => $this->id,
			'user_id'      => $this->user_id,
			'course_id'    => $this->course_id,
			'status'       => $this->status,
			'source'       => $this->source,
			'progress'     => $this->progress,
			'enrolled_at'  => $this->enrolled_at,
			'completed_at' => $this->completed_at,
			'expires_at'   => $this->expires_at,
		);
	}
}
