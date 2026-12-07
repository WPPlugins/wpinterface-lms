<?php
/**
 * What each block shows.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Frontend;

use PublicLMS\Learning\Rules\CourseRules;

use PublicLMS\Content\Meta;
use PublicLMS\Content\PostTypes;
use PublicLMS\Content\Taxonomies;
use PublicLMS\Core\Capabilities;
use PublicLMS\Core\Pages;
use PublicLMS\Core\Settings\Options;
use PublicLMS\Learning\AccessPolicy;
use PublicLMS\Learning\ActivityLog;
use PublicLMS\Learning\Assignments\SubmissionRepository;
use PublicLMS\Learning\Certificates\CertificateService;
use PublicLMS\Learning\Community\ReviewService;
use PublicLMS\Learning\Enrollment;
use PublicLMS\Learning\EnrollmentRepository;
use PublicLMS\Learning\EnrollmentService;
use PublicLMS\Learning\ProgressService;
use PublicLMS\Learning\Quiz\Attempt;
use PublicLMS\Learning\Quiz\AttemptRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Gathers the data a block's template needs. One public entry point, for_block(), so the
 * renderer stays small and each block's data can be filtered in one place.
 */
final class BlockData {

	/**
	 * Query arguments the catalogue reads.
	 */
	public const FILTER_ARGS = array( 'course_search', 'course_category', 'course_level', 'course_rating', 'course_sort', 'course_page', 'course_view' );

	/**
	 * Constructor.
	 *
	 * @param EnrollmentRepository $enrollments  Enrollments.
	 * @param ProgressService      $progress     Progress.
	 * @param AccessPolicy         $access       Access.
	 * @param ReviewService        $reviews      Reviews.
	 * @param CertificateService   $certificates Certificates.
	 * @param SubmissionRepository $submissions  Submissions.
	 * @param AttemptRepository    $attempts     Quiz attempts.
	 * @param ActivityLog          $activity     Activity.
	 * @param LearningArea         $learning     Learning area.
	 * @param Options              $options      Settings.
	 * @param Pages                $pages        The plugin's pages.
	 * @param CourseRules|null     $rules        Course rules (coming soon).
	 */
	public function __construct(
		private readonly EnrollmentRepository $enrollments,
		private readonly ProgressService $progress,
		private readonly AccessPolicy $access,
		private readonly ReviewService $reviews,
		private readonly CertificateService $certificates,
		private readonly SubmissionRepository $submissions,
		private readonly AttemptRepository $attempts,
		private readonly ActivityLog $activity,
		private readonly LearningArea $learning,
		private readonly Options $options,
		private readonly Pages $pages,
		private readonly ?CourseRules $rules = null
	) {
	}

	/**
	 * The template variables of a block, or null to render nothing.
	 *
	 * @param string               $name       Block.
	 * @param array<string, mixed> $attributes Attributes.
	 * @return array<string, mixed>|null
	 */
	public function for_block( string $name, array $attributes ): ?array {
		$method = 'data_' . str_replace( '-', '_', $name );
		$data   = method_exists( $this, $method ) ? $this->{$method}( $attributes ) : array();

		/**
		 * Filter the data a block's template receives. Return null to render nothing.
		 *
		 * @since 0.3.0
		 * @param array<string, mixed>|null $data       Data.
		 * @param string                    $name       Block name without namespace.
		 * @param array<string, mixed>      $attributes Attributes.
		 */
		$data = apply_filters( 'publms_block_data', $data, $name, $attributes );
		return is_array( $data ) ? $data : null;
	}

	// Catalogue.

	/**
	 * Catalogue filters from the URL. Taxonomy archives filter by their own term.
	 *
	 * @return array{search: string, category: list<string>, level: list<string>, tag: list<string>, rating: int, sort: string, page: int, view: string}
	 */
	public static function filters(): array {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only filters.
		$list    = static function ( string $key ): array {
			if ( ! isset( $_GET[ $key ] ) ) {
				return array();
			}
			$raw = map_deep( wp_unslash( $_GET[ $key ] ), 'sanitize_text_field' );
			$raw = is_array( $raw ) ? $raw : explode( ',', (string) $raw );
			return array_values( array_unique( array_filter( array_map( static fn( $v ): string => sanitize_title( (string) $v ), $raw ) ) ) );
		};
		$filters = array(
			'search'   => isset( $_GET['course_search'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['course_search'] ) ) : '',
			'category' => $list( 'course_category' ),
			'level'    => $list( 'course_level' ),
			'tag'      => array(),
			'rating'   => isset( $_GET['course_rating'] ) ? max( 0, min( 4, absint( $_GET['course_rating'] ) ) ) : 0,
			'sort'     => isset( $_GET['course_sort'] ) ? sanitize_key( wp_unslash( (string) $_GET['course_sort'] ) ) : 'date',
			'page'     => isset( $_GET['course_page'] ) ? max( 1, absint( $_GET['course_page'] ) ) : 1,
			'view'     => isset( $_GET['course_view'] ) && 'list' === sanitize_key( wp_unslash( (string) $_GET['course_view'] ) ) ? 'list' : 'grid',
		);
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$term = get_queried_object();
		if ( $term instanceof \WP_Term ) {
			$keys = array(
				Taxonomies::CATEGORY => 'category',
				Taxonomies::LEVEL    => 'level',
				Taxonomies::TAG      => 'tag',
			);
			if ( isset( $keys[ $term->taxonomy ] ) && ! in_array( $term->slug, $filters[ $keys[ $term->taxonomy ] ], true ) ) {
				$filters[ $keys[ $term->taxonomy ] ][] = $term->slug;
			}
		}
		return $filters;
	}

