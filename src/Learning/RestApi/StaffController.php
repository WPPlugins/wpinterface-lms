<?php
/**
 * Routes behind the staff screens.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Learning\RestApi;

use PublicLMS\Commerce\Orders\OrderRepository;
use PublicLMS\Content\Meta;
use PublicLMS\Core\Install\Schema;
use PublicLMS\Core\Capabilities;
use PublicLMS\Learning\Community\CommentTypes;
use PublicLMS\Learning\Community\QuestionService;
use PublicLMS\Learning\Community\ReviewService;
use PublicLMS\Learning\Enrollment;
use PublicLMS\Learning\EnrollmentRepository;
use PublicLMS\Learning\ProgressService;
use PublicLMS\Learning\Quiz\AttemptRepository;
use PublicLMS\Learning\Quiz\AttemptService;
use PublicLMS\Learning\StaffQueries;
use PublicLMS\Learning\StaffScope;
use PublicLMS\RestApi\RestController;

defined( 'ABSPATH' ) || exit;

/**
 * The data of LMS → Students, Enrollments, Grading, Q&A and Reviews (plan A2). Every route is
 * limited to the courses the viewer manages (StaffScope): instructors see their own courses,
 * managers and administrators see all.
 *
 * - GET /students, GET /students/{id}
 * - GET /staff/enrollments
 * - GET /grading, GET /grading/attempts/{id} (grading itself: POST /attempts/{id}/grade and
 *   POST /submissions/{id}/grade)
 * - GET /staff/questions, POST /questions/{id}/trash
 * - GET /staff/reviews, POST /reviews/{id}/moderate
 */
final class StaffController extends RestController {

