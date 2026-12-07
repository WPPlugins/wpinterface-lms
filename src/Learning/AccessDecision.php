<?php
/**
 * The answer to "may this person open this?".
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Learning;

defined( 'ABSPATH' ) || exit;

/**
 * Whether access is granted and why. The reason tells templates what to show instead (enroll,
 * log in, wait for the drip date...); Pro adds its own reasons through publms_access_decision.
 */
final class AccessDecision {

	// Granted.
	public const STAFF    = 'staff';
	public const ENROLLED = 'enrolled';
	public const PREVIEW  = 'preview';

	// Refused.
	public const NOT_FOUND    = 'not_found';
	public const UNPUBLISHED  = 'unpublished';
	public const LOGGED_OUT   = 'logged_out';
	public const NOT_ENROLLED = 'not_enrolled';
	public const EXPIRED      = 'expired';

	// Refused by course rules (ADR 0002).
	public const DRIP          = 'drip';
	public const SEQUENCE      = 'sequence';
	public const PREREQUISITES = 'prerequisites';

	/**
	 * Constructor.
	 *
	 * @param bool                 $granted Whether access is granted.
	 * @param string               $reason  One of the class constants, or a Pro reason.
	 * @param array<string, mixed> $context Extra details (e.g. an unlock date).
	 */
	public function __construct(
		public readonly bool $granted,
		public readonly string $reason,
		public readonly array $context = array()
	) {
	}

	/**
	 * Granted.
	 *
	 * @param string $reason Reason.
	 */
	public static function allow( string $reason ): self {
		return new self( true, $reason );
	}

	/**
	 * Refused.
	 *
	 * @param string               $reason  Reason.
	 * @param array<string, mixed> $context Details.
	 */
	public static function deny( string $reason, array $context = array() ): self {
		return new self( false, $reason, $context );
	}

	/**
	 * A sentence for the person refused.
	 */
	public function message(): string {
		$messages = array(
			self::NOT_FOUND    => __( 'This content does not exist.', 'wpinterface-lms' ),
			self::UNPUBLISHED  => __( 'This content is not published yet.', 'wpinterface-lms' ),
			self::LOGGED_OUT   => __( 'Log in and enroll in the course to open this.', 'wpinterface-lms' ),
			self::NOT_ENROLLED => __( 'Enroll in the course to open this.', 'wpinterface-lms' ),
			self::EXPIRED      => __( 'Your access to this course has ended.', 'wpinterface-lms' ),
		);
		if ( self::DRIP === $this->reason && isset( $this->context['unlock'] ) ) {
			/* translators: %s: date and time. */
			$messages[ self::DRIP ] = sprintf( __( 'This opens on %s.', 'wpinterface-lms' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $this->context['unlock'] ) );
		}
		if ( self::SEQUENCE === $this->reason && isset( $this->context['item'] ) ) {
			/* translators: %s: title of the earlier lesson, quiz or assignment. */
			$messages[ self::SEQUENCE ] = sprintf( __( 'Finish “%s” to open this.', 'wpinterface-lms' ), get_the_title( (int) $this->context['item'] ) );
		}
		if ( self::PREREQUISITES === $this->reason && isset( $this->context['courses'] ) ) {
			/* translators: %s: course titles. */
			$messages[ self::PREREQUISITES ] = sprintf( __( 'Complete these courses first: %s.', 'wpinterface-lms' ), implode( ', ', array_map( static fn( $id ): string => '“' . get_the_title( (int) $id ) . '”', (array) $this->context['courses'] ) ) );
		}

		/**
		 * Filter the message shown when access is refused.
		 *
		 * @since 0.3.0
		 * @param string         $message  Message.
		 * @param AccessDecision $decision Decision.
		 */
		return (string) apply_filters( 'publms_access_message', $messages[ $this->reason ] ?? __( 'This content is not available to you yet.', 'wpinterface-lms' ), $this );
	}
}