	/**
	 * The catalogue URL for a set of filters (page reset unless given).
	 *
	 * @param array<string, mixed> $filters Filters as from filters().
	 */
	public static function catalog_url( array $filters ): string {
		$base = remove_query_arg( self::FILTER_ARGS, FormHandler::current_url() );
		$base = (string) preg_replace( '#/page/\d+/?#', '/', $base );
		$args = array(
			'course_search'   => (string) ( $filters['search'] ?? '' ),
			'course_category' => array_values( (array) ( $filters['category'] ?? array() ) ),
			'course_level'    => array_values( (array) ( $filters['level'] ?? array() ) ),
			'course_rating'   => (int) ( $filters['rating'] ?? 0 ),
			'course_sort'     => (string) ( $filters['sort'] ?? 'date' ),
			'course_page'     => (int) ( $filters['page'] ?? 1 ),
			'course_view'     => (string) ( $filters['view'] ?? 'grid' ),
		);
		// Leave out defaults and the archive's own term, so URLs stay short.
		$term = get_queried_object();
		if ( $term instanceof \WP_Term ) {
			foreach ( array( 'course_category', 'course_level' ) as $key ) {
				$args[ $key ] = array_values( array_diff( $args[ $key ], array( $term->slug ) ) );
			}
		}
		$defaults = array(
			'course_search' => '',
			'course_rating' => 0,
			'course_sort'   => 'date',
			'course_page'   => 1,
			'course_view'   => 'grid',
		);
		foreach ( $args as $key => $value ) {
			if ( array() === $value || ( isset( $defaults[ $key ] ) && $defaults[ $key ] === $value ) ) {
				unset( $args[ $key ] );
			}
		}
		return add_query_arg( array_map( static fn( $v ) => is_array( $v ) ? array_map( 'rawurlencode', $v ) : rawurlencode( (string) $v ), $args ), $base );
	}

	/**
	 * Course grid: a query from the attributes or, inheriting, from the catalogue's filters.
	 *
	 * @param array<string, mixed> $a Attributes.
	 * @return array<string, mixed>
	 */
	private function data_course_grid( array $a ): array {
		$inherit  = (bool) $a['inheritQuery'];
		$filters  = $inherit ? self::filters() : array(
			'search'   => '',
			'category' => array_filter( array_map( 'sanitize_title', explode( ',', (string) $a['category'] ) ) ),
			'level'    => array_filter( array_map( 'sanitize_title', explode( ',', (string) $a['level'] ) ) ),
			'tag'      => array(),
			'rating'   => 0,
			'sort'     => (string) $a['orderby'],
			'page'     => 1,
			'view'     => 'grid',
		);
		$per_page = $a['perPage'] > 0 ? (int) $a['perPage'] : (int) $this->options->get( 'general', 'courses_per_page' );
		$args     = array(
			'post_type'      => PostTypes::COURSE,
			'post_status'    => 'publish',
			'posts_per_page' => max( 1, min( 100, $per_page ) ),
			'paged'          => $filters['page'],
			's'              => $filters['search'],
		);
		$tax      = array();
		foreach ( array(
			Taxonomies::CATEGORY => 'category',
			Taxonomies::LEVEL    => 'level',
			Taxonomies::TAG      => 'tag',
		) as $taxonomy => $key ) {
			if ( array() !== $filters[ $key ] ) {
				$tax[] = array(
					'taxonomy' => $taxonomy,
					'field'    => 'slug',
					'terms'    => $filters[ $key ],
				);
			}
		}
		if ( array() !== $tax ) {
			$args['tax_query'] = $tax; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Catalogue filters.
		}
		$meta = array();
		if ( $filters['rating'] > 0 ) {
			$meta['rating'] = array(
				'key'     => ReviewService::AVERAGE_META,
				'value'   => $filters['rating'],
				'compare' => '>=',
				'type'    => 'DECIMAL(10,2)',
			);
		}
		$args += self::order( $filters['sort'], $meta );

		/**
		 * Filter the course grid's query.
		 *
		 * @since 0.3.0
		 * @param array<string, mixed> $args       WP_Query arguments.
		 * @param array<string, mixed> $attributes Block attributes.
		 */
		$query = new \WP_Query( (array) apply_filters( 'publms_course_grid_query', $args, $a ) );
		update_post_thumbnail_cache( $query );
		$mine  = $this->mine();
		$cards = array();
		foreach ( $query->posts as $post ) {
			$id      = (int) ( $post instanceof \WP_Post ? $post->ID : $post );
			$cards[] = $this->card( $id, $mine[ $id ] ?? null );
		}
		return array(
			'cards'   => $cards,
			'total'   => (int) $query->found_posts,
			'pages'   => (int) $query->max_num_pages,
			'page'    => (int) $filters['page'],
			'filters' => $filters,
			'toolbar' => $inherit && (bool) $a['toolbar'],
			'chips'   => $inherit ? $this->chips( $filters ) : array(),
			'sorts'   => self::sorts(),
		);
	}

	/**
	 * The sort options.
	 *
	 * @return array<string, string>
	 */
	public static function sorts(): array {
		return array(
			'date'    => __( 'Newest', 'wpinterface-lms' ),
			'popular' => __( 'Most students', 'wpinterface-lms' ),
			'rating'  => __( 'Highest rated', 'wpinterface-lms' ),
			'title'   => __( 'Title, A to Z', 'wpinterface-lms' ),
		);
	}

	/**
	 * The active filters, each with the URL that removes it.
	 *
	 * @param array<string, mixed> $filters Filters.
	 * @return list<array{label: string, url: string}>
	 */
	private function chips( array $filters ): array {
		$chips = array();
		$term  = get_queried_object();
		$own   = $term instanceof \WP_Term ? $term->slug : '';
		if ( '' !== $filters['search'] ) {
			$chips[] = array(
				/* translators: %s: search words. */
				'label' => sprintf( __( 'Search: %s', 'wpinterface-lms' ), $filters['search'] ),
				'url'   => self::catalog_url( array( 'search' => '' ) + $filters ),
			);
		}
		foreach ( array(
			'category' => Taxonomies::CATEGORY,
			'level'    => Taxonomies::LEVEL,
		) as $key => $taxonomy ) {
			foreach ( $filters[ $key ] as $slug ) {
				if ( $slug === $own ) {
					continue;
				}
				$found   = get_term_by( 'slug', $slug, $taxonomy );
				$chips[] = array(
					'label' => $found instanceof \WP_Term ? $found->name : $slug,
					'url'   => self::catalog_url( array( $key => array_values( array_diff( $filters[ $key ], array( $slug ) ) ) ) + $filters ),
				);
			}
		}
		if ( $filters['rating'] > 0 ) {
			$chips[] = array(
				/* translators: %s: number of stars. */
				'label' => sprintf( __( '%s stars and up', 'wpinterface-lms' ), number_format_i18n( $filters['rating'] ) ),
				'url'   => self::catalog_url( array( 'rating' => 0 ) + $filters ),
			);
		}
		return $chips;
	}

