<?php
/**
 * Container errors.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Container;

defined( 'ABSPATH' ) || exit;

/**
 * Thrown when a service cannot be resolved.
 */
final class ContainerException extends \RuntimeException {

	/**
	 * Unknown service id.
	 *
	 * @param string $id Service id.
	 */
	public static function not_found( string $id ): self {
		return new self( esc_html( sprintf( 'Service %s is not registered.', $id ) ) );
	}

	/**
	 * Circular dependency.
	 *
	 * @param string       $id    Service id.
	 * @param list<string> $chain Ids being resolved when the loop was found.
	 */
	public static function circular( string $id, array $chain ): self {
		return new self( esc_html( sprintf( 'Circular dependency while resolving %s: %s.', $id, implode( ' needs ', array_merge( $chain, array( $id ) ) ) ) ) );
	}
}
