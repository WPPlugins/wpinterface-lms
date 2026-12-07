<?php
/**
 * WP-CLI: wp publms course export|import.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Content\Library;

use WP_CLI;

defined( 'ABSPATH' ) || exit;

/**
 * Export a course as JSON on standard output, or import a JSON file. The plugin writes no file
 * itself: redirect the output to save it, e.g. `wp publms course export 12 > course.json`.
 *
 * ## OPTIONS
 *
 * <id-or-file>
 * : The course id to export, or the JSON file to import.
 *
 * [--porcelain]
 * : Import: print the new course id only.
 */
final class PortabilityCommand {

	/**
	 * Constructor.
	 *
	 * @param Portability $portability Export and import.
	 * @param string      $mode        'export' or 'import'.
	 */
	public function __construct(
		private readonly Portability $portability,
		private readonly string $mode
	) {
	}

	/**
	 * Run the command.
	 *
	 * @param list<string>          $args       Positional arguments.
	 * @param array<string, string> $assoc_args Named arguments.
	 */
	public function __invoke( array $args, array $assoc_args ): void {
		if ( 'export' === $this->mode ) {
			$document = $this->portability->export( (int) ( $args[0] ?? 0 ) );
			if ( is_wp_error( $document ) ) {
				WP_CLI::error( $document->get_error_message() );
			}
			WP_CLI::line( (string) wp_json_encode( $document, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
			return;
		}
		$file = (string) ( $args[0] ?? '' );
		if ( '' === $file || ! is_readable( $file ) ) {
			WP_CLI::error( 'File not found.' );
		}
		$data = json_decode( (string) file_get_contents( $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file given on the command line.
		if ( ! is_array( $data ) ) {
			WP_CLI::error( 'The file is not JSON.' );
		}
		$id = $this->portability->import( $data );
		if ( is_wp_error( $id ) ) {
			WP_CLI::error( $id->get_error_message() );
		}
		isset( $assoc_args['porcelain'] ) ? WP_CLI::line( (string) $id ) : WP_CLI::success( sprintf( 'Imported as course %d.', $id ) );
	}
}
