<?php
/**
 * Bring one course over.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Migration;

use PublicLMS\Content\Curriculum;
use PublicLMS\Content\ItemType;
use PublicLMS\Content\Meta;
use PublicLMS\Content\PostTypes;
use PublicLMS\Content\Questions\QuestionRepository;
use PublicLMS\Content\Taxonomies;
use PublicLMS\Core\Install\Schema;
use PublicLMS\Learning\Community\ReviewService;
use PublicLMS\Learning\Enrollment;
use PublicLMS\Learning\EnrollmentRepository;
use PublicLMS\Learning\ProgressService;

defined( 'ABSPATH' ) || exit;

/**
 * Plan G7: copies a course from a Source into WPInterface LMS: the course and its settings, sections,
 * lessons, quizzes with their questions, assignments, then every student's enrollment and
 * progress, and reviews. Every copy remembers where it came from (_publms_migrated_from), so
 * running again skips content already copied and only brings new students and progress. No
 * emails or notifications go out while it runs.
 *
 * A dry run (R9) reads and maps exactly as a real one and counts what it would write, but skips
 * every write: content that would be new gets a stand-in id below zero, so the students,
 * progress and reviews that follow are mapped and counted the same way.
 */
final class Importer {

	public const ORIGIN = '_publms_migrated_from';
	public const SOURCE = 'import';

	/**
	 * Whether the course being brought over is a dry run.
	 *
	 * @var bool
	 */
	private bool $dry = false;

	/**
	 * The last stand-in id given in a dry run.
	 *
	 * @var int
	 */
	private int $stand_in = 0;

	/**
	 * Constructor.
	 *
	 * @param Curriculum           $curriculum  Curriculum.
	 * @param QuestionRepository   $questions   Questions.
	 * @param EnrollmentRepository $enrollments Enrollments.
	 * @param ProgressService      $progress    Progress.
	 * @param ReviewService        $reviews     Reviews.
	 */
	public function __construct(
		private readonly Curriculum $curriculum,
		private readonly QuestionRepository $questions,
		private readonly EnrollmentRepository $enrollments,
		private readonly ProgressService $progress,
		private readonly ReviewService $reviews
	) {
	}

	/**
	 * Copy a course and its students, or with $dry_run count what would be copied.
	 *
	 * `course` is our course (0 when it could not be copied, or in a dry run when it would be
	 * new); `created` says it is, or would be, new. `students` counts every student brought over
	 * or brought up to date, `enrollments` the new enrollments among them, and `progress` the
	 * lessons, quizzes and assignments newly marked complete.
	 *
	 * @param Source $source    Source.
	 * @param int    $course_id Source course.
	 * @param bool   $dry_run   Read and count only; write nothing.
	 * @return array{course: int, created: bool, title: string, sections: int, items: int, lessons: int, quizzes: int, assignments: int, questions: int, students: int, enrollments: int, progress: int, reviews: int, warnings: list<string>}
	 */
	public function course( Source $source, int $course_id, bool $dry_run = false ): array {
		$result = array(
			'course'      => 0,
			'created'     => false,
			'title'       => '',
			'sections'    => 0,
			'items'       => 0,
			'lessons'     => 0,
			'quizzes'     => 0,
			'assignments' => 0,
			'questions'   => 0,
			'students'    => 0,
			'enrollments' => 0,
			'progress'    => 0,
			'reviews'     => 0,
			'warnings'    => array(),
		);
		$quiet  = static fn() => null;
		add_filter( 'publms_email', $quiet, 999 );
		add_filter( 'publms_notify', '__return_false', 999 );
		$this->dry = $dry_run;
		try {
			$existing = self::find( $source->id(), $course_id, PostTypes::COURSE );
			$map      = null;
			if ( $existing > 0 ) {
				$result['course'] = $existing;
				$result['title']  = get_the_title( $existing );
				$published        = 'publish' === get_post_status( $existing );
			} else {
				$data = $source->course( $course_id );
				if ( null === $data ) {
					/* translators: %d: course id in the other plugin. */
					$result['warnings'][] = sprintf( __( 'Course %d could not be read.', 'wpinterface-lms' ), $course_id );
					return $result;
				}
				$content   = $this->content( $source, $course_id, $data );
				$map       = $content['map'];
				$published = 'publish' === $content['status'];
				unset( $content['map'], $content['status'] );
				$result = array_merge( $result, $content );
			}
			if ( 0 !== $result['course'] ) {
				$students = $this->students( $source, $course_id, $result['course'], $map );

				$result['students']    = $students['students'];
				$result['enrollments'] = $students['enrollments'];
				$result['progress']    = $students['progress'];
				$result['warnings']    = array_merge( $result['warnings'], $students['warnings'] );
				$result['reviews']     = $this->reviews( $source, $course_id, $result['course'], $published, $students['access'] );
			}
			if ( $result['course'] < 0 ) {
				$result['course'] = 0;
			}
		} finally {
			$this->dry = false;
			remove_filter( 'publms_email', $quiet, 999 );
			remove_filter( 'publms_notify', '__return_false', 999 );
		}//end try
		return $result;
	}

