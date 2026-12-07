<?php
/**
 * Certificate designs.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Learning\Certificates;

use PublicLMS\Core\Terms;

defined( 'ABSPATH' ) || exit;

/**
 * Plan C2 (ADR 0003): a certificate design is paper, a background and positioned elements.
 * Positions, widths and font sizes are percentages of the page width, so the designer, the web
 * page and the printed PDF match at any size. Everything that comes in is cleaned here.
 */
final class CertificateLayout {

	public const FIELDS = array( 'student', 'course', 'completed', 'issued', 'code', 'instructor', 'site', 'hours', 'verify_url' );
	public const FONTS  = array( 'serif', 'sans', 'script', 'mono', 'display' );
	public const TYPES  = array( 'text', 'field', 'image', 'line' );
	public const MAX    = 40;

	/**
	 * A clean layout from anything.
	 *
	 * @param mixed $raw Layout.
	 * @return array<string, mixed>
	 */
	public static function clean( $raw ): array {
		$raw        = is_array( $raw ) ? $raw : array();
		$background = is_array( $raw['background'] ?? null ) ? $raw['background'] : array();
		$elements   = array();
		foreach ( array_slice( is_array( $raw['elements'] ?? null ) ? $raw['elements'] : array(), 0, self::MAX ) as $index => $element ) {
			if ( is_array( $element ) && in_array( $element['type'] ?? '', self::TYPES, true ) ) {
				$elements[] = self::element( $element, (int) $index );
			}
		}
		return array(
			'paper'       => 'letter' === ( $raw['paper'] ?? '' ) ? 'letter' : 'a4',
			'orientation' => 'portrait' === ( $raw['orientation'] ?? '' ) ? 'portrait' : 'landscape',
			'background'  => array(
				'color'  => self::color( $background['color'] ?? '', '#ffffff' ),
				'image'  => self::image( $background['image'] ?? 0 ),
				'border' => in_array( $background['border'] ?? '', array( 'none', 'thin', 'double', 'frame' ), true ) ? (string) $background['border'] : 'none',
				'accent' => self::color( $background['accent'] ?? '', '#1d4ed8' ),
			),
			'elements'    => $elements,
		);
	}

	/**
	 * One clean element.
	 *
	 * @param array<string, mixed> $raw   Element.
	 * @param int                  $index Position, for a stable id.
	 * @return array<string, mixed>
	 */
	private static function element( array $raw, int $index ): array {
		$number = static fn( $value, float $min, float $max, float $fallback ): float => is_numeric( $value ) ? round( max( $min, min( $max, (float) $value ) ), 2 ) : $fallback;
		$id     = preg_replace( '/[^a-z0-9_-]/i', '', (string) ( $raw['id'] ?? '' ) );
		return array(
			'id'      => '' !== $id ? substr( (string) $id, 0, 20 ) : 'e' . $index,
			'type'    => (string) $raw['type'],
			'x'       => $number( $raw['x'] ?? null, 0, 100, 10 ),
			'y'       => $number( $raw['y'] ?? null, 0, 100, 10 ),
			'w'       => $number( $raw['w'] ?? null, 1, 100, 80 ),
			'text'    => mb_substr( sanitize_text_field( (string) ( $raw['text'] ?? '' ) ), 0, 500 ),
			'field'   => in_array( $raw['field'] ?? '', self::FIELDS, true ) ? (string) $raw['field'] : 'student',
			'image'   => self::image( $raw['image'] ?? 0 ),
			'size'    => $number( $raw['size'] ?? null, 0.5, 15, 2.5 ),
			'font'    => in_array( $raw['font'] ?? '', self::FONTS, true ) ? (string) $raw['font'] : 'serif',
			'weight'  => 700 === (int) ( $raw['weight'] ?? 400 ) ? 700 : 400,
			'italic'  => ! empty( $raw['italic'] ),
			'upper'   => ! empty( $raw['upper'] ),
			'spacing' => $number( $raw['spacing'] ?? null, 0, 1, 0 ),
			'color'   => self::color( $raw['color'] ?? '', '#1e1e1e' ),
			'align'   => in_array( $raw['align'] ?? '', array( 'left', 'center', 'right' ), true ) ? (string) $raw['align'] : 'center',
		);
	}

	/**
	 * A hex colour, or the fallback.
	 *
	 * @param mixed  $value    Colour.
	 * @param string $fallback Fallback.
	 */
	private static function color( $value, string $fallback ): string {
		$color = sanitize_hex_color( is_string( $value ) ? trim( $value ) : '' );
		return is_string( $color ) && '' !== $color ? $color : $fallback;
	}