	/**
	 * Query arguments for a sort, merged with other meta conditions.
	 *
	 * @param string               $sort date, title, popular or rating.
	 * @param array<string, mixed> $meta Other meta conditions (all must hold).
	 * @return array<string, mixed>
	 */
	private static function order( string $sort, array $meta ): array {
		$key = match ( $sort ) {
			'rating' => ReviewService::AVERAGE_META,
			'popular' => EnrollmentService::STUDENTS_META,
			default => '',
		};
		$out = array();
		if ( '' !== $key ) {
			// Keep courses without the number yet: they sort last.
			$meta['order']  = array(
				'relation' => 'OR',
				'sort'     => array(
					'key'  => $key,
					'type' => 'DECIMAL(10,2)',
				),
				array(
					'key'     => $key,
					'compare' => 'NOT EXISTS',
				),
			);
			$out['orderby'] = array(
				'sort' => 'DESC',
				'date' => 'DESC',
			);
		} elseif ( 'title' === $sort ) {
			$out['orderby'] = 'title';
			$out['order']   = 'ASC';
		} else {
			$out['orderby'] = 'date';
			$out['order']   = 'DESC';
		}//end if
		if ( array() !== $meta ) {
			$out['meta_query'] = array( 'relation' => 'AND' ) + $meta; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Sorting and filtering the catalogue.
		}
		return $out;
	}

	/**
	 * The filter panel.
	 *
	 * @param array<string, mixed> $a Attributes.
	 * @return array<string, mixed>
	 */
	private function data_course_filters( array $a ): array {
		unset( $a );
		$term    = get_queried_object();
		$lock    = $term instanceof \WP_Term ? $term->taxonomy : '';
		$get     = static fn( string $taxonomy ): array => $lock === $taxonomy ? array() : array_values(
			array_filter(
				(array) get_terms(
					array(
						'taxonomy'   => $taxonomy,
						'hide_empty' => true,
						'orderby'    => 'name',
					)
				),
				static fn( $t ): bool => $t instanceof \WP_Term
			)
		);
		$filters = self::filters();
		return array(
			'action'     => remove_query_arg( self::FILTER_ARGS, FormHandler::current_url() ),
			'filters'    => $filters,
			'categories' => $get( Taxonomies::CATEGORY ),
			'levels'     => $get( Taxonomies::LEVEL ),
			'clear'      => self::catalog_url( array( 'view' => $filters['view'] ) ),
			'active'     => '' !== $filters['search'] || array() !== $filters['category'] || array() !== $filters['level'] || $filters['rating'] > 0,
		);
	}

	/**
	 * One course card.
	 *
	 * @param int             $course_id  Course.
	 * @param Enrollment|null $enrollment The viewer's enrollment.
	 * @return array<string, mixed>
	 */
	public function card( int $course_id, ?Enrollment $enrollment = null ): array {
		$levels   = get_the_terms( $course_id, Taxonomies::LEVEL );
		$cats     = get_the_terms( $course_id, Taxonomies::CATEGORY );
		$author   = (int) get_post_field( 'post_author', $course_id );
		$settings = Meta::settings( $course_id );
		$active   = null !== $enrollment && $enrollment->grants_access();
		return array(
			'id'         => $course_id,
			'title'      => get_the_title( $course_id ),
			'url'        => (string) get_permalink( $course_id ),
			'excerpt'    => wp_trim_words( (string) get_post_field( 'post_excerpt', $course_id ), 24 ),
			'image'      => (string) get_the_post_thumbnail(
				$course_id,
				'medium_large',
				array(
					'loading' => 'lazy',
					'alt'     => '',
				)
			),
			'level'      => is_array( $levels ) && isset( $levels[0] ) ? $levels[0]->name : '',
			'category'   => is_array( $cats ) && isset( $cats[0] ) ? $cats[0]->name : '',
			'author'     => (string) get_the_author_meta( 'display_name', $author ),
			'avatar'     => (string) get_avatar_url( $author, array( 'size' => 48 ) ),
			'rating'     => $this->reviews->summary( $course_id ),
			'counts'     => $this->counts( $course_id ),
			'students'   => (int) get_post_meta( $course_id, EnrollmentService::STUDENTS_META, true ),
			'free'       => 'free' === ( $settings['enrollment_mode'] ?? 'free' ),
			'soon'       => null !== $this->rules && null !== $this->rules->coming_soon( $course_id ),
			/** This filter is documented in data_enroll_button(). */
			'price'      => 'free' === ( $settings['enrollment_mode'] ?? 'free' ) ? '' : (string) apply_filters( 'publms_course_price', '', $course_id ),
			'enrollment' => $enrollment,
			'resume'     => $active ? $this->learning->resume_url( $enrollment->user_id, $course_id ) : '',
		);
	}

	/**
	 * The viewer's enrollments by course.
	 *
	 * @return array<int, Enrollment>
	 */
	private function mine(): array {
		$user = get_current_user_id();
		$mine = array();
		if ( $user > 0 ) {
			foreach ( $this->enrollments->for_user( $user ) as $enrollment ) {
				$mine[ $enrollment->course_id ] = $enrollment;
			}
		}
		return $mine;
	}

	// The course page.

