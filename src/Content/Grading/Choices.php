<?php
/**
 * Helpers shared by choice-based graders.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Content\Grading;

defined( 'ABSPATH' ) || exit;

/**
 * Cleans lists of choices ({id, text, image_id}) and keeps ids stable and unique.
 */
final class Choices {

	/**
	 * Clean a list of choices. Ids are short strings the builder makes (c1, c2…); missing or
	 * duplicate ids are replaced.
	 *
	 * @param mixed $raw       Raw choices.
	 * @param int   $min       Minimum number of choices.
	 * @param bool  $with_text Whether a choice needs text.
	 * @return list<array{id: string, text: string, image_id: int}>|\WP_Error
	 */
	public static function sanitize( $raw, int $min, bool $with_text = true ) {
		$choices = array();
		$seen    = array();
		foreach ( is_array( $raw ) ? $raw : array() as $i => $choice ) {
			if ( ! is_array( $choice ) ) {
				$choice = array( 'text' => $choice );
			}
			$id = isset( $choice['id'] ) ? self::id( (string) $choice['id'] ) : '';
			if ( '' === $id || isset( $seen[ $id ] ) ) {
				$id = 'c' . ( count( $choices ) + 1 );
				while ( isset( $seen[ $id ] ) ) {
					$id .= 'x';
				}
			}
			$seen[ $id ] = true;
			$text        = sanitize_text_field( (string) ( $choice['text'] ?? '' ) );
			$image_id    = max( 0, (int) ( $choice['image_id'] ?? 0 ) );
			if ( $with_text && '' === $text && 0 === $image_id ) {
				continue;
			}
			$choices[] = array(
				'id'       => $id,
				'text'     => $text,
				'image_id' => $image_id,
			);
		}//end foreach
		if ( count( $choices ) < $min ) {
			return new \WP_Error(
				'publms_question_choices',
				/* translators: %d: number of choices. */
				sprintf( __( 'This question type needs at least %d choices.', 'wpinterface-lms' ), $min ),
				array( 'status' => 400 )
			);
		}
		return $choices;
	}

	/**
	 * A choice id: letters, digits, dashes and underscores, up to 40 characters.
	 *
	 * @param string $id Raw id.
	 */
	public static function id( string $id ): string {
		return substr( (string) preg_replace( '/[^A-Za-z0-9_-]/', '', $id ), 0, 40 );
	}

	/**
	 * Ids of a list of choices.
	 *
	 * @param list<array{id: string}> $choices Choices.
	 * @return list<string>
	 */
	public static function ids( array $choices ): array {
		return array_map( static fn( array $choice ): string => (string) $choice['id'], $choices );
	}

	/**
	 * Choices with image URLs for display, in a shuffled or original order.
	 *
	 * @param list<array{id: string, text: string, image_id: int}> $choices Choices.
	 * @param bool                                                 $shuffle Shuffle.
	 * @return list<array{id: string, text: string, image_id: int, image_url: string}>
	 */
	public static function present( array $choices, bool $shuffle ): array {
		$out = array();
		foreach ( $choices as $choice ) {
			$out[] = $choice + array( 'image_url' => $choice['image_id'] > 0 ? (string) wp_get_attachment_image_url( $choice['image_id'], 'medium' ) : '' );
		}
		if ( $shuffle ) {
			shuffle( $out );
		}
		return $out;
	}

	/**
	 * Normalise text for comparison: trimmed, single spaces, optionally lower-cased.
	 *
	 * @param string $text           Text.
	 * @param bool   $case_sensitive Keep case.
	 */
	public static function normalise( string $text, bool $case_sensitive ): string {
		$text = trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
		return $case_sensitive ? $text : mb_strtolower( $text );
	}
}
