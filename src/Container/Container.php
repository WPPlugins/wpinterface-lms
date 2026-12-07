<?php
/**
 * Minimal dependency container.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Container;

defined( 'ABSPATH' ) || exit;

/**
 * Lazily builds shared services from factories.
 */
final class Container {

	/**
	 * Service factories keyed by id.
	 *
	 * @var array<string, callable(Container): mixed>
	 */
	private array $factories = array();

	/**
	 * Built services keyed by id.
	 *
	 * @var array<string, mixed>
	 */
	private array $instances = array();

	/**
	 * Ids currently being built, used to detect circular dependencies.
	 *
	 * @var array<string, true>
	 */
	private array $resolving = array();

	/**
	 * Register a factory. Replaces any earlier definition of the same id.
	 *
	 * @param string                     $id      Service id, usually a class name.
	 * @param callable(Container): mixed $factory Builds the service.
	 */
	public function set( string $id, callable $factory ): void {
		unset( $this->instances[ $id ] );
		$this->factories[ $id ] = $factory;
	}

	/**
	 * Register an already-built value.
	 *
	 * @param string $id    Service id.
	 * @param mixed  $value Service value.
	 */
	public function instance( string $id, $value ): void {
		unset( $this->factories[ $id ] );
		$this->instances[ $id ] = $value;
	}

	/**
	 * Whether a service is defined.
	 *
	 * @param string $id Service id.
	 */
	public function has( string $id ): bool {
		return array_key_exists( $id, $this->instances ) || isset( $this->factories[ $id ] );
	}

	/**
	 * Get a service, building it on first use.
	 *
	 * @template T of object
	 * @param string|class-string<T> $id Service id.
	 * @return ($id is class-string<T> ? T : mixed)
	 *
	 * @throws ContainerException When the id is unknown or its factory depends on itself.
	 */
	public function get( string $id ) {
		if ( array_key_exists( $id, $this->instances ) ) {
			return $this->instances[ $id ];
		}
		if ( ! isset( $this->factories[ $id ] ) ) {
			throw ContainerException::not_found( $id ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Escaped in ContainerException.
		}
		if ( isset( $this->resolving[ $id ] ) ) {
			throw ContainerException::circular( $id, array_keys( $this->resolving ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Escaped in ContainerException.
		}

		$this->resolving[ $id ] = true;
		try {
			$this->instances[ $id ] = ( $this->factories[ $id ] )( $this );
		} finally {
			unset( $this->resolving[ $id ] );
		}

		return $this->instances[ $id ];
	}
}
