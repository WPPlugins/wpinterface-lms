<?php
/**
 * Setting field types.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Core\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Determines how a stored value is sanitized.
 */
final class FieldType {

	public const BOOLEAN      = 'boolean';
	public const INTEGER      = 'integer';
	public const NUMBER       = 'number';
	public const TEXT         = 'text';
	public const TEXTAREA     = 'textarea';
	public const EMAIL        = 'email';
	public const URL          = 'url';
	public const COLOR        = 'color';
	public const SELECT       = 'select';
	public const MULTI_SELECT = 'multiselect';
	public const TEXT_LIST    = 'textlist';

	/**
	 * Every type.
	 *
	 * @return list<string>
	 */
	public static function all(): array {
		return array(
			self::BOOLEAN,
			self::INTEGER,
			self::NUMBER,
			self::TEXT,
			self::TEXTAREA,
			self::EMAIL,
			self::URL,
			self::COLOR,
			self::SELECT,
			self::MULTI_SELECT,
			self::TEXT_LIST,
		);
	}
}