	/**
	 * The course, its curriculum and questions.
	 *
	 * @param Source               $source    Source.
	 * @param int                  $course_id Source course.
	 * @param array<string, mixed> $data      Course.
	 * @return array{course: int, created: bool, title: string, status: string, sections: int, items: int, lessons: int, quizzes: int, assignments: int, questions: int, warnings: list<string>, map: array<int, int>}
	 */
	private function content( Source $source, int $course_id, array $data ): array {
		$warnings = array();
		$counts   = array(
			'sections'    => 0,
			'items'       => 0,
			'lessons'     => 0,
			'quizzes'     => 0,
			'assignments' => 0,
			'questions'   => 0,
		);
		$map      = array();
		$status   = in_array( $data['status'] ?? '', array( 'publish', 'draft', 'pending', 'private' ), true ) ? (string) $data['status'] : 'draft';
		$new      = $this->write(
			static fn() => wp_insert_post(
				array(
					'post_type'    => PostTypes::COURSE,
					'post_title'   => (string) ( $data['title'] ?? '' ),
					'post_content' => (string) ( $data['content'] ?? '' ),
					'post_excerpt' => (string) ( $data['excerpt'] ?? '' ),
					'post_status'  => $status,
					'post_author'  => (int) ( $data['author'] ?? get_current_user_id() ),
					'post_date'    => (string) ( $data['date'] ?? '' ),
				),
				true
			)
		);
		if ( is_wp_error( $new ) ) {
			return array(
				'course'   => 0,
				'created'  => false,
				'title'    => (string) ( $data['title'] ?? '' ),
				'status'   => $status,
				'warnings' => array( $new->get_error_message() ),
				'map'      => array(),
			) + $counts;
		}
		$course = $new;
		if ( ! $this->dry ) {
			update_post_meta( $course, self::ORIGIN, $source->id() . ':' . $course_id );
			if ( (int) ( $data['thumbnail'] ?? 0 ) > 0 ) {
				set_post_thumbnail( $course, (int) $data['thumbnail'] );
			}
			foreach ( array(
				Taxonomies::CATEGORY => 'categories',
				Taxonomies::TAG      => 'tags',
			) as $taxonomy => $key ) {
				$names = array_values( array_filter( array_map( 'strval', (array) ( $data[ $key ] ?? array() ) ) ) );
				if ( array() !== $names ) {
					wp_set_object_terms( $course, $names, $taxonomy );
				}
			}
			if ( '' !== (string) ( $data['level'] ?? '' ) ) {
				wp_set_object_terms( $course, array( (string) $data['level'] ), Taxonomies::LEVEL );
			}
			Meta::save_settings( $course, (array) ( $data['settings'] ?? array() ) );
		}//end if

		foreach ( (array) ( $data['sections'] ?? array() ) as $section ) {
			$heading    = trim( (string) ( $section['title'] ?? '' ) );
			$section_id = $this->write( fn() => $this->curriculum->create_section( $course, '' === $heading ? __( 'Section', 'wpinterface-lms' ) : $heading ) );
			if ( is_wp_error( $section_id ) ) {
				$warnings[] = $section_id->get_error_message();
				continue;
			}
			++$counts['sections'];
			foreach ( (array) ( $section['items'] ?? array() ) as $item ) {
				$type = ItemType::tryFrom( (string) ( $item['type'] ?? '' ) );
				if ( null === $type ) {
					continue;
				}
				$title = trim( (string) ( $item['title'] ?? '' ) );
				$id    = $this->write(
					fn() => $this->curriculum->create_item(
						$course,
						$section_id,
						$type,
						'' === $title ? $type->label() : $title,
						null,
						array(
							'content'  => (string) ( $item['content'] ?? '' ),
							'status'   => 'publish' === ( $item['status'] ?? 'publish' ) ? 'publish' : 'draft',
							'preview'  => ! empty( $item['preview'] ),
							'settings' => (array) ( $item['settings'] ?? array() ),
						)
					)
				);
				if ( is_wp_error( $id ) ) {
					$warnings[] = $id->get_error_message();
					continue;
				}
				if ( ! $this->dry ) {
					update_post_meta( $id, self::ORIGIN, $source->id() . ':' . (int) $item['id'] );
				}
				$map[ (int) ( $item['id'] ?? 0 ) ] = $id;
				++$counts['items'];
				++$counts[ match ( $type ) {
					ItemType::Lesson     => 'lessons',
					ItemType::Quiz       => 'quizzes',
					ItemType::Assignment => 'assignments',
				} ];
				foreach ( (array) ( $item['questions'] ?? array() ) as $order => $question ) {
					$saved = $this->dry
						? $this->questions->validate( (array) $question )
						: $this->questions->create( $id, (array) $question + array( 'sort_order' => (int) $order ) );
					if ( is_wp_error( $saved ) ) {
						/* translators: 1: question title, 2: reason. */
						$warnings[] = sprintf( __( 'Question “%1$s” was skipped: %2$s', 'wpinterface-lms' ), (string) ( $question['title'] ?? '' ), $saved->get_error_message() );
					} else {
						++$counts['questions'];
					}
				}
			}//end foreach
		}//end foreach
		foreach ( (array) ( $data['warnings'] ?? array() ) as $warning ) {
			$warnings[] = (string) $warning;
		}
		return array(
			'course'   => $course,
			'created'  => true,
			'title'    => $this->dry ? (string) ( $data['title'] ?? '' ) : get_the_title( $course ),
			'status'   => $status,
			'warnings' => $warnings,
			'map'      => $map,
		) + $counts;
	}

