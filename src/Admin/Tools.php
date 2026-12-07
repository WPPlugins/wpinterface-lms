<?php
/**
 * Maintenance tools.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Admin;

use PublicLMS\Content\Curriculum;
use PublicLMS\Content\PostTypes;
use PublicLMS\Content\SampleCourse;
use PublicLMS\Core\Install\Schema;
use PublicLMS\Core\Pages;
use PublicLMS\Learning\Community\ReviewService;
use PublicLMS\Learning\Enrollment;
use PublicLMS\Learning\EnrollmentService;
use PublicLMS\Learning\ProgressService;

defined( 'ABSPATH' ) || exit;

/**
 * Plan A4: the jobs behind LMS → Tools and the setup wizard. Each returns a short report. Long
 * jobs (recounting progress) work in batches the screen calls until they are done.
 */
final class Tools {

	public const SETUP_OPTION = 'publms_setup';

	/**
	 * Constructor.
	 *
	 * @param Curriculum        $curriculum Curriculum.
	 * @param ProgressService   $progress   Progress.
	 * @param EnrollmentService $enrollment Enrollment.
	 * @param ReviewService     $reviews    Reviews.
	 * @param Pages             $pages      Pages.
	 * @param SampleCourse      $sample     Sample course.
	 */
	public function __construct(
		private readonly Curriculum $curriculum,
		private readonly ProgressService $progress,
		private readonly EnrollmentService $enrollment,
		private readonly ReviewService $reviews,
		private readonly Pages $pages,
		private readonly SampleCourse $sample
	) {
	}

	/**
	 * Recount progress for a batch of enrollments, and the course counts once at the end.
	 *
	 * @param int $offset First enrollment (by id order) of this batch.
	 * @param int $batch  Enrollments per batch.
	 * @return array{done: int, total: int, next: int|null}
	 */
	public function recount( int $offset, int $batch = 200 ): array {
		global $wpdb;
		$table = Schema::table( 'enrollments' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Custom table, a maintenance job.
		$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id ASC LIMIT %d OFFSET %d', $table, $batch, max( 0, $offset ) ), ARRAY_A );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
		$done = 0;
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$enrollment = Enrollment::from_row( $row );
			if ( Enrollment::CANCELLED !== $enrollment->status ) {
				$this->progress->recompute( $enrollment );
			}
			++$done;
		}
		$next = $offset + $done < $total ? $offset + $done : null;
		if ( null === $next ) {
			$this->recount_courses();
		}
		return array(
			'done'  => $offset + $done,
			'total' => $total,
			'next'  => $next,
		);
	}

	/**
	 * Student counts and rating summaries of every course.
	 */
	public function recount_courses(): int {
		$ids = get_posts(
			array(
				'post_type'      => PostTypes::COURSE,
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);
		foreach ( array_map( 'intval', $ids ) as $id ) {
			$this->enrollment->count_students( $id );
			$this->reviews->recount( $id );
		}
		return count( $ids );
	}

	/**
	 * Rebuild every course's stored curriculum from its posts.
	 */
	public function rebuild_curricula(): int {
		$ids = get_posts(
			array(
				'post_type'      => PostTypes::COURSE,
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);
		foreach ( array_map( 'intval', $ids ) as $id ) {
			$this->curriculum->rebuild( $id );
		}
		return count( $ids );
	}

	/**
	 * Clear the plugin's cached data (object cache groups and stored curricula).
	 */
	public function clear_caches(): int {
		foreach ( array( 'publms_enrollments', ProgressService::CACHE_GROUP ) as $group ) {
			if ( function_exists( 'wp_cache_flush_group' ) && wp_cache_supports( 'flush_group' ) ) {
				wp_cache_flush_group( $group );
			}
		}
		return $this->rebuild_curricula();
	}

	/**
	 * Create the plugin's missing pages.
	 *
	 * @return array<string, int> Page ids by key.
	 */
	public function create_pages(): array {
		return $this->pages->create_missing();
	}

	/**
	 * Create the sample course (once).
	 *
	 * @return int|\WP_Error Course id.
	 */
	public function sample_course() {
		return $this->sample->create();
	}

	/**
	 * The sample course already made, or 0.
	 */
	public function existing_sample(): int {
		return $this->sample->existing();
	}

	/**
	 * What the setup wizard knows: which steps are done.
	 *
	 * @return array{done: bool, pages: array<string, array{title: string, url: string}>, sample: int, sample_url: string}
	 */
	public function setup_state(): array {
		$pages = array();
		foreach ( Pages::definitions() as $key => $definition ) {
			$pages[ $key ] = array(
				'title' => $definition['title'],
				'url'   => $this->pages->url( $key ),
			);
		}
		$sample = $this->sample->existing();
		return array(
			'done'       => (bool) get_option( self::SETUP_OPTION, false ),
			'pages'      => $pages,
			'sample'     => $sample,
			'sample_url' => $sample > 0 ? (string) get_permalink( $sample ) : '',
		);
	}

	/**
	 * Mark the wizard finished (or dismissed).
	 */
	public function finish_setup(): void {
		update_option( self::SETUP_OPTION, 1, false );
	}
}
