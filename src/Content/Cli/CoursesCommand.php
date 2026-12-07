<?php
/**
 * WP-CLI: wp publms course.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Content\Cli;

use PublicLMS\Container\Container;
use PublicLMS\Content\Course;
use PublicLMS\Content\CourseDuplicator;
use PublicLMS\Content\CourseRepository;
use PublicLMS\Content\Curriculum;
use PublicLMS\Content\ItemType;
use WP_CLI;

defined( 'ABSPATH' ) || exit;

/**
 * Courses and their curriculum.
 */
final class CoursesCommand {

	/**
	 * Constructor.
	 *
	 * @param Container $container Service container.
	 */
	public function __construct( private readonly Container $container ) {
	}

	/**
	 * List courses.
	 *
	 * ## OPTIONS
	 *
	 * [--search=<text>]
	 * : Search titles and content.
	 *
	 * [--status=<status>]
	 * : publish, draft, pending, private or future.
	 *
	 * [--per_page=<n>]
	 * : Courses per page (default 20, max 100).
	 *
	 * [--page=<n>]
	 * : Page.
	 *
	 * [--format=<format>]
	 * : table (default), json, csv, yaml, ids or count.
	 *
	 * @subcommand list
	 *
	 * @param list<string>          $args       Positional arguments.
	 * @param array<string, string> $assoc_args Named arguments.
	 */
	public function list_( array $args, array $assoc_args ): void {
		unset( $args );
		$query = array_intersect_key( $assoc_args, array_flip( array( 'search', 'status', 'per_page', 'page' ) ) );
		if ( empty( $query['per_page'] ) && in_array( $assoc_args['format'] ?? '', array( 'ids', 'count' ), true ) ) {
			$query['per_page'] = 100;
		}
		$result = $this->courses()->query( $query );
		$format = (string) ( $assoc_args['format'] ?? 'table' );
		if ( 'count' === $format ) {
			WP_CLI::line( (string) $result['total'] );
			return;
		}
		if ( 'ids' === $format ) {
			WP_CLI::line( implode( ' ', array_map( static fn( Course $c ): int => $c->id, $result['items'] ) ) );
			return;
		}
		$rows = array();
		foreach ( $result['items'] as $course ) {
			$counts = $this->tree_service()->counts( $course->id );
			$rows[] = array(
				'id'       => $course->id,
				'title'    => $course->title,
				'status'   => $course->status,
				'sections' => $counts['sections'],
				'items'    => $counts['items'],
				'version'  => $course->version,
				'modified' => $course->modified,
			);
		}
		WP_CLI\Utils\format_items( $format, $rows, array( 'id', 'title', 'status', 'sections', 'items', 'version', 'modified' ) );
	}

	/**
	 * Create a course.
	 *
	 * ## OPTIONS
	 *
	 * <title>
	 * : Title.
	 *
	 * [--status=<status>]
	 * : draft (default) or publish.
	 *
	 * [--excerpt=<text>]
	 * : Short description.
	 *
	 * [--porcelain]
	 * : Print the id only.
	 *
	 * @param list<string>          $args       Positional arguments.
	 * @param array<string, string> $assoc_args Named arguments.
	 */
	public function create( array $args, array $assoc_args ): void {
		$course = $this->courses()->create(
			array(
				'title'   => (string) ( $args[0] ?? '' ),
				'status'  => (string) ( $assoc_args['status'] ?? 'draft' ),
				'excerpt' => (string) ( $assoc_args['excerpt'] ?? '' ),
			)
		);
		if ( is_wp_error( $course ) ) {
			WP_CLI::error( $course->get_error_message() );
		}
		if ( isset( $assoc_args['porcelain'] ) ) {
			WP_CLI::line( (string) $course->id );
			return;
		}
		WP_CLI::success( sprintf( 'Course %d created: %s', $course->id, $course->title ) );
	}

