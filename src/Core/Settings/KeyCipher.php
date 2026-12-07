<?php
/**
 * Encryption for credentials kept in settings.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Core\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * API keys and client secrets are stored encrypted with libsodium's secretbox, keyed from the
 * site's own salts, so a copy of the database alone does not reveal them. A value that was
 * stored before encryption (plain text) is returned as it is and encrypted on its next save.
 */
final class KeyCipher {

	private const PREFIX = 'publms-enc:v1:';

	/**
	 * The key, derived from the site's salts.
	 */
	private static function key(): string {
		return sodium_crypto_generichash( wp_salt( 'auth' ) . '|' . wp_salt( 'secure_auth' ) . '|publms-settings', '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES );
	}

	/**
	 * Whether a stored value is already encrypted.
	 *
	 * @param string $value Value.
	 */
	public static function is_encrypted( string $value ): bool {
		return str_starts_with( $value, self::PREFIX );
	}

	/**
	 * Encrypt a value ('' stays '').
	 *
	 * @param string $plain Plain text.
	 */
	public static function encrypt( string $plain ): string {
		if ( '' === $plain || self::is_encrypted( $plain ) ) {
			return $plain;
		}
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		return self::PREFIX . sodium_bin2base64( $nonce . sodium_crypto_secretbox( $plain, $nonce, self::key() ), SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING );
	}

	/**
	 * Decrypt a stored value. Plain text passes through; a value that no longer decrypts (the
	 * salts changed) reads as '', so the owner enters the key again.
	 *
	 * @param string $stored Stored value.
	 */
	public static function decrypt( string $stored ): string {
		if ( ! self::is_encrypted( $stored ) ) {
			return $stored;
		}
		try {
			$raw = sodium_base642bin( substr( $stored, strlen( self::PREFIX ) ), SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING );
		} catch ( \SodiumException $e ) {
			return '';
		}
		if ( strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return '';
		}
		$plain = sodium_crypto_secretbox_open( substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), self::key() );
		return false === $plain ? '' : $plain;
	}
}
