<?php
/**
 * Certificates of completion.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Learning\Certificates;

use PublicLMS\Content\Meta;
use PublicLMS\Core\Install\Schema;
use PublicLMS\Core\Pages;
use PublicLMS\Learning\ActivityLog;
use PublicLMS\Learning\Enrollment;

defined( 'ABSPATH' ) || exit;

/**
 * Issues a certificate when a student completes a course that offers one (plan C1), with a
 * public verification code. The certificate keeps a snapshot of the names and date, so later
 * renames do not change what was issued. Pro's designer (C2) replaces the template.
 */
final class CertificateService {

	/**
	 * Constructor.
	 *
	 * @param Pages       $pages    The plugin's pages.
	 * @param ActivityLog $activity Activity log.
	 */
	public function __construct(
		private readonly Pages $pages,
		private readonly ActivityLog $activity
	) {
	}

	/**
	 * Issue the certificate of a completed enrollment, once. Hooked to publms_course_completed.
	 *
	 * @param Enrollment $enrollment Completed enrollment.
	 * @return array<string, mixed>|null The certificate, or null when the course offers none.
	 */
	public function issue( Enrollment $enrollment ): ?array {
		if ( empty( Meta::settings( $enrollment->course_id )['certificate'] ) ) {
			return null;
		}
		$existing = $this->for_enrollment( $enrollment->user_id, $enrollment->course_id );
		if ( null !== $existing ) {
			return $existing;
		}
		$user = get_userdata( $enrollment->user_id );
		$code = self::new_code();
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
			Schema::table( 'certificates' ),
			array(
				'user_id'     => $enrollment->user_id,
				'course_id'   => $enrollment->course_id,
				'template_id' => (int) ( \PublicLMS\Content\Meta::settings( $enrollment->course_id )['certificate_template'] ?? 0 ),
				'code'        => $code,
				'issued_at'   => current_time( 'mysql', true ),
				'data'        => (string) wp_json_encode(
					array(
						'student'   => false === $user ? '' : (string) $user->display_name,
						'course'    => get_the_title( $enrollment->course_id ),
						'completed' => (string) ( $enrollment->completed_at ?? current_time( 'mysql', true ) ),
						'site'      => get_bloginfo( 'name' ),
					)
				),
			),
			array( '%d', '%d', '%d', '%s', '%s', '%s' )
		);
		$certificate = $this->find( $code );
		if ( null !== $certificate ) {
			$this->activity->record( $enrollment->user_id, 'certificate_issued', $enrollment->course_id, 0, array( 'code' => $code ) );

			/**
			 * Fires after a certificate is issued.
			 *
			 * @since 0.3.0
			 * @param array<string, mixed> $certificate The certificate.
			 */
			do_action( 'publms_certificate_issued', $certificate );
		}
		return $certificate;
	}

	/**
	 * A certificate by its code, or null.
	 *
	 * @param string $code Code.
	 * @return array{id: int, user_id: int, course_id: int, code: string, issued_at: string, expires_at: string, expired: bool, replaced_by: string, student: string, course: string, completed: string, site: string, url: string}|null
	 */
	public function find( string $code ): ?array {
		$code = strtoupper( (string) preg_replace( '/[^A-Za-z0-9-]/', '', $code ) );
		if ( '' === $code ) {
			return null;
		}
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE code = %s', Schema::table( 'certificates' ), $code ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
		if ( ! is_array( $row ) ) {
			/**
			 * Filter the row of a code that is not current, e.g. one a renewal replaced (Pro). Return
			 * the row as it was, with 'replaced_by' set to the code that replaced it.
			 *
			 * @since 0.7.0
			 * @param array<string, mixed>|null $row  Row.
			 * @param string                    $code Code.
			 */
			$row = apply_filters( 'publms_certificate_row', null, $code );
		}
		return is_array( $row ) ? $this->shape( $row ) : null;
	}

	/**
	 * A user's certificate for a course, or null.
	 *
	 * @param int $user_id   User.
	 * @param int $course_id Course.
	 * @return array<string, mixed>|null
	 */
	public function for_enrollment( int $user_id, int $course_id ): ?array {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE user_id = %d AND course_id = %d', Schema::table( 'certificates' ), $user_id, $course_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
		return is_array( $row ) ? $this->shape( $row ) : null;
	}

	/**
	 * A user's certificates, newest first.
	 *
	 * @param int $user_id User.
	 * @return list<array<string, mixed>>
	 */
	public function for_user( int $user_id ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE user_id = %d ORDER BY issued_at DESC', Schema::table( 'certificates' ), $user_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
		return array_map( array( $this, 'shape' ), is_array( $rows ) ? $rows : array() );
	}

	/**
	 * The public page of a certificate: the verify page with the code, or the home page.
	 *
	 * @param string $code Code.
	 */
	public function url( string $code ): string {
		$page = $this->pages->url( Pages::VERIFY );
		return add_query_arg( 'code', rawurlencode( $code ), '' !== $page ? $page : home_url( '/' ) );
	}

	/**
	 * A row as returned to callers.
	 *
	 * @param array<string, mixed> $row Row.
	 * @return array{id: int, user_id: int, course_id: int, code: string, issued_at: string, expires_at: string, expired: bool, replaced_by: string, student: string, course: string, completed: string, site: string, url: string}
	 */
	private function shape( array $row ): array {
		$data    = json_decode( (string) ( $row['data'] ?? '' ), true );
		$data    = is_array( $data ) ? $data : array();
		$expires = (string) ( $row['expires_at'] ?? '' );
		return array(
			'id'          => (int) $row['id'],
			'user_id'     => (int) $row['user_id'],
			'course_id'   => (int) $row['course_id'],
			'code'        => (string) $row['code'],
			'issued_at'   => (string) $row['issued_at'],
			'expires_at'  => $expires,
			'expired'     => '' !== $expires && $expires <= current_time( 'mysql', true ),
			'replaced_by' => (string) ( $row['replaced_by'] ?? '' ),
			'student'     => (string) ( $data['student'] ?? '' ),
			'course'      => (string) ( $data['course'] ?? '' ),
			'completed'   => (string) ( $data['completed'] ?? $row['issued_at'] ),
			'site'        => (string) ( $data['site'] ?? '' ),
			'url'         => $this->url( (string) $row['code'] ),
		);
	}

	/**
	 * A new unguessable code such as "K7QF-2M9X-H4TD".
	 */
	public static function new_code(): string {
		$alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
		$code     = '';
		for ( $i = 0; $i < 12; $i++ ) {
			$code .= $alphabet[ random_int( 0, strlen( $alphabet ) - 1 ) ];
		}
		return implode( '-', str_split( $code, 4 ) );
	}
}
