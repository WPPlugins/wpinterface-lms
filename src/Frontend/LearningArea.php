<?php
/**
 * The learning area.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Frontend;

use PublicLMS\Content\Curriculum;
use PublicLMS\Content\ItemType;
use PublicLMS\Content\Meta;
use PublicLMS\Content\PostTypes;
use PublicLMS\Core\PageCache;
use PublicLMS\Core\Scripts;
use PublicLMS\Core\Settings\Options;
use PublicLMS\Learning\AccessDecision;
use PublicLMS\Learning\AccessPolicy;
use PublicLMS\Learning\EnrollmentRepository;
use PublicLMS\Learning\LessonService;
use PublicLMS\Learning\ProgressService;

defined( 'ABSPATH' ) || exit;

/**
 * A lesson, quiz or assignment opens in the learning area (plan Section 5.5, L1): a page of its
 * own outside the theme's layout, with the course's curriculum beside the content. Its address
 * is the item's own permalink (/courses/lesson/{slug}/, or ?publms_lesson= with plain
 * permalinks), so no extra rewrite rules are needed and every link to an item lands here.
 *
 * Refused visitors see the same page with the content replaced by what to do next (log in,
 * enroll). The page is never cached: it shows one person's progress.
 */
final class LearningArea {

	/**
	 * The context of the current request, once built.
	 *
	 * @var array<string, mixed>|null
	 */
	private ?array $current = null;

	/**
	 * Constructor.
	 *
	 * @param AccessPolicy         $access      Access.
	 * @param EnrollmentRepository $enrollments Enrollments.
	 * @param ProgressService      $progress    Progress.
	 * @param LessonService        $lessons     Lessons.
	 * @param Curriculum           $curriculum  Curriculum.
	 * @param Options              $options     Settings.
	 * @param TemplateLoader       $templates   Templates.
	 */
	public function __construct(
		private readonly AccessPolicy $access,
		private readonly EnrollmentRepository $enrollments,
		private readonly ProgressService $progress,
		private readonly LessonService $lessons,
		private readonly Curriculum $curriculum,
		private readonly Options $options,
		private readonly TemplateLoader $templates
	) {
	}

