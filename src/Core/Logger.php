<?php
/**
 * Logging to the plugin's own table.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Core;

use PublicLMS\Core\Install\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Writes to the publms_logs table, which the Health screen shows. Stores are optional, so
 * WooCommerce's logger is not used; the table keeps the newest MAX_ROWS entries (pruned by daily maintenance).
 * When the table does not exist yet (during activation) messages go to debug.log, if enabled.
 */
final class Logger {

	public const SOURCE = 'wpinterface-lms';

	public const MAX_ROWS = 1000;

	private const LEVELS = array( 'error', 'warning', 'info', 'debug' );

	/**
	 * Whether debug messages are recorded. Read lazily.
	 *
	 * @var \Closure(): bool
	 */
	private \Closure $debug_enabled;

	/**
	 * Constructor.
	 *
	 * @param \Closure(): bool $debug_enabled Whether debug messages are recorded. Read lazily.
	 */
	public function __construct( \Closure $debug_enabled ) {
		$this->debug_enabled = $debug_enabled;
	}

	/**
	 * Log an error.
	 *
	 * @param string               $message Message.
	 * @param array<string, mixed> $context Extra data.
	 */
	public function error( string $message, array $context = array() ): void {
		$this->log( 'error', $message, $context );
	}

	/**
	 * Log a warning.
	 *
	 * @param string               $message Message.
	 * @param array<string, mixed> $context Extra data.
	 */
	public function warning( string $message, array $context = array() ): void {
		$this->log( 'warning', $message, $context );
	}

	/**
	 * Log an informational message.
	 *
	 * @param string               $message Message.
	 * @param array<string, mixed> $context Extra data.
	 */
	public function info( string $message, array $context = array() ): void {
		$this->log( 'info', $message, $context );
	}

	/**
	 * Log a debug message, only when debug logging is on.
	 *
	 * @param string               $message Message.
	 * @param array<string, mixed> $context Extra data.
	 */
	public function debug( string $message, array $context = array() ): void {
		if ( ( $this->debug_enabled )() ) {
			$this->log( 'debug', $message, $context );
		}
	}

	/**
	 * The newest entries, newest first.
	 *
	 * @param int $limit Maximum entries.
	 * @return list<array{level: string, message: string, context: array<string, mixed>, created_at: string}>
	 */
	public function recent( int $limit = 50 ): array {
		global $wpdb;
		$errors = $wpdb->suppress_errors( true );
		$rows   = $wpdb->get_results( $wpdb->prepare( 'SELECT level, message, context, created_at FROM %i ORDER BY id DESC LIMIT %d', Schema::table( 'logs' ), max( 1, $limit ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table; the Health screen reads it once.
		$wpdb->suppress_errors( $errors );

		$entries = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$context   = json_decode( (string) ( $row['context'] ?? '' ), true );
			$entries[] = array(
				'level'      => (string) $row['level'],
				'message'    => (string) $row['message'],
				'context'    => is_array( $context ) ? $context : array(),
				'created_at' => (string) $row['created_at'],
			);
		}
		return $entries;
	}

	/**
	 * Keep only the newest entries.
	 *
	 * @param int $keep Entries to keep.
	 * @return int Entries removed.
	 */
	public function prune( int $keep = self::MAX_ROWS ): int {
		global $wpdb;
		$table  = Schema::table( 'logs' );
		$cutoff = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i ORDER BY id DESC LIMIT 1 OFFSET %d', $table, max( 0, $keep ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table maintenance.
		if ( null === $cutoff ) {
			return 0;
		}
		return (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id <= %d', $table, (int) $cutoff ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table maintenance.
	}

	/**
	 * Write a message.
	 *
	 * @param string               $level   PSR-3 level.
	 * @param string               $message Message.
	 * @param array<string, mixed> $context Extra data.
	 */
	private function log( string $level, string $message, array $context ): void {
		$level   = in_array( $level, self::LEVELS, true ) ? $level : 'info';
		$message = self::redact( $message );
		$context = self::redact_all( $context );

		global $wpdb;
		$errors   = $wpdb->suppress_errors( true );
		$inserted = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom log table.
			Schema::table( 'logs' ),
			array(
				'level'      => $level,
				'message'    => mb_substr( $message, 0, 2000 ),
				'context'    => array() === $context ? null : (string) wp_json_encode( $context ),
				'created_at' => current_time( 'mysql', true ),
			),
			array( '%s', '%s', '%s', '%s' )
		);
		$wpdb->suppress_errors( $errors );

		if ( false === $inserted && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
			error_log( sprintf( '[%s] %s: %s', self::SOURCE, strtoupper( $level ), $message ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Fallback before the log table exists.
		}
	}

	/**
	 * Remove secrets from text bound for a log: license keys and signing secrets (long hex runs,
	 * also inside URLs), and values of token, key, password and authorization parameters.
	 *
	 * @param string $text Text.
	 */
	public static function redact( string $text ): string {
		$text = (string) preg_replace( '/(?<![0-9a-f])[0-9a-f]{32,}(?![0-9a-f])/i', '[redacted]', $text );
		// Payment and webhook secrets by their prefixes: Stripe's secret and restricted keys, and
		// webhook signing secrets.
		$text = (string) preg_replace( '/\\b(?:(?:sk|rk)_(?:live|test)_|whsec_)[A-Za-z0-9]+/', '[redacted]', $text );
		$text = (string) preg_replace( '/\\b((?:publms_)?token|license(?:_key)?|key|pass(?:word)?|secret|signature)=([^&\\s"\']+)/i', '$1=[redacted]', $text );
		return (string) preg_replace( '/\\b(authorization:\\s*(?:bearer|basic)\\s+)\\S+/i', '$1[redacted]', $text );
	}

	/**
	 * Redact every string in a context, at any depth.
	 *
	 * @param array<mixed> $context Context.
	 * @return array<mixed>
	 */
	private static function redact_all( array $context ): array {
		foreach ( $context as $key => $value ) {
			if ( is_string( $value ) ) {
				$context[ $key ] = self::redact( $value );
			} elseif ( is_array( $value ) ) {
				$context[ $key ] = self::redact_all( $value );
			}
		}
		return $context;
	}
}