	/**
	 * The course page's hero: what it is, who teaches it, how it is rated, and its picture or video.
	 *
	 * @param array<string, mixed> $a Attributes.
	 * @return array<string, mixed>
	 */
	private function data_course_hero( array $a ): array {
		$course   = (int) $a['courseId'];
		$settings = Meta::settings( $course );
		$cats     = get_the_terms( $course, Taxonomies::CATEGORY );
		$levels   = get_the_terms( $course, Taxonomies::LEVEL );
		$author   = (int) get_post_field( 'post_author', $course );
		$video    = '' !== (string) $settings['intro_video'] ? View::embed( (string) $settings['intro_video'] ) : '';
		return array(
			'course_id'  => $course,
			'title'      => get_the_title( $course ),
			'excerpt'    => (string) get_post_field( 'post_excerpt', $course ),
			'categories' => is_array( $cats ) ? $cats : array(),
			'level'      => is_array( $levels ) && isset( $levels[0] ) ? $levels[0]->name : '',
			'rating'     => $this->reviews->summary( $course ),
			'students'   => (int) get_post_meta( $course, EnrollmentService::STUDENTS_META, true ),
			'counts'     => $this->counts( $course ),
			'updated'    => (string) get_the_modified_date( '', $course ),
			'author'     => (string) get_the_author_meta( 'display_name', $author ),
			'avatar'     => (string) get_avatar_url( $author, array( 'size' => 64 ) ),
			'profile'    => self::profile_url( $author ),
			'media'      => '' !== $video ? $video : (string) get_the_post_thumbnail( $course, 'large', array( 'alt' => '' ) ),
			'is_video'   => '' !== $video,
		);
	}

