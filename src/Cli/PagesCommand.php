<?php
/**
 * WP-CLI: wp publms pages.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Cli;

use PublicLMS\Container\Container;
use PublicLMS\Content\Taxonomies;
use PublicLMS\Core\Pages;
use WP_CLI;

defined( 'ABSPATH' ) || exit;

/**
 * The pages the plugin renders into.
 */
final class PagesCommand {

	/**
	 * Constructor.
	 *
	 * @param Container $container Service container.
	 */
	public function __construct( private readonly Container $container ) {
	}

	/**
	 * List the pages and their state.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : table (default), json, csv or yaml.
	 *
	 * @subcommand list
	 *
	 * @param list<string>          $args       Positional arguments.
	 * @param array<string, string> $assoc_args Named arguments.
	 */
	public function list_( array $args, array $assoc_args ): void {
		unset( $args );
		$pages = $this->container->get( Pages::class );
		$rows  = array();
		foreach ( Pages::definitions() as $key => $definition ) {
			$id     = $pages->id( $key );
			$rows[] = array(
				'page'  => $key,
				'title' => $definition['title'],
				'id'    => $id > 0 ? (string) $id : '-',
				'url'   => $id > 0 ? $pages->url( $key ) : '',
			);
		}
		WP_CLI\Utils\format_items( (string) ( $assoc_args['format'] ?? 'table' ), $rows, array( 'page', 'title', 'id', 'url' ) );
	}

	/**
	 * Create the missing pages and the default course levels.
	 *
	 * ## EXAMPLES
	 *
	 *     wp publms pages create
	 *
	 * @param list<string>          $args       Positional arguments.
	 * @param array<string, string> $assoc_args Named arguments.
	 */
	public function create( array $args, array $assoc_args ): void {
		unset( $args, $assoc_args );
		$ids = $this->container->get( Pages::class )->create_missing();
		foreach ( $ids as $key => $id ) {
			WP_CLI::log( sprintf( '%s: page %d', $key, $id ) );
		}
		$levels = Taxonomies::create_default_levels();
		WP_CLI::success( sprintf( '%d pages set, %d levels created.', count( $ids ), $levels ) );
	}

	/**
	 * Point a page key at an existing page.
	 *
	 * ## OPTIONS
	 *
	 * <page>
	 * : dashboard, instructor or verify.
	 *
	 * <id>
	 * : Page id, or 0 to unset.
	 *
	 * @param list<string>          $args       Positional arguments.
	 * @param array<string, string> $assoc_args Named arguments.
	 */
	public function assign( array $args, array $assoc_args ): void {
		unset( $assoc_args );
		$key = (string) ( $args[0] ?? '' );
		if ( ! isset( Pages::definitions()[ $key ] ) ) {
			WP_CLI::error( sprintf( 'Unknown page %s.', $key ) );
		}
		$id = (int) ( $args[1] ?? 0 );
		if ( $id > 0 && 'page' !== get_post_type( $id ) ) {
			WP_CLI::error( sprintf( '%d is not a page.', $id ) );
		}
		$this->container->get( Pages::class )->assign( $key, $id );
		WP_CLI::success( $id > 0 ? sprintf( '%s is page %d.', $key, $id ) : sprintf( '%s unset.', $key ) );
	}
}