	/**
	 * Constructor.
	 *
	 * @param StaffQueries         $queries          Staff queries.
	 * @param EnrollmentRepository $enrollments      Enrollments.
	 * @param ProgressService      $progress         Progress.
	 * @param AttemptService       $attempts         Attempts.
	 * @param AttemptRepository    $attempt_store    Attempt storage.
	 * @param QuestionService      $questions        Q&A.
	 * @param ReviewService        $reviews          Reviews.
	 */
	public function __construct(
		private readonly StaffQueries $queries,
		private readonly EnrollmentRepository $enrollments,
		private readonly ProgressService $progress,
		private readonly AttemptService $attempts,
		private readonly AttemptRepository $attempt_store,
		private readonly QuestionService $questions,
		private readonly ReviewService $reviews
	) {
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		$staff  = array( $this, 'is_staff' );
		$course = array(
			'type'    => 'integer',
			'default' => 0,
		);
		register_rest_route(
			self::NAMESPACE,
			'/students',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'students' ),
				'permission_callback' => $staff,
				'args'                => self::pagination_args() + array(
					'search' => array(
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'default'           => '',
					),
					'course' => $course,
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/students/(?P<id>\d+)',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'student' ),
				'permission_callback' => $staff,
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/staff/enrollments',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'enrollments' ),
				'permission_callback' => $staff,
				'args'                => self::pagination_args() + array(
					'course' => $course,
					'user'   => $course,
					'status' => array(
						'type'    => 'string',
						'default' => '',
						'enum'    => array( '', Enrollment::ACTIVE, Enrollment::COMPLETED, Enrollment::EXPIRED, Enrollment::CANCELLED ),
					),
					'search' => array(
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'default'           => '',
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/grading',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'grading' ),
				'permission_callback' => $staff,
				'args'                => self::pagination_args() + array(
					'course' => $course,
					'kind'   => array(
						'type'    => 'string',
						'default' => '',
						'enum'    => array( '', 'submission', 'attempt' ),
					),
					'graded' => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/grading/attempts/(?P<id>\d+)',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'attempt' ),
				'permission_callback' => $staff,
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/staff/questions',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'questions' ),
				'permission_callback' => $staff,
				'args'                => self::pagination_args() + array(
					'course' => $course,
					'status' => array(
						'type'    => 'string',
						'default' => 'open',
						'enum'    => array( 'open', 'answered', 'all' ),
					),
					'search' => array(
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'default'           => '',
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/questions/(?P<id>\d+)/trash',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'trash_question' ),
				'permission_callback' => $staff,
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/staff/reviews',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'reviews' ),
				'permission_callback' => $staff,
				'args'                => self::pagination_args() + array(
					'course' => $course,
					'status' => array(
						'type'    => 'string',
						'default' => 'all',
						'enum'    => array( 'all', 'approve', 'hold', 'spam' ),
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/reviews/(?P<id>\d+)/moderate',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'moderate' ),
				'permission_callback' => $staff,
				'args'                => array(
					'action' => array(
						'type'     => 'string',
						'required' => true,
						'enum'     => array( 'approve', 'hold', 'spam', 'trash' ),
					),
				),
			)
		);
	}

	/**
	 * Whether the current user teaches, grades or manages.
	 *
	 * @return bool|\WP_Error
	 */
	public function is_staff() {
		$user = get_current_user_id();
		$ok   = $user > 0 && ( current_user_can( Capabilities::MANAGE_COURSES ) || current_user_can( Capabilities::TEACH ) || current_user_can( Capabilities::GRADE ) || current_user_can( Capabilities::ENROLL_OTHERS ) );
		return $ok ? true : self::forbidden();
	}

	/**
	 * The viewer's scope.
	 *
	 * @return list<int>|null
	 */
	private function scope(): ?array {
		return StaffScope::courses( get_current_user_id() );
	}

	/**
	 * A course filter, refused when outside the scope.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return int|\WP_Error
	 */
	private function course_filter( \WP_REST_Request $request ) {
		$course = (int) $request['course'];
		if ( $course > 0 && ! StaffScope::manages( get_current_user_id(), $course ) ) {
			return self::forbidden();
		}
		return $course;
	}

	/**
	 * GET /students.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function students( \WP_REST_Request $request ) {
		$course = $this->course_filter( $request );
		if ( is_wp_error( $course ) ) {
			return $course;
		}
		$per_page = (int) $request['per_page'];
		$result   = $this->queries->students( $this->scope(), (string) $request['search'], $course, (int) $request['page'], $per_page );
		$items    = array();
		cache_users( array_map( static fn( array $row ): int => (int) $row['user_id'], $result['items'] ) );
		foreach ( $result['items'] as $row ) {
			$items[] = $row + self::person( $row['user_id'] );
		}
		return self::private_collection( $items, $result['total'], $per_page );
	}

	/**
	 * GET /students/{id}: one student's courses and recent work, within the scope.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function student( \WP_REST_Request $request ) {
		$user_id = (int) $request['id'];
		$scope   = $this->scope();
		$courses = array();
		foreach ( $this->enrollments->for_user( $user_id ) as $enrollment ) {
			if ( null !== $scope && ! in_array( $enrollment->course_id, $scope, true ) ) {
				continue;
			}
			$summary   = $this->progress->summary( $enrollment, $enrollment->course_id );
			$courses[] = $enrollment->to_array() + array(
				'title' => get_the_title( $enrollment->course_id ),
				'done'  => $summary['done'],
				'total' => $summary['total'],
			);
		}
		if ( array() === $courses ) {
			return self::not_found( __( 'Student not found.', 'wpinterface-lms' ) );
		}
		$attempts = array();
		foreach ( $this->attempt_store->recent_for_user( $user_id, 20 ) as $attempt ) {
			if ( null === $scope || in_array( $attempt->course_id, $scope, true ) ) {
				$attempts[] = $attempt->to_array() + array( 'quiz' => get_the_title( $attempt->quiz_id ) );
			}
		}
		return self::private_response(
			self::person( $user_id ) + array(
				'id'       => $user_id,
				'courses'  => $courses,
				'attempts' => $attempts,
				'timeline' => self::timeline( $user_id, $scope ),
			)
		);
	}

	/**
	 * A student's newest events in the courses the viewer manages, with their orders for people
	 * who see sales (adoption plan I9). Read from the activity log and orders: nothing new stored.
	 *
	 * @param int            $user_id Student.
	 * @param list<int>|null $scope   Courses the viewer manages (null: all).
	 * @return list<array{date: string, type: string, course: string, item: string, detail: string}>
	 */
	private static function timeline( int $user_id, ?array $scope ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT type, course_id, item_id, data, created_at FROM %i WHERE user_id = %d AND course_id > 0 ORDER BY id DESC LIMIT 200', Schema::table( 'activity' ), $user_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table; one student.
		$out  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$course = (int) $row['course_id'];
			if ( null !== $scope && ! in_array( $course, $scope, true ) ) {
				continue;
			}
			$data   = json_decode( (string) ( $row['data'] ?? '' ), true );
			$data   = is_array( $data ) ? $data : array();
			$detail = isset( $data['percent'] ) ? number_format_i18n( (float) $data['percent'], 0 ) . '%' : '';
			$out[]  = array(
				'date'   => (string) $row['created_at'],
				'type'   => (string) $row['type'],
				'course' => get_the_title( $course ),
				'item'   => (int) $row['item_id'] > 0 ? get_the_title( (int) $row['item_id'] ) : '',
				'detail' => $detail,
			);
			if ( count( $out ) >= 60 ) {
				break;
			}
		}
		if ( current_user_can( Capabilities::VIEW_REPORTS ) ) {
			foreach ( ( new OrderRepository() )->for_user( $user_id, 20 ) as $order ) {
				$out[] = array(
					'date'   => (string) ( $order->paid_at ?? $order->created_at ),
					'type'   => 'order_' . str_replace( '-', '_', $order->status ),
					'course' => '',
					'item'   => '#' . $order->number(),
					'detail' => '',
				);
			}
			usort( $out, static fn( array $a, array $b ): int => strcmp( $b['date'], $a['date'] ) );
		}
		return $out;
	}

	/**
	 * GET /staff/enrollments.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function enrollments( \WP_REST_Request $request ) {
		$course = $this->course_filter( $request );
		if ( is_wp_error( $course ) ) {
			return $course;
		}
		$per_page = (int) $request['per_page'];
		$result   = $this->queries->enrollments( $this->scope(), $course, (string) $request['status'], (int) $request['user'], (string) $request['search'], (int) $request['page'], $per_page );
		$items    = array();
		cache_users( array_map( static fn( $enrollment ): int => (int) $enrollment->user_id, $result['items'] ) );
		_prime_post_caches( array_map( static fn( $enrollment ): int => (int) $enrollment->course_id, $result['items'] ), false, false );
		foreach ( $result['items'] as $enrollment ) {
			$items[] = $enrollment->to_array() + self::person( $enrollment->user_id ) + array( 'course' => get_the_title( $enrollment->course_id ) );
		}
		return self::private_collection( $items, $result['total'], $per_page );
	}

	/**
	 * GET /grading: work waiting for a grade (or graded work), oldest first.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function grading( \WP_REST_Request $request ) {
		$course = $this->course_filter( $request );
		if ( is_wp_error( $course ) ) {
			return $course;
		}
		$per_page = (int) $request['per_page'];
		$result   = $this->queries->grading( $this->scope(), $course, (string) $request['kind'], (bool) $request['graded'], (int) $request['page'], $per_page );
		$items    = array();
		cache_users( array_map( static fn( array $row ): int => (int) $row['user_id'], $result['items'] ) );
		// Items' settings are read for submissions' points, so their meta comes too.
		_prime_post_caches( array_map( 'intval', array_merge( array_column( $result['items'], 'item_id' ), array_column( $result['items'], 'course_id' ) ) ), false, true );
		foreach ( $result['items'] as $row ) {
			$max     = 'submission' === $row['kind'] ? (float) ( Meta::settings( $row['item_id'] )['max_points'] ?? 100 ) : null;
			$items[] = $row + self::person( $row['user_id'] ) + array(
				'key'    => $row['kind'] . '-' . $row['id'],
				'item'   => get_the_title( $row['item_id'] ),
				'course' => get_the_title( $row['course_id'] ),
				'max'    => $max,
			);
		}
		return self::private_collection( $items, $result['total'], $per_page );
	}

	/**
	 * GET /grading/attempts/{id}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function attempt( \WP_REST_Request $request ) {
		$attempt = $this->attempt_store->get( (int) $request['id'] );
		if ( null === $attempt || ! $this->attempts->may_grade( get_current_user_id(), $attempt->course_id ) ) {
			return self::not_found( __( 'Attempt not found.', 'wpinterface-lms' ) );
		}
		return self::private_response( $this->attempts->grading_view( $attempt ) );
	}

	/**
	 * GET /staff/questions.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function questions( \WP_REST_Request $request ) {
		$course = $this->course_filter( $request );
		if ( is_wp_error( $course ) ) {
			return $course;
		}
		$args = $this->comment_args( CommentTypes::QUESTION, $course, 'approve' );
		if ( null === $args ) {
			return self::private_collection( array(), 0, (int) $request['per_page'] );
		}
		if ( '' !== (string) $request['search'] ) {
			$args['search'] = sanitize_text_field( (string) $request['search'] );
		}
		$status = (string) $request['status'];
		if ( 'all' !== $status ) {
			$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- One flag per question.
				'open' === $status
					? array(
						'relation' => 'OR',
						array(
							'key'     => QuestionService::RESOLVED_META,
							'compare' => 'NOT EXISTS',
						),
						array(
							'key'   => QuestionService::RESOLVED_META,
							'value' => '0',
						),
					)
					: array(
						'key'   => QuestionService::RESOLVED_META,
						'value' => '1',
					),
			);
		}
		[ $ids, $total ] = $this->page_of_comments( $args, $request );
		$items           = array();
		foreach ( $ids as $id ) {
			$question = $this->questions->get( $id );
			if ( null !== $question ) {
				$items[] = $question + array(
					'course'    => get_the_title( $question['course_id'] ),
					'item_name' => $question['item'] > 0 ? get_the_title( $question['item'] ) : '',
					'link'      => $question['item'] > 0 ? (string) get_permalink( $question['item'] ) : (string) get_permalink( $question['course_id'] ),
				);
			}
		}
		return self::private_collection( $items, $total, (int) $request['per_page'] );
	}

	/**
	 * POST /questions/{id}/trash.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function trash_question( \WP_REST_Request $request ) {
		$question = $this->questions->get( (int) $request['id'] );
		if ( null === $question || ! StaffScope::manages( get_current_user_id(), (int) $question['course_id'] ) ) {
			return self::not_found( __( 'Question not found.', 'wpinterface-lms' ) );
		}
		wp_trash_comment( (int) $question['id'] );
		return self::private_response( array( 'trashed' => true ) );
	}

	/**
	 * GET /staff/reviews.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function reviews( \WP_REST_Request $request ) {
		$course = $this->course_filter( $request );
		if ( is_wp_error( $course ) ) {
			return $course;
		}
		$args = $this->comment_args( CommentTypes::REVIEW, $course, (string) $request['status'] );
		if ( null === $args ) {
			return self::private_collection( array(), 0, (int) $request['per_page'] );
		}
		[ $ids, $total ] = $this->page_of_comments( $args, $request );
		$items           = array();
		foreach ( $ids as $id ) {
			$review = $this->reviews->get( $id );
			if ( null !== $review ) {
				$items[] = $review + array( 'course_title' => get_the_title( (int) $review['course'] ) );
			}
		}
		return self::private_collection( $items, $total, (int) $request['per_page'] );
	}

	/**
	 * POST /reviews/{id}/moderate: approve, hold, spam or trash. Managers moderate every
	 * course's reviews; instructors their own.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function moderate( \WP_REST_Request $request ) {
		$review = $this->reviews->get( (int) $request['id'] );
		if ( null === $review || ! StaffScope::manages( get_current_user_id(), (int) $review['course'] ) ) {
			return self::not_found( __( 'Review not found.', 'wpinterface-lms' ) );
		}
		$id     = (int) $review['id'];
		$action = (string) $request['action'];
		match ( $action ) {
			'trash' => wp_trash_comment( $id ),
			'spam' => wp_spam_comment( $id ),
			default => wp_set_comment_status( $id, $action ),
		};
		$this->reviews->recount( (int) $review['course'] );
		return self::private_response( $this->reviews->get( $id ) ?? array( 'id' => $id ) );
	}

	/**
	 * Comment query arguments for one type within the scope, or null when the scope is empty.
	 *
	 * @param string $type   Comment type.
	 * @param int    $course Course filter.
	 * @param string $status all, approve, hold or spam.
	 * @return array<string, mixed>|null
	 */
	private function comment_args( string $type, int $course, string $status ): ?array {
		$scope = $this->scope();
		$args  = array(
			'type'    => $type,
			'status'  => $status,
			'orderby' => 'comment_date_gmt',
			'order'   => 'DESC',
		);
		if ( $course > 0 ) {
			$args['post_id'] = $course;
		} elseif ( null !== $scope ) {
			if ( array() === $scope ) {
				return null;
			}
			$args['post__in'] = $scope;
		}
		return $args;
	}

	/**
	 * One page of comment ids and the total.
	 *
	 * @param array<string, mixed> $args    Query arguments.
	 * @param \WP_REST_Request     $request Request.
	 * @return array{0: list<int>, 1: int}
	 */
	private function page_of_comments( array $args, \WP_REST_Request $request ): array {
		$per_page = (int) $request['per_page'];
		$total    = (int) get_comments( $args + array( 'count' => true ) );
		$ids      = get_comments(
			$args + array(
				'fields' => 'ids',
				'number' => $per_page,
				'offset' => max( 0, ( (int) $request['page'] - 1 ) * $per_page ),
			)
		);
		return array( array_map( 'intval', is_array( $ids ) ? $ids : array() ), $total );
	}

	/**
	 * Name, email and avatar of a user.
	 *
	 * @param int $user_id User.
	 * @return array{name: string, email: string, avatar: string}
	 */
	private static function person( int $user_id ): array {
		$user = get_userdata( $user_id );
		return array(
			'name'   => false === $user ? __( 'Deleted user', 'wpinterface-lms' ) : (string) $user->display_name,
			'email'  => false === $user ? '' : (string) $user->user_email,
			'avatar' => (string) get_avatar_url( $user_id, array( 'size' => 48 ) ),
		);
	}

	/**
	 * A collection that is never cached.
	 *
	 * @param list<mixed> $items    Items.
	 * @param int         $total    Total.
	 * @param int         $per_page Per page.
	 */
	private static function private_collection( array $items, int $total, int $per_page ): \WP_REST_Response {
		$response = self::collection( $items, $total, $per_page );
		$response->header( 'Cache-Control', 'no-store, private' );
		return $response;
	}
}