	/**
	 * What students will learn, what they need, and who the course is for.
	 *
	 * @param array<string, mixed> $a Attributes.
	 * @return array<string, mixed>|null
	 */
	private function data_course_outcomes( array $a ): ?array {
		$settings = Meta::settings( (int) $a['courseId'] );
		$lines    = static fn( string $text ): array => array_values( array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', $text ) ?: array() ) ) );
		$data     = array(
			'outcomes'     => $lines( (string) $settings['outcomes'] ),
			'requirements' => $lines( (string) $settings['requirements'] ),
			'audience'     => $lines( (string) $settings['audience'] ),
		);
		return array() === array_merge( ...array_values( $data ) ) ? null : $data;
	}

	/**
	 * Questions and answers about the course (plan B14), or null when it has none.
	 *
	 * @param array<string, mixed> $a Attributes.
	 * @return array<string, mixed>|null
	 */
	private function data_course_faq( array $a ): ?array {
		$pairs = (array) ( Meta::settings( (int) $a['courseId'] )['faq'] ?? array() );
		return array() === $pairs ? null : array( 'pairs' => $pairs );
	}

	/**
	 * The enroll card: what the viewer can do next, and what the course includes.
	 *
	 * @param array<string, mixed> $a Attributes.
	 * @return array<string, mixed>
	 */
	private function data_enroll_button( array $a ): array {
		$course     = (int) $a['courseId'];
		$user       = get_current_user_id();
		$enrollment = $this->enrollments->find( $user, $course );
		$settings   = Meta::settings( $course );
		$active     = null !== $enrollment && $enrollment->grants_access();
		$summary    = $this->progress->summary( $active ? $enrollment : null, $course );
		$state      = 'enroll';
		if ( $this->access->is_staff( $user, $course ) && ! $active ) {
			$state = 'staff';
		} elseif ( null !== $enrollment && Enrollment::COMPLETED === $enrollment->status ) {
			$state = 'completed';
		} elseif ( $active ) {
			$state = 'learning';
		} elseif ( $user <= 0 && 'free' === $settings['enrollment_mode'] ) {
			$state = 'login';
		} elseif ( 'free' !== $settings['enrollment_mode'] ) {
			$state = (string) $settings['enrollment_mode'];
		} elseif ( $settings['max_students'] > 0 && $this->enrollments->count_active( $course ) >= $settings['max_students'] ) {
			$state = 'full';
		}

		/**
		 * Filter the enroll button's state. Checkout turns "paid" into "buy" (through
		 * publms_block_data); store bridges turn "store" into a buy button through
		 * publms_enroll_button_html.
		 *
		 * @since 0.3.0
		 * @param string $state     enroll, login, learning, completed, staff, full, manual, closed, paid or store.
		 * @param int    $course_id Course.
		 * @param int    $user_id   User.
		 */
		$state       = (string) apply_filters( 'publms_enroll_button_state', $state, $course, $user );
		$certificate = 'completed' === $state ? $this->certificates->for_enrollment( $user, $course ) : null;
		$next_title  = '';
		foreach ( $summary['items'] as $row ) {
			if ( $row['id'] === $summary['next'] ) {
				$next_title = $row['title'];
			}
		}

		/**
		 * Filter the price shown on the enroll card ('' for none). Store bridges set it.
		 *
		 * @since 0.3.0
		 * @param string $price     Price, as text.
		 * @param int    $course_id Course.
		 */
		$price  = (string) apply_filters( 'publms_course_price', 'free' === $settings['enrollment_mode'] ? __( 'Free', 'wpinterface-lms' ) : '', $course );
		$levels = get_the_terms( $course, Taxonomies::LEVEL );
		return array(
			'course_id'    => $course,
			'state'        => $state,
			'price'        => $price,
			'enrollment'   => $enrollment,
			'summary'      => $summary,
			'next_title'   => $next_title,
			'resume'       => self::item_url( $summary ),
			'login'        => wp_login_url( (string) get_permalink( $course ) ),
			'register'     => get_option( 'users_can_register' ) ? wp_registration_url() : '',
			'certificate'  => null === $certificate ? '' : $certificate['url'],
			'allow_retake' => (bool) $this->options->get( 'learning', 'allow_retake' ),
			'includes'     => (bool) $a['includes'],
			'counts'       => $this->counts( $course ),
			'level'        => is_array( $levels ) && isset( $levels[0] ) ? $levels[0]->name : '',
			'gives_cert'   => ! empty( $settings['certificate'] ),
			'seats_left'   => $settings['max_students'] > 0 ? max( 0, (int) $settings['max_students'] - $this->enrollments->count_active( $course ) ) : null,
			// Staff who write or co-teach this course, as opposed to those who manage every course.
			'teaches'      => 'staff' === $state && self::teaches( $user, $course ),
		);
	}

	/**
	 * Whether a user wrote a course or (Pro) co-teaches it.
	 *
	 * @param int $user_id   User.
	 * @param int $course_id Course.
	 */
	private static function teaches( int $user_id, int $course_id ): bool {
		if ( $user_id <= 0 ) {
			return false;
		}
		if ( (int) get_post_field( 'post_author', $course_id ) === $user_id ) {
			return true;
		}
		// Documented in StaffScope::courses(): Pro adds the courses the user co-teaches.
		$taught = (array) apply_filters( 'publms_staff_courses', array(), $user_id );
		return in_array( $course_id, array_map( 'intval', $taught ), true );
	}

	/**
	 * Curriculum with what the viewer may open.
	 *
	 * @param array<string, mixed> $a Attributes.
	 * @return array<string, mixed>|null
	 */
	private function data_course_curriculum( array $a ): ?array {
		$course = (int) $a['courseId'];
		$first  = $this->progress->required_items( $course )[0]['id'] ?? 0;
		if ( $first <= 0 ) {
			return null;
		}
		$context  = $this->learning->context( get_current_user_id(), $first );
		$enrolled = null !== $context['enrollment'] && $context['enrollment']->grants_access();
		$sections = $context['sections'];
		foreach ( $sections as &$section ) {
			$section['done'] = 0;
			foreach ( $section['items'] as &$item ) {
				// Drip and prerequisites lock items one by one (ADR 0002).
				$item['open'] = ! ( $item['locked'] ?? ! ( $enrolled || (bool) $context['is_staff'] || $item['preview'] ) );
				$item['url']  = $item['open'] ? $item['url'] : '';
				if ( 'completed' === $item['status'] ) {
					++$section['done'];
				}
			}
			unset( $item );
		}
		unset( $section );
		return array(
			'sections' => $sections,
			'enrolled' => $enrolled,
			'summary'  => $context['summary'],
			'minutes'  => $this->counts( $course )['minutes'],
		);
	}

	/**
	 * Progress of the viewer, or nothing for people not enrolled.
	 *
	 * @param array<string, mixed> $a Attributes.
	 * @return array<string, mixed>|null
	 */
	private function data_course_progress( array $a ): ?array {
		$enrollment = $this->enrollments->find( get_current_user_id(), (int) $a['courseId'] );
		if ( null === $enrollment || ! $enrollment->grants_access() ) {
			return null;
		}
		return array(
			'summary'    => $this->progress->summary( $enrollment, (int) $a['courseId'] ),
			'enrollment' => $enrollment,
		);
	}

	/**
	 * Facts about the course.
	 *
	 * @param array<string, mixed> $a Attributes.
	 * @return array<string, mixed>
	 */
	private function data_course_meta( array $a ): array {
		$course = (int) $a['courseId'];
		$levels = get_the_terms( $course, Taxonomies::LEVEL );
		return array(
			'counts'   => $this->counts( $course ),
			'level'    => is_array( $levels ) && isset( $levels[0] ) ? $levels[0]->name : '',
			'rating'   => $this->reviews->summary( $course ),
			'students' => $this->enrollments->count_active( $course ),
			'updated'  => (string) get_the_modified_date( '', $course ),
		);
	}

	/**
	 * The course's instructors.
	 *
	 * @param array<string, mixed> $a Attributes.
	 * @return array<string, mixed>|null
	 */
	private function data_course_instructors( array $a ): ?array {
		$author = (int) get_post_field( 'post_author', (int) $a['courseId'] );

		/**
		 * Filter a course's instructors (Pro adds co-instructors).
		 *
		 * @since 0.3.0
		 * @param list<int> $user_ids  Users.
		 * @param int       $course_id Course.
		 */
		$ids    = (array) apply_filters( 'publms_course_instructors', array( $author ), (int) $a['courseId'] );
		$people = array();
		foreach ( array_unique( array_map( 'intval', $ids ) ) as $id ) {
			$user = get_userdata( $id );
			if ( false === $user ) {
				continue;
			}
			$courses  = (int) count_user_posts( $id, PostTypes::COURSE, true );
			$people[] = array(
				'name'    => $user->display_name,
				'bio'     => (string) get_user_meta( $id, 'description', true ),
				'avatar'  => (string) get_avatar_url( $id, array( 'size' => 160 ) ),
				'courses' => $courses,
				'profile' => self::profile_url( $id ),
			);
		}
		return array() === $people ? null : array( 'people' => $people );
	}

	/**
	 * Reviews and the form for enrolled students.
	 *
	 * @param array<string, mixed> $a Attributes.
	 * @return array<string, mixed>|null
	 */
	private function data_course_reviews( array $a ): ?array {
		$course     = (int) $a['courseId'];
		$user       = get_current_user_id();
		$enrollment = $this->enrollments->find( $user, $course );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Pagination.
		$page     = isset( $_GET['reviews_page'] ) ? max( 1, absint( $_GET['reviews_page'] ) ) : 1;
		$per_page = max( 1, min( 50, (int) $a['perPage'] ) );
		$list     = $this->reviews->list( $course, $page, $per_page );
		$can_post = null !== $enrollment && in_array( $enrollment->status, array( Enrollment::ACTIVE, Enrollment::COMPLETED ), true ) && null === $this->reviews->find_by_user( $user, $course );
		$summary  = $this->reviews->summary( $course );
		if ( 0 === (int) $summary['count'] && ! $can_post ) {
			return null;
		}
		return array(
			'course_id' => $course,
			'summary'   => $summary,
			'items'     => $list['items'],
			'total'     => $list['total'],
			'page'      => $page,
			'pages'     => (int) ceil( $list['total'] / $per_page ),
			'can_post'  => $can_post,
		);
	}

	// Dashboards.

	/**
	 * The student's area: overview, courses, certificates and quiz results.
	 *
	 * @param array<string, mixed> $a Attributes.
	 * @return array<string, mixed>
	 */
	private function data_student_dashboard( array $a ): array {
		unset( $a );
		$user = get_current_user_id();
		if ( $user <= 0 ) {
			return array(
				'user'    => null,
				'login'   => $this->data_login( array() ),
				'courses' => (string) get_post_type_archive_link( PostTypes::COURSE ),
			);
		}
		$active    = array();
		$completed = array();
		foreach ( $this->enrollments->for_user( $user, array( Enrollment::ACTIVE, Enrollment::COMPLETED ) ) as $enrollment ) {
			if ( 'publish' !== get_post_status( $enrollment->course_id ) ) {
				continue;
			}
			$card = $this->card( $enrollment->course_id, $enrollment );
			if ( Enrollment::COMPLETED === $enrollment->status ) {
				$completed[] = $card;
			} else {
				$active[] = $card;
			}
		}
		$activity = $this->activity->recent( $user, 12 );

		// "Continue learning" is the course touched most recently, else the newest enrollment.
		$continue = $active[0] ?? null;
		foreach ( $activity as $row ) {
			foreach ( $active as $card ) {
				if ( $card['id'] === $row['course_id'] ) {
					$continue = $card;
					break 2;
				}
			}
		}
		if ( null !== $continue ) {
			$summary             = $this->progress->summary( $continue['enrollment'], $continue['id'] );
			$continue['summary'] = $summary;
			$continue['next']    = '';
			foreach ( $summary['items'] as $row ) {
				if ( $row['id'] === $summary['next'] ) {
					$continue['next']      = $row['title'];
					$continue['next_type'] = $row['type'];
				}
			}
		}
		$attempts = $this->attempts->recent_for_user( $user, 20 );
		$passed   = count( array_filter( $attempts, static fn( Attempt $x ): bool => $x->passed ) );
		$graded   = array_filter( $attempts, static fn( Attempt $x ): bool => Attempt::GRADED === $x->status );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Navigation only.
		$section = isset( $_GET['section'] ) ? sanitize_key( wp_unslash( (string) $_GET['section'] ) ) : 'overview';
		return array(
			'user'         => wp_get_current_user(),
			// The template falls back to the overview for a section it does not have.
			'section'      => '' !== $section ? $section : 'overview',
			'base'         => remove_query_arg( array( 'section', 'publms_msg', 'publms_type', 'publms_sig' ), FormHandler::current_url() ),
			'active'       => $active,
			'completed'    => $completed,
			'continue'     => $continue,
			'certificates' => $this->certificates->for_user( $user ),
			'attempts'     => $attempts,
			'stats'        => array(
				'active'    => count( $active ),
				'completed' => count( $completed ),
				'passed'    => $passed,
				'average'   => array() === $graded ? null : round( array_sum( array_map( static fn( Attempt $x ): float => $x->percent(), $graded ) ) / count( $graded ) ),
			),
			'activity'     => $activity,
			'courses_url'  => (string) get_post_type_archive_link( PostTypes::COURSE ),
			'profile_url'  => (string) get_edit_profile_url( $user ),
			'logout_url'   => wp_logout_url( home_url( '/' ) ),
			'is_teacher'   => user_can( $user, 'edit_publms_courses' ),
			'teach_url'    => $this->pages->url( Pages::INSTRUCTOR ),
			'profile'      => $this->profile_settings( $user ),
		);
	}

	/**
	 * The instructor's area: overview, courses and the grading queue.
	 *
	 * @param array<string, mixed> $a Attributes.
	 * @return array<string, mixed>
	 */
	private function data_instructor_dashboard( array $a ): array {
		unset( $a );
		$user = get_current_user_id();
		if ( $user <= 0 || ! current_user_can( 'edit_publms_courses' ) ) {
			return array( 'allowed' => false );
		}
		// The courses the instructor manages: theirs, and (Pro) those they co-teach.
		$managed  = \PublicLMS\Learning\StaffScope::courses( $user );
		$query    = new \WP_Query(
			array(
				'post_type'      => PostTypes::COURSE,
				'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'post__in'       => null === $managed ? array() : ( array() === $managed ? array( 0 ) : $managed ),
				'posts_per_page' => 100,
				'no_found_rows'  => true,
				'fields'         => 'ids',
			)
		);
		$ids      = array_map( 'intval', $query->posts );
		$courses  = array();
		$students = 0;
		$ratings  = array();
		foreach ( $ids as $id ) {
			$count     = $this->enrollments->count_active( $id );
			$rating    = $this->reviews->summary( $id );
			$students += $count;
			if ( $rating['count'] > 0 ) {
				$ratings[] = (float) $rating['average'];
			}
			$courses[] = array(
				'id'       => $id,
				'title'    => get_the_title( $id ),
				'status'   => (string) get_post_status( $id ),
				'url'      => (string) get_permalink( $id ),
				'edit'     => \PublicLMS\Admin\BuilderPage::url( $id ),
				'image'    => (string) get_the_post_thumbnail_url( $id, 'thumbnail' ),
				'students' => $count,
				'rating'   => $rating,
				'counts'   => $this->counts( $id ),
			);
		}
		$ungraded = array();
		foreach ( array() === $ids ? array() : $this->submissions->ungraded( $ids, 20 ) as $submission ) {
			$person     = get_userdata( $submission->user_id );
			$ungraded[] = array(
				'student'    => false === $person ? '' : $person->display_name,
				'assignment' => get_the_title( $submission->assignment_id ),
				'course'     => get_the_title( $submission->course_id ),
				'date'       => $submission->submitted_at,
			);
		}
		$pending = array();
		foreach ( array() === $ids ? array() : $this->attempts->pending( $ids, 20 ) as $attempt ) {
			$person    = get_userdata( $attempt->user_id );
			$pending[] = array(
				'student' => false === $person ? '' : $person->display_name,
				'quiz'    => get_the_title( $attempt->quiz_id ),
				'course'  => get_the_title( $attempt->course_id ),
				'date'    => (string) $attempt->submitted_at,
			);
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Navigation only.
		$section = isset( $_GET['section'] ) ? sanitize_key( wp_unslash( (string) $_GET['section'] ) ) : 'overview';
		$section = '' !== $section ? $section : 'overview';
		$scope   = \PublicLMS\Learning\StaffScope::courses( $user );
		$queries = View::service( \PublicLMS\Learning\StaffQueries::class );
		$extra   = array();
		if ( 'students' === $section && null !== $queries ) {
			$extra['students'] = array();
			foreach ( $queries->students( $scope, '', 0, 1, 50 )['items'] as $row ) {
				$person              = get_userdata( $row['user_id'] );
				$extra['students'][] = $row + array(
					'name'  => false === $person ? '' : $person->display_name,
					'email' => false === $person ? '' : $person->user_email,
				);
			}
		}
		if ( 'grading' === $section ) {
			$extra['work'] = array();
			foreach ( $this->submissions->ungraded( null === $scope ? array() : ( array() === $scope ? array( 0 ) : $scope ), 25 ) as $submission ) {
				$person  = get_userdata( $submission->user_id );
				$service = View::service( \PublicLMS\Learning\Assignments\SubmissionService::class );
				$files   = array();
				foreach ( $submission->attachments as $index => $file ) {
					$files[] = array(
						'name' => (string) $file['name'],
						'url'  => null === $service ? '' : $service->file_url( $submission, (int) $index, $user ),
					);
				}
				$extra['work'][] = array(
					'submission' => $submission,
					'student'    => false === $person ? '' : $person->display_name,
					'assignment' => get_the_title( $submission->assignment_id ),
					'course'     => get_the_title( $submission->course_id ),
					'max'        => (int) ( Meta::settings( $submission->assignment_id )['max_points'] ?? 100 ),
					'files'      => $files,
				);
			}
			$extra['quizzes_url'] = add_query_arg( 'kind', 'attempt', \PublicLMS\Admin\Menu::url( 'publms-grading' ) );
		}//end if
		if ( 'questions' === $section ) {
			$qa                 = View::service( \PublicLMS\Learning\Community\QuestionService::class );
			$extra['questions'] = array();
			$args               = array(
				'type'    => \PublicLMS\Learning\Community\CommentTypes::QUESTION,
				'status'  => 'approve',
				'number'  => 30,
				'fields'  => 'ids',
				'orderby' => 'comment_date_gmt',
				'order'   => 'DESC',
			);
			if ( null !== $scope ) {
				$args['post__in'] = array() === $scope ? array( 0 ) : $scope;
			}
			foreach ( (array) get_comments( $args ) as $id ) {
				$question = null === $qa ? null : $qa->get( (int) $id );
				if ( null !== $question ) {
					$extra['questions'][] = $question + array(
						'course'    => get_the_title( (int) $question['course_id'] ),
						'item_name' => $question['item'] > 0 ? get_the_title( (int) $question['item'] ) : '',
					);
				}
			}
			// Open questions first.
			usort( $extra['questions'], static fn( array $a, array $b ): int => (int) $a['resolved'] <=> (int) $b['resolved'] );
		}//end if
		if ( 'reviews' === $section ) {
			$extra['reviews'] = array();
			$args             = array(
				'type'    => \PublicLMS\Learning\Community\CommentTypes::REVIEW,
				'status'  => 'all',
				'number'  => 30,
				'fields'  => 'ids',
				'orderby' => 'comment_date_gmt',
				'order'   => 'DESC',
			);
			if ( null !== $scope ) {
				$args['post__in'] = array() === $scope ? array( 0 ) : $scope;
			}
			foreach ( (array) get_comments( $args ) as $id ) {
				$review = $this->reviews->get( (int) $id );
				if ( null !== $review ) {
					$extra['reviews'][] = $review + array( 'course_title' => get_the_title( (int) $review['course'] ) );
				}
			}
		}
		return array(
			'allowed'   => true,
			'user'      => wp_get_current_user(),
			'section'   => $section,
			'base'      => remove_query_arg( array( 'section', 'publms_msg', 'publms_type', 'publms_sig' ), FormHandler::current_url() ),
			'courses'   => $courses,
			'ungraded'  => $ungraded,
			'pending'   => $pending,
			'stats'     => array(
				'courses'   => count( $courses ),
				'published' => count( array_filter( $courses, static fn( array $c ): bool => 'publish' === $c['status'] ) ),
				'students'  => $students,
				'rating'    => array() === $ratings ? null : round( array_sum( $ratings ) / count( $ratings ), 1 ),
				'waiting'   => count( $ungraded ) + count( $pending ),
				'questions' => self::open_questions( $scope ),
			),
			'admin_url' => \PublicLMS\Admin\Menu::url( \PublicLMS\Admin\Menu::SLUG ),
			'new_url'   => admin_url( 'post-new.php?post_type=' . PostTypes::COURSE ),
			'learn_url' => $this->pages->url( Pages::DASHBOARD ),
			'can_grade' => current_user_can( Capabilities::GRADE ),
		) + $extra;
	}

	/**
	 * Students' questions not marked answered yet, in the courses a member of staff manages.
	 *
	 * @param list<int>|null $scope Courses (null: every course).
	 */
	private static function open_questions( ?array $scope ): int {
		if ( array() === $scope ) {
			return 0;
		}
		$args = array(
			'type'       => \PublicLMS\Learning\Community\CommentTypes::QUESTION,
			'status'     => 'approve',
			'count'      => true,
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- A count for the dashboard's menu, on the plugin's own comment type.
			'meta_query' => array(
				'relation' => 'OR',
				array(
					'key'     => \PublicLMS\Learning\Community\QuestionService::RESOLVED_META,
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'   => \PublicLMS\Learning\Community\QuestionService::RESOLVED_META,
					'value' => '0',
				),
			),
		);
		if ( null !== $scope ) {
			$args['post__in'] = $scope;
		}
		return (int) get_comments( $args );
	}

	/**
	 * Certificate verification, and the printable certificate.
	 *
	 * @param array<string, mixed> $a Attributes.
	 * @return array<string, mixed>
	 */
	private function data_certificate_verify( array $a ): array {
		unset( $a );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A public lookup.
		$code        = isset( $_GET['code'] ) ? strtoupper( sanitize_text_field( wp_unslash( (string) $_GET['code'] ) ) ) : '';
		$certificate = '' === $code ? null : $this->certificates->find( $code );
		return array(
			'code'        => $code,
			'certificate' => $certificate,
			'action'      => $this->pages->url( Pages::VERIFY ),
			'is_owner'    => null !== $certificate && get_current_user_id() === (int) $certificate['user_id'],
		);
	}

	/**
	 * Login form, or a short greeting when logged in.
	 *
	 * @param array<string, mixed> $a Attributes.
	 * @return array<string, mixed>
	 */
	private function data_login( array $a ): array {
		unset( $a );
		return array(
			'user'      => is_user_logged_in() ? wp_get_current_user() : null,
			'redirect'  => FormHandler::current_url(),
			'register'  => get_option( 'users_can_register' ) ? wp_registration_url() : '',
			'dashboard' => $this->pages->url( Pages::DASHBOARD ),
		);
	}

	/**
	 * A public profile: the person, the courses they teach, and (if they chose) what they finished.
	 *
	 * @param array<string, mixed> $a Attributes.
	 * @return array<string, mixed>|null
	 */
	private function data_profile( array $a ): ?array {
		$profiles = View::service( \PublicLMS\People\Profiles::class );
		if ( null === $profiles ) {
			return null;
		}
		$user = (int) $a['userId'] > 0 ? get_userdata( (int) $a['userId'] ) : $profiles->current();
		if ( ! $user instanceof \WP_User || ! $profiles->is_public( (int) $user->ID ) ) {
			return null;
		}
		$id      = (int) $user->ID;
		$teaches = user_can( $id, Capabilities::TEACH );
		$courses = array();
		$ratings = array();
		$taught  = 0;
		if ( $teaches ) {
			$ids  = get_posts(
				array(
					'post_type'      => PostTypes::COURSE,
					'post_status'    => 'publish',
					'author'         => $id,
					'posts_per_page' => 24,
					'fields'         => 'ids',
				)
			);
			$mine = $this->mine();
			foreach ( array_map( 'intval', $ids ) as $course ) {
				$card      = $this->card( $course, $mine[ $course ] ?? null );
				$courses[] = $card;
				$taught   += (int) $card['students'];
				if ( $card['rating']['count'] > 0 ) {
					$ratings[] = (float) $card['rating']['average'];
				}
			}
		}
		$learner      = (bool) get_user_meta( $id, \PublicLMS\People\Profiles::PUBLIC_META, true );
		$completed    = array();
		$certificates = array();
		if ( $learner ) {
			foreach ( $this->enrollments->for_user( $id, array( Enrollment::COMPLETED ) ) as $enrollment ) {
				if ( 'publish' === get_post_status( $enrollment->course_id ) ) {
					$completed[] = $this->card( $enrollment->course_id );
				}
			}
			$certificates = $this->certificates->for_user( $id );
		}
		return array(
			'user'         => $user,
			'avatar'       => (string) get_avatar_url( $id, array( 'size' => 192 ) ),
			'bio'          => (string) get_user_meta( $id, 'description', true ),
			'website'      => (string) $user->user_url,
			'teaches'      => $teaches,
			'courses'      => $courses,
			'stats'        => array(
				'courses'  => count( $courses ),
				'students' => $taught,
				'rating'   => array() === $ratings ? null : round( array_sum( $ratings ) / count( $ratings ), 1 ),
			),
			'completed'    => $completed,
			'certificates' => $certificates,
			'since'        => (string) wp_date( (string) get_option( 'date_format' ), (int) strtotime( $user->user_registered . ' UTC' ) ),
		);
	}

	/**
	 * What the student's profile section shows.
	 *
	 * @param int $user_id User.
	 * @return array<string, mixed>
	 */
	private function profile_settings( int $user_id ): array {
		$profiles    = View::service( \PublicLMS\People\Profiles::class );
		$instructors = View::service( \PublicLMS\People\InstructorService::class );
		return array(
			'bio'        => (string) get_user_meta( $user_id, 'description', true ),
			'public'     => (bool) get_user_meta( $user_id, \PublicLMS\People\Profiles::PUBLIC_META, true ),
			'enabled'    => null !== $profiles && $profiles->enabled(),
			'url'        => self::profile_url( $user_id ),
			'can_apply'  => null !== $instructors && $instructors->open(),
			'instructor' => null === $instructors ? '' : $instructors->status( $user_id ),
			'emails'     => array(
				'announcement' => ! \PublicLMS\Learning\Emails\EmailTemplates::opted_out( $user_id, 'announcement' ),
				'qa'           => ! \PublicLMS\Learning\Emails\EmailTemplates::opted_out( $user_id, 'qa' ),
				'reminder'     => ! \PublicLMS\Learning\Emails\EmailTemplates::opted_out( $user_id, 'reminder' ),
				'unlocked'     => ! \PublicLMS\Learning\Emails\EmailTemplates::opted_out( $user_id, 'unlocked' ),
			),
		);
	}

	/**
	 * A user's public profile address, or ''.
	 *
	 * @param int $user_id User.
	 */
	public static function profile_url( int $user_id ): string {
		$profiles = View::service( \PublicLMS\People\Profiles::class );
		return null === $profiles ? '' : $profiles->url( $user_id );
	}

	/**
	 * Item counts and total length of a course.
	 *
	 * @param int $course_id Course.
	 * @return array{lessons: int, quizzes: int, assignments: int, items: int, minutes: int}
	 */
	public function counts( int $course_id ): array {
		$counts = array(
			'lessons'     => 0,
			'quizzes'     => 0,
			'assignments' => 0,
			'items'       => 0,
			'minutes'     => (int) ( Meta::settings( $course_id )['duration_minutes'] ?? 0 ),
		);
		foreach ( $this->progress->required_items( $course_id ) as $item ) {
			$key = match ( $item['type'] ) {
				'quiz' => 'quizzes',
				'assignment' => 'assignments',
				default => 'lessons',
			};
			++$counts[ $key ];
			++$counts['items'];
		}
		return $counts;
	}

	/**
	 * The link to the next item of a progress summary, from the stored curriculum.
	 *
	 * @param array{next: int, items: list<array{id: int, url: string}>} $summary Summary.
	 */
	private static function item_url( array $summary ): string {
		foreach ( $summary['items'] as $row ) {
			if ( $row['id'] === $summary['next'] ) {
				return $row['url'];
			}
		}
		return $summary['next'] > 0 ? (string) get_permalink( $summary['next'] ) : '';
	}
}