	/**
	 * Attach hooks.
	 */
	public function hooks(): void {
		add_action( 'template_redirect', array( $this, 'prepare' ), 5 );
		add_filter( 'template_include', array( $this, 'template' ), 99 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * The learning area's stylesheet and Interactivity API store.
	 */
	public function enqueue(): void {
		if ( null === $this->current ) {
			return;
		}
		Scripts::enqueue_style( 'learning/view' );
		if ( Scripts::register_module( 'learning/view', 'publms/learning' ) ) {
			wp_enqueue_script_module( 'publms/learning' );
		}
	}

	/**
	 * Whether the main query is a curriculum item.
	 */
	public static function is_item_request(): bool {
		return is_singular( PostTypes::items() );
	}

	/**
	 * Build the context, stop caching, and record that an enrolled student opened the item.
	 */
	public function prepare(): void {
		if ( ! self::is_item_request() ) {
			return;
		}
		$item = get_queried_object();
		if ( ! $item instanceof \WP_Post ) {
			return;
		}
		PageCache::exclude( 'learning area' );

		$this->current = $this->context( get_current_user_id(), (int) $item->ID );
		// An unpublished course is not found, outline included, except by its staff and by
		// students already enrolled, who are told it is not published.
		if ( AccessDecision::UNPUBLISHED === $this->current['decision']->reason && null === $this->current['enrollment'] ) {
			$this->current = null;
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			nocache_headers();
			return;
		}
		if ( ! $this->current['decision']->granted || AccessDecision::PREVIEW === $this->current['decision']->reason ) {
			add_filter( 'wp_robots', 'wp_robots_no_robots' );
		}
		if ( $this->current['decision']->granted && null !== $this->current['enrollment'] && 'GET' === ( isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET' ) ) {
			$this->lessons->opened( (int) $this->current['user_id'], (int) $item->ID );
			$this->current = $this->context( get_current_user_id(), (int) $item->ID );
		}
	}

	/**
	 * Use the learning area template for items.
	 *
	 * @param string $template Template chosen by WordPress.
	 */
	public function template( string $template ): string {
		if ( null === $this->current || ! self::is_item_request() ) {
			return $template;
		}
		$path = $this->templates->locate( 'learning/index' );
		return '' === $path ? $template : $path;
	}

	/**
	 * The context the templates receive.
	 *
	 * @return array<string, mixed>
	 */
	public function current(): array {
		return $this->current ?? array();
	}

	/**
	 * Everything the learning area shows for a user and an item.
	 *
	 * @param int $user_id User (0 for a visitor).
	 * @param int $item_id Item.
	 * @return array<string, mixed>
	 */
	public function context( int $user_id, int $item_id ): array {
		$item       = get_post( $item_id );
		$type       = null === $item ? null : ItemType::from_post_type( (string) $item->post_type );
		$course_id  = (int) get_post_meta( $item_id, Meta::COURSE_ID, true );
		$decision   = $this->access->can_access_item( $user_id, $item_id );
		$enrollment = $this->enrollments->find( $user_id, $course_id );
		$is_staff   = $this->access->is_staff( $user_id, $course_id );
		$summary    = $this->progress->summary( null !== $enrollment && $enrollment->grants_access() ? $enrollment : null, $course_id );
		$statuses   = array();
		foreach ( $summary['items'] as $row ) {
			$statuses[ $row['id'] ] = $row['status'];
		}

		// Staff see drafts too, marked as such; students see what completion counts.
		$sections = array();
		$flat     = array();
		$tree     = $this->curriculum->cached( $course_id );
		$ids      = array();
		foreach ( $tree['sections'] as $section ) {
			foreach ( $section['items'] as $row ) {
				$ids[] = (int) $row['id'];
			}
		}
		$enrolled = null !== $enrollment && $enrollment->grants_access();
		// Only drip decides item by item. Without it one decision (the current item's, or the
		// first locked item's when the current one is a free preview) answers for every item, and
		// the items' posts and settings need not be loaded.
		$per_item = 'none' !== (string) ( Meta::settings( $course_id )['drip'] ?? 'none' );
		$shared   = $decision;
		if ( $per_item && $enrolled ) {
			// Settings are read per item below, so load their meta in one query.
			_prime_post_caches( $ids, false, true );
		} elseif ( $enrolled && AccessDecision::PREVIEW === $decision->reason ) {
			foreach ( $tree['sections'] as $section ) {
				foreach ( $section['items'] as $row ) {
					if ( ! $row['preview'] && 'publish' === ( $row['status'] ?? 'publish' ) ) {
						$shared = $this->access->decide( $user_id, (int) $row['id'], $course_id, 'publish', false );
						break 2;
					}
				}
			}
		}
		foreach ( $tree['sections'] as $section ) {
			$rows = array();
			foreach ( $section['items'] as $row ) {
				$published = 'publish' === ( $row['status'] ?? 'publish' );
				if ( ! $published && ! $is_staff ) {
					continue;
				}
				// Each item's own answer (ADR 0002): drip and prerequisites lock items one by one.
				$locked = ! $is_staff && ! (bool) $row['preview'];
				$note   = '';
				if ( $locked && $enrolled ) {
					$answer = (int) $row['id'] === $item_id ? $decision : ( $per_item ? $this->access->can_access_item( $user_id, (int) $row['id'] ) : $shared );
					$locked = ! $answer->granted;
					if ( $locked && AccessDecision::DRIP === $answer->reason && isset( $answer->context['unlock'] ) ) {
						/* translators: %s: date and time an item opens. */
						$note = sprintf( __( 'Opens %s', 'wpinterface-lms' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $answer->context['unlock'] ) );
					}
				}
				$entry  = array(
					'id'      => (int) $row['id'],
					'type'    => (string) $row['type'],
					'title'   => (string) $row['title'],
					'preview' => (bool) $row['preview'],
					'draft'   => ! $published,
					'status'  => $statuses[ (int) $row['id'] ] ?? '',
					'url'     => (string) ( $row['url'] ?? get_permalink( (int) $row['id'] ) ),
					'current' => (int) $row['id'] === $item_id,
					'locked'  => $locked,
					'note'    => $note,
				);
				$rows[] = $entry;
				$flat[] = $entry;
			}//end foreach
			if ( array() !== $rows ) {
				$sections[] = array(
					'id'    => (int) $section['id'],
					'title' => (string) $section['title'],
					'items' => $rows,
				);
			}
		}//end foreach

		$position = 0;
		foreach ( $flat as $index => $entry ) {
			if ( $entry['current'] ) {
				$position = $index;
			}
		}

		/**
		 * Filter the learning area's context before it renders.
		 *
		 * @since 0.3.0
		 * @param array<string, mixed> $context Context.
		 * @param int                  $user_id User.
		 * @param int                  $item_id Item.
		 */
		return (array) apply_filters(
			'publms_learning_context',
			array(
				'user_id'    => $user_id,
				'item'       => $item,
				'type'       => null === $type ? '' : $type->value,
				'settings'   => null === $item ? array() : Meta::settings( $item_id ),
				'course_id'  => $course_id,
				'course'     => get_post( $course_id ),
				'decision'   => $decision,
				'enrollment' => $enrollment,
				'is_staff'   => $is_staff,
				'summary'    => $summary,
				'sections'   => $sections,
				'position'   => $position,
				'count'      => count( $flat ),
				'previous'   => $flat[ $position - 1 ] ?? null,
				'next'       => $flat[ $position + 1 ] ?? null,
				'status'     => $statuses[ $item_id ] ?? '',
				'manual'     => 'automatic' !== $this->options->get( 'learning', 'complete_mode' ),
			),
			$user_id,
			$item_id
		);
	}

	/**
	 * The link that opens a course where the student left off (or at the start).
	 *
	 * @param int $user_id   User.
	 * @param int $course_id Course.
	 */
	public function resume_url( int $user_id, int $course_id ): string {
		$enrollment = $this->enrollments->find( $user_id, $course_id );
		$summary    = $this->progress->summary( null !== $enrollment && $enrollment->grants_access() ? $enrollment : null, $course_id );
		foreach ( $summary['items'] as $row ) {
			if ( $row['id'] === $summary['next'] ) {
				return $row['url'];
			}
		}
		return (string) get_permalink( $course_id );
	}
}