	/**
	 * An image attachment id, or 0.
	 *
	 * @param mixed $value Id.
	 */
	private static function image( $value ): int {
		$id = absint( $value );
		return $id > 0 && 'attachment' === get_post_type( $id ) && wp_attachment_is_image( $id ) ? $id : 0;
	}

	/**
	 * The values of the fields for a certificate.
	 *
	 * @param array<string, mixed> $certificate CertificateService::find() shape.
	 * @return array<string, string>
	 */
	public static function values( array $certificate ): array {
		$course  = (int) ( $certificate['course_id'] ?? 0 );
		$author  = $course > 0 ? get_userdata( (int) get_post_field( 'post_author', $course ) ) : false;
		$minutes = $course > 0 ? (int) ( \PublicLMS\Content\Meta::settings( $course )['duration_minutes'] ?? 0 ) : 0;
		$format  = (string) get_option( 'date_format' );
		$date    = static fn( string $gmt ): string => '' === $gmt ? '' : wp_date( $format, (int) strtotime( $gmt . ' UTC' ) );
		return array(
			'student'    => (string) ( $certificate['student'] ?? '' ),
			'course'     => (string) ( $certificate['course'] ?? '' ),
			'completed'  => $date( (string) ( $certificate['completed'] ?? '' ) ),
			'issued'     => $date( (string) ( $certificate['issued_at'] ?? '' ) ),
			'code'       => (string) ( $certificate['code'] ?? '' ),
			'instructor' => false === $author ? '' : (string) $author->display_name,
			'site'       => '' !== (string) ( $certificate['site'] ?? '' ) ? (string) $certificate['site'] : get_bloginfo( 'name' ),
			// The course's length as course pages write it ("3 h 10 min").
			'hours'      => \PublicLMS\Frontend\View::duration( $minutes ),
			'verify_url' => (string) ( $certificate['url'] ?? '' ),
		);
	}

	/**
	 * Values for previews in the designer.
	 *
	 * @return array<string, string>
	 */
	public static function sample(): array {
		return array(
			'student'    => __( 'Alex Morgan', 'wpinterface-lms' ),
			'course'     => __( 'Photography Masterclass', 'wpinterface-lms' ),
			'completed'  => wp_date( (string) get_option( 'date_format' ) ),
			'issued'     => wp_date( (string) get_option( 'date_format' ) ),
			'code'       => 'K7QF-2M9X-H4TD',
			'instructor' => wp_get_current_user()->display_name,
			'site'       => get_bloginfo( 'name' ),
			'hours'      => \PublicLMS\Frontend\View::duration( 12 * 60 ),
			'verify_url' => home_url( '/verify-certificate/?code=K7QF-2M9X-H4TD' ),
		);
	}

