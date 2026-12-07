<?php
/**
 * WP-CLI: wp publms status.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Cli;

use PublicLMS\Container\Container;
use PublicLMS\Core\Features\Features;
use PublicLMS\Core\StatusReport;
use WP_CLI;

defined( 'ABSPATH' ) || exit;

/**
 * Report the plugin's edition, database, roles, pages, scheduling, stores and feature availability.
 *
 * ## OPTIONS
 *
 * [--format=<format>]
 * : table (default), json, csv or yaml.
 *
 * ## EXAMPLES
 *
 *     wp publms status
 *     wp publms status --format=json
 */
final class StatusCommand {

	/**
	 * Constructor.
	 *
	 * @param Container $container Service container.
	 */
	public function __construct( private readonly Container $container ) {
	}

	/**
	 * Run the command.
	 *
	 * @param list<string>          $args       Positional arguments.
	 * @param array<string, string> $assoc_args Named arguments.
	 */
	public function __invoke( array $args, array $assoc_args ): void {
		unset( $args );
		$rows = array(
			array(
				'check'   => 'version',
				'status'  => StatusReport::GOOD,
				'message' => PUBLMS_VERSION,
			),
		);
		foreach ( $this->container->get( StatusReport::class )->checks() as $check ) {
			$rows[] = array(
				'check'   => $check['id'],
				'status'  => $check['status'],
				'message' => $check['message'],
			);
		}
		$features  = $this->container->get( Features::class )->report();
		$available = count( array_filter( $features, static fn( array $row ): bool => $row['available'] ) );
		$rows[]    = array(
			'check'   => 'features',
			'status'  => StatusReport::GOOD,
			'message' => sprintf( '%d of %d available', $available, count( $features ) ),
		);
		WP_CLI\Utils\format_items( (string) ( $assoc_args['format'] ?? 'table' ), $rows, array( 'check', 'status', 'message' ) );
	}
}