	/**
	 * Students and their progress. Existing enrollments keep what they have; progress only grows.
	 *
	 * @param Source               $source    Source.
	 * @param int                  $course_id Source course.
	 * @param int                  $course    Our course (a stand-in below zero in a dry run).
	 * @param array<int, int>|null $map       Our item ids by source id, when just mapped.
	 * @return array{students: int, enrollments: int, progress: int, warnings: list<string>, access: array<int, bool>}
	 */
	private function students( Source $source, int $course_id, int $course, ?array $map ): array {
		global $wpdb;
		$map     = $map ?? $this->item_map( $source->id(), $course );
		$out     = array(
			'students'    => 0,
			'enrollments' => 0,
			'progress'    => 0,
			'warnings'    => array(),
			'access'      => array(),
		);
		$missing = 0;
		foreach ( $source->enrollments( $course_id ) as $row ) {
			$user = (int) $row['user_id'];
			if ( $user <= 0 || false === get_userdata( $user ) ) {
				++$missing;
				continue;
			}
			$enrollment = $course > 0 ? $this->enrollments->find( $user, $course ) : null;
			$created    = null === $enrollment || Enrollment::CANCELLED === $enrollment->status;
			if ( $created && ! $this->dry ) {
				$enrollment = $this->enrollments->upsert( $user, $course, self::SOURCE, 0, $row['expires_at'] );
				if ( null === $enrollment ) {
					continue;
				}
				if ( '' !== (string) $row['enrolled_at'] ) {
					$wpdb->update( Schema::table( 'enrollments' ), array( 'enrolled_at' => (string) $row['enrolled_at'] ), array( 'id' => $enrollment->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table; keeps the original date.
				}
			}
			$out['enrollments'] += $created ? 1 : 0;
			// A cancelled enrollment is reopened on the same row, so its progress counts.
			$done = null === $enrollment ? array() : $this->progress->statuses( $enrollment );
			foreach ( $row['completed_items'] as $source_item ) {
				$item = $map[ (int) $source_item ] ?? 0;
				if ( 0 === $item || ProgressService::COMPLETED === ( $done[ $item ] ?? '' ) ) {
					continue;
				}
				$done[ $item ] = ProgressService::COMPLETED;
				++$out['progress'];
				if ( ! $this->dry && null !== $enrollment ) {
					$type       = ItemType::from_post_type( (string) get_post_type( $item ) );
					$enrollment = $this->progress->set( $enrollment, $item, null === $type ? 'lesson' : $type->value, ProgressService::COMPLETED, array( 'imported' => true ) );
				}
			}
			$completed = null !== $row['completed_at'] && '' !== $row['completed_at'];
			if ( $this->dry ) {
				// As Enrollment::grants_access() would see the row afterwards, for reviews.
				$status                 = $completed ? Enrollment::COMPLETED : ( $created || null === $enrollment ? Enrollment::ACTIVE : $enrollment->status );
				$expires                = (string) ( $created || null === $enrollment ? $row['expires_at'] : $enrollment->expires_at );
				$out['access'][ $user ] = in_array( $status, array( Enrollment::ACTIVE, Enrollment::COMPLETED ), true ) && ( '' === $expires || strtotime( $expires . ' UTC' ) > time() );
			} elseif ( null !== $enrollment ) {
				$this->enrollments->forget( $user, $course );
				$enrollment = $this->enrollments->find( $user, $course ) ?? $enrollment;
				if ( $completed ) {
					$this->enrollments->update(
						$enrollment,
						array(
							'status'       => Enrollment::COMPLETED,
							'completed_at' => (string) $row['completed_at'],
						)
					);
				}
			}
			++$out['students'];
		}//end foreach
		if ( $missing > 0 ) {
			/* translators: %d: number of enrollments. */
			$out['warnings'][] = sprintf( _n( '%d enrollment belongs to an account that is no longer on this site and is skipped.', '%d enrollments belong to accounts that are no longer on this site and are skipped.', $missing, 'wpinterface-lms' ), $missing );
		}
		return $out;
	}

	/**
	 * Reviews, once per student.
	 *
	 * @param Source           $source    Source.
	 * @param int              $course_id Source course.
	 * @param int              $course    Our course (a stand-in below zero in a dry run).
	 * @param bool             $published Whether our course is, or would be, published.
	 * @param array<int, bool> $access    In a dry run, whether each student brought over would have access.
	 */
	private function reviews( Source $source, int $course_id, int $course, bool $published, array $access ): int {
		$count = 0;
		$seen  = array();
		foreach ( $source->reviews( $course_id ) as $review ) {
			$user = (int) $review['user_id'];
			if ( $user <= 0 || isset( $seen[ $user ] ) || ( $course > 0 && null !== $this->reviews->find_by_user( $user, $course ) ) ) {
				continue;
			}
			if ( $this->dry ) {
				// What ReviewService::submit() checks: a published course and an enrollment with access.
				$enrollment = $course > 0 && ! isset( $access[ $user ] ) ? $this->enrollments->find( $user, $course ) : null;
				$saved      = $published && ( $access[ $user ] ?? ( null !== $enrollment && $enrollment->grants_access() ) );
			} else {
				$saved = ! is_wp_error( $this->reviews->submit( $user, $course, max( 1, min( 5, (int) $review['rating'] ) ), (string) $review['content'] ) );
			}
			if ( $saved ) {
				$seen[ $user ] = true;
				++$count;
			}
		}
		return $count;
	}

	/**
	 * Run a write that returns a new post's id, or in a dry run skip it and return a stand-in id
	 * below zero.
	 *
	 * @param callable(): (int|\WP_Error) $write The write.
	 * @return int|\WP_Error
	 */
	private function write( callable $write ) {
		if ( $this->dry ) {
			return --$this->stand_in;
		}
		$id = $write();
		return is_wp_error( $id ) ? $id : (int) $id;
	}

	/**
	 * Our item ids by their source ids, for a course.
	 *
	 * @param string $source Source id.
	 * @param int    $course Our course.
	 * @return array<int, int>
	 */
	private function item_map( string $source, int $course ): array {
		$map = array();
		foreach ( $this->curriculum->ids( $course ) as $id ) {
			$origin = (string) get_post_meta( (int) $id, self::ORIGIN, true );
			if ( str_starts_with( $origin, $source . ':' ) ) {
				$map[ (int) substr( $origin, strlen( $source ) + 1 ) ] = (int) $id;
			}
		}
		return $map;
	}

	/**
	 * Our copy of a source post, or 0.
	 *
	 * @param string $source    Source id.
	 * @param int    $source_id Source post.
	 * @param string $post_type Our post type.
	 */
	public static function find( string $source, int $source_id, string $post_type ): int {
		$ids = get_posts(
			array(
				'post_type'      => $post_type,
				'post_status'    => 'any',
				'fields'         => 'ids',
				'posts_per_page' => 1,
				'no_found_rows'  => true,
				'meta_key'       => self::ORIGIN, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One lookup per course.
				'meta_value'     => $source . ':' . $source_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- As above.
			)
		);
		return (int) ( $ids[0] ?? 0 );
	}
}