	/**
	 * Show a course's curriculum.
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : Course id.
	 *
	 * [--format=<format>]
	 * : tree (default) or json.
	 *
	 * @param list<string>          $args       Positional arguments.
	 * @param array<string, string> $assoc_args Named arguments.
	 */
	public function curriculum( array $args, array $assoc_args ): void {
		$id   = $this->course_id( $args );
		$tree = $this->tree_service()->tree( $id );
		if ( 'json' === ( $assoc_args['format'] ?? 'tree' ) ) {
			WP_CLI::line( (string) wp_json_encode( $tree, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
			return;
		}
		WP_CLI::line( sprintf( '%s (version %d)', get_the_title( $id ), $tree['version'] ) );
		foreach ( $tree['sections'] as $section ) {
			WP_CLI::line( sprintf( '  [%d] %s', $section['id'], $section['title'] ) );
			foreach ( $section['items'] as $item ) {
				WP_CLI::line( sprintf( '      [%d] %-10s %s%s', $item['id'], $item['type'], $item['title'], $item['preview'] ? ' (preview)' : '' ) );
			}
		}
	}

	/**
	 * Add a section.
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : Course id.
	 *
	 * <title>
	 * : Section title.
	 *
	 * [--porcelain]
	 * : Print the id only.
	 *
	 * @subcommand add-section
	 *
	 * @param list<string>          $args       Positional arguments.
	 * @param array<string, string> $assoc_args Named arguments.
	 */
	public function add_section( array $args, array $assoc_args ): void {
		$id      = $this->course_id( $args );
		$section = $this->tree_service()->create_section( $id, (string) ( $args[1] ?? '' ) );
		if ( is_wp_error( $section ) ) {
			WP_CLI::error( $section->get_error_message() );
		}
		isset( $assoc_args['porcelain'] ) ? WP_CLI::line( (string) $section ) : WP_CLI::success( sprintf( 'Section %d added.', $section ) );
	}

	/**
	 * Add a lesson, quiz or assignment to a section.
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : Course id.
	 *
	 * <section>
	 * : Section id.
	 *
	 * <type>
	 * : lesson, quiz or assignment.
	 *
	 * <title>
	 * : Title.
	 *
	 * [--content=<html>]
	 * : Content.
	 *
	 * [--preview]
	 * : Free to preview without enrolling.
	 *
	 * [--porcelain]
	 * : Print the id only.
	 *
	 * @subcommand add-item
	 *
	 * @param list<string>          $args       Positional arguments.
	 * @param array<string, string> $assoc_args Named arguments.
	 */
	public function add_item( array $args, array $assoc_args ): void {
		$id   = $this->course_id( $args );
		$type = ItemType::from_value( $args[2] ?? '' );
		if ( null === $type ) {
			WP_CLI::error( 'Type must be lesson, quiz or assignment.' );
		}
		$item = $this->tree_service()->create_item(
			$id,
			(int) ( $args[1] ?? 0 ),
			$type,
			(string) ( $args[3] ?? '' ),
			null,
			array(
				'content' => (string) ( $assoc_args['content'] ?? '' ),
				'preview' => isset( $assoc_args['preview'] ),
			)
		);
		if ( is_wp_error( $item ) ) {
			WP_CLI::error( $item->get_error_message() );
		}
		isset( $assoc_args['porcelain'] ) ? WP_CLI::line( (string) $item ) : WP_CLI::success( sprintf( '%s %d added.', ucfirst( $type->value ), $item ) );
	}

	/**
	 * Duplicate a course.
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : Course id.
	 *
	 * [--title=<title>]
	 * : Title of the copy.
	 *
	 * [--porcelain]
	 * : Print the id only.
	 *
	 * @param list<string>          $args       Positional arguments.
	 * @param array<string, string> $assoc_args Named arguments.
	 */
	public function duplicate( array $args, array $assoc_args ): void {
		$id   = $this->course_id( $args );
		$copy = $this->container->get( CourseDuplicator::class )->duplicate( $id, (string) ( $assoc_args['title'] ?? '' ) );
		if ( is_wp_error( $copy ) ) {
			WP_CLI::error( $copy->get_error_message() );
		}
		isset( $assoc_args['porcelain'] ) ? WP_CLI::line( (string) $copy ) : WP_CLI::success( sprintf( 'Course %d duplicated as %d.', $id, $copy ) );
	}

	/**
	 * Trash a course and its curriculum.
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : Course id.
	 *
	 * [--force]
	 * : Delete permanently.
	 *
	 * [--yes]
	 * : Skip the confirmation.
	 *
	 * @param list<string>          $args       Positional arguments.
	 * @param array<string, string> $assoc_args Named arguments.
	 */
	public function delete( array $args, array $assoc_args ): void {
		$id = $this->course_id( $args );
		WP_CLI::confirm( sprintf( '%s course %d and everything in it?', isset( $assoc_args['force'] ) ? 'Delete' : 'Trash', $id ), $assoc_args );
		if ( ! $this->courses()->delete( $id, isset( $assoc_args['force'] ) ) ) {
			WP_CLI::error( 'The course could not be removed.' );
		}
		WP_CLI::success( sprintf( 'Course %d %s.', $id, isset( $assoc_args['force'] ) ? 'deleted' : 'trashed' ) );
	}

	/**
	 * A course id from the first argument, or an error.
	 *
	 * @param list<string> $args Positional arguments.
	 */
	private function course_id( array $args ): int {
		$id = (int) ( $args[0] ?? 0 );
		if ( null === $this->courses()->find( $id ) ) {
			WP_CLI::error( sprintf( 'Course %d not found.', $id ) );
		}
		return $id;
	}

	/**
	 * Courses.
	 */
	private function courses(): CourseRepository {
		return $this->container->get( CourseRepository::class );
	}

	/**
	 * The curriculum service.
	 */
	private function tree_service(): Curriculum {
		return $this->container->get( Curriculum::class );
	}
}