	/**
	 * Starting designs.
	 *
	 * @return array<string, array{name: string, layout: array<string, mixed>}>
	 */
	public static function presets(): array {
		// The element's own values ($more) win over the defaults: array_merge, not +, which keeps the left keys.
		$text  = static fn( string $id, float $y, float $size, string $text, array $more = array() ): array => array_merge(
			array(
				'id'   => $id,
				'type' => 'text',
				'x'    => 10,
				'y'    => $y,
				'w'    => 80,
				'size' => $size,
				'text' => $text,
			),
			$more
		);
		$field = static fn( string $id, float $y, float $size, string $field, array $more = array() ): array => array_merge(
			array(
				'id'    => $id,
				'type'  => 'field',
				'x'     => 10,
				'y'     => $y,
				'w'     => 80,
				'size'  => $size,
				'field' => $field,
			),
			$more
		);
		return array(
			'classic' => array(
				'name'   => __( 'Classic', 'wpinterface-lms' ),
				'layout' => self::clean(
					array(
						'background' => array(
							'color'  => '#fffdf7',
							'border' => 'frame',
							'accent' => '#8a6d1d',
						),
						'elements'   => array(
							$field(
								'site',
								12,
								1.6,
								'site',
								array(
									'upper'   => true,
									'spacing' => 0.2,
									'color'   => '#8a6d1d',
									'font'    => 'sans',
								)
							),
							$text( 'heading', 20, 4.4, __( 'Certificate of Completion', 'wpinterface-lms' ), array( 'font' => 'display' ) ),
							$text(
								'lead',
								35,
								1.6,
								__( 'This certifies that', 'wpinterface-lms' ),
								array(
									'italic' => true,
									'color'  => '#5b5b5b',
								)
							),
							$field(
								'student',
								41,
								5,
								'student',
								array(
									'font'  => 'script',
									'color' => '#1f2a44',
								)
							),
							$text(
								'lead2',
								56,
								1.6,
								__( 'has completed the course', 'wpinterface-lms' ),
								array(
									'italic' => true,
									'color'  => '#5b5b5b',
								)
							),
							$field( 'course', 62, 2.8, 'course', array( 'weight' => 700 ) ),
							$field(
								'completed',
								80,
								1.4,
								'completed',
								array(
									'x'    => 12,
									'w'    => 30,
									'font' => 'sans',
								)
							),
							$text(
								'date-label',
								84,
								1,
								__( 'Date', 'wpinterface-lms' ),
								array(
									'x'       => 12,
									'w'       => 30,
									'font'    => 'sans',
									'color'   => '#7a7a7a',
									'upper'   => true,
									'spacing' => 0.15,
								)
							),
							$field(
								'instructor',
								80,
								1.4,
								'instructor',
								array(
									'x'    => 58,
									'w'    => 30,
									'font' => 'sans',
								)
							),
							$text(
								'sign-label',
								84,
								1,
								Terms::label( Terms::INSTRUCTOR ),
								array(
									'x'       => 58,
									'w'       => 30,
									'font'    => 'sans',
									'color'   => '#7a7a7a',
									'upper'   => true,
									'spacing' => 0.15,
								)
							),
							array(
								'id'    => 'rule-a',
								'type'  => 'line',
								'x'     => 14,
								'y'     => 83.3,
								'w'     => 26,
								'color' => '#8a6d1d',
							),
							array(
								'id'    => 'rule-b',
								'type'  => 'line',
								'x'     => 60,
								'y'     => 83.3,
								'w'     => 26,
								'color' => '#8a6d1d',
							),
							$field(
								'code',
								93,
								0.9,
								'code',
								array(
									'font'  => 'mono',
									'color' => '#7a7a7a',
								)
							),
						),
					)
				),
			),
			'modern'  => array(
				'name'   => __( 'Modern', 'wpinterface-lms' ),
				'layout' => self::clean(
					array(
						'background' => array(
							'color'  => '#ffffff',
							'border' => 'thin',
							'accent' => '#1d4ed8',
						),
						'elements'   => array(
							$text(
								'heading',
								14,
								1.4,
								__( 'Certificate of completion', 'wpinterface-lms' ),
								array(
									'x'       => 8,
									'align'   => 'left',
									'upper'   => true,
									'spacing' => 0.25,
									'font'    => 'sans',
									'weight'  => 700,
									'color'   => '#1d4ed8',
								)
							),
							$field(
								'student',
								28,
								5.6,
								'student',
								array(
									'x'      => 8,
									'w'      => 84,
									'align'  => 'left',
									'font'   => 'sans',
									'weight' => 700,
								)
							),
							$text(
								'lead',
								45,
								1.6,
								__( 'successfully completed', 'wpinterface-lms' ),
								array(
									'x'     => 8,
									'align' => 'left',
									'font'  => 'sans',
									'color' => '#5b5b5b',
								)
							),
							$field(
								'course',
								51,
								3,
								'course',
								array(
									'x'     => 8,
									'w'     => 84,
									'align' => 'left',
									'font'  => 'sans',
								)
							),
							$field(
								'hours',
								64,
								1.4,
								'hours',
								array(
									'x'     => 8,
									'align' => 'left',
									'font'  => 'sans',
									'color' => '#5b5b5b',
								)
							),
							$field(
								'completed',
								82,
								1.3,
								'completed',
								array(
									'x'     => 8,
									'w'     => 40,
									'align' => 'left',
									'font'  => 'sans',
								)
							),
							$field(
								'site',
								82,
								1.3,
								'site',
								array(
									'x'      => 52,
									'w'      => 40,
									'align'  => 'right',
									'font'   => 'sans',
									'weight' => 700,
								)
							),
							$field(
								'code',
								87,
								0.9,
								'code',
								array(
									'x'     => 52,
									'w'     => 40,
									'align' => 'right',
									'font'  => 'mono',
									'color' => '#7a7a7a',
								)
							),
						),
					)
				),
			),
			'minimal' => array(
				'name'   => __( 'Minimal', 'wpinterface-lms' ),
				'layout' => self::clean(
					array(
						'background' => array(
							'color'  => '#ffffff',
							'border' => 'none',
						),
						'elements'   => array(
							$field( 'student', 38, 4.8, 'student', array( 'font' => 'serif' ) ),
							$field(
								'course',
								52,
								2,
								'course',
								array(
									'font'  => 'sans',
									'color' => '#5b5b5b',
								)
							),
							$field(
								'completed',
								60,
								1.2,
								'completed',
								array(
									'font'  => 'sans',
									'color' => '#7a7a7a',
								)
							),
							$field(
								'code',
								90,
								0.9,
								'code',
								array(
									'font'  => 'mono',
									'color' => '#9a9a9a',
								)
							),
						),
					)
				),
			),
		);
	}
}
