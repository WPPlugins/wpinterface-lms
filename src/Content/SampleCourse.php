<?php
/**
 * The sample course.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Content;

use PublicLMS\Content\Questions\QuestionRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Plan A1 and A4: one small, complete course that shows every part of the LMS (a free preview,
 * lessons, a quiz with three kinds of question, an assignment), so a new site has something to
 * look at and copy. Created once; asking again returns the same course.
 */
final class SampleCourse {

	public const META = '_publms_sample';

	/**
	 * Constructor.
	 *
	 * @param CourseRepository   $courses    Courses.
	 * @param Curriculum         $curriculum Curriculum.
	 * @param QuestionRepository $questions  Questions.
	 */
	public function __construct(
		private readonly CourseRepository $courses,
		private readonly Curriculum $curriculum,
		private readonly QuestionRepository $questions
	) {
	}

	/**
	 * The sample course's id, or 0 when there is none.
	 */
	public function existing(): int {
		$ids = get_posts(
			array(
				'post_type'      => PostTypes::COURSE,
				'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
				'meta_key'       => self::META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One lookup.
				'posts_per_page' => 1,
				'fields'         => 'ids',
			)
		);
		return (int) ( $ids[0] ?? 0 );
	}

	/**
	 * Create the sample course (published), or return the existing one.
	 *
	 * @return int|\WP_Error Course id.
	 */
	public function create() {
		$existing = $this->existing();
		if ( $existing > 0 ) {
			return $existing;
		}
		$course = $this->courses->create(
			array(
				'title'    => __( 'Getting started with online learning', 'wpinterface-lms' ),
				'status'   => 'publish',
				'excerpt'  => __( 'A short sample course: two lessons, a quiz and an assignment. Edit it, copy it, or delete it when you are ready.', 'wpinterface-lms' ),
				'content'  => '<!-- wp:paragraph --><p>' . esc_html__( 'This course shows what students see: a free preview lesson, lessons that unlock when they enroll, a quiz they can retake, and an assignment you grade.', 'wpinterface-lms' ) . '</p><!-- /wp:paragraph -->',
				'settings' => array(
					'duration_minutes' => 30,
					'certificate'      => true,
					'outcomes'         => implode( "\n", array( __( 'Find your way around a course', 'wpinterface-lms' ), __( 'Take a quiz and see your result', 'wpinterface-lms' ), __( 'Submit work for feedback', 'wpinterface-lms' ), __( 'Earn a certificate', 'wpinterface-lms' ) ) ),
					'requirements'     => __( 'Nothing but curiosity.', 'wpinterface-lms' ),
					'audience'         => __( 'Anyone trying this site for the first time.', 'wpinterface-lms' ),
				),
			)
		);
		if ( is_wp_error( $course ) ) {
			return $course;
		}
		update_post_meta( $course->id, self::META, 1 );
		$paragraph = static fn( string $text ): string => '<!-- wp:paragraph --><p>' . esc_html( $text ) . '</p><!-- /wp:paragraph -->';

		$start = $this->curriculum->create_section( $course->id, __( 'Start here', 'wpinterface-lms' ) );
		$next  = $this->curriculum->create_section( $course->id, __( 'Show what you learned', 'wpinterface-lms' ) );
		if ( is_wp_error( $start ) || is_wp_error( $next ) ) {
			return is_wp_error( $start ) ? $start : $next;
		}
		$this->curriculum->create_item(
			$course->id,
			$start,
			ItemType::Lesson,
			__( 'Welcome', 'wpinterface-lms' ),
			null,
			array(
				'preview'  => true,
				'content'  => $paragraph( __( 'Welcome! This lesson is a free preview: anyone can read it. The outline beside it shows every lesson, and the line fills in as you finish them.', 'wpinterface-lms' ) ),
				'settings' => array( 'duration_minutes' => 5 ),
			)
		);
		$this->curriculum->create_item(
			$course->id,
			$start,
			ItemType::Lesson,
			__( 'How lessons work', 'wpinterface-lms' ),
			null,
			array(
				'content'  => $paragraph( __( 'Lessons are written in the block editor, so they can hold text, images, video and anything else blocks can show. When you finish one, mark it complete and the next one opens.', 'wpinterface-lms' ) ),
				'settings' => array( 'duration_minutes' => 10 ),
			)
		);
		$quiz = $this->curriculum->create_item(
			$course->id,
			$next,
			ItemType::Quiz,
			__( 'Quick check', 'wpinterface-lms' ),
			null,
			array(
				'content'  => $paragraph( __( 'Three questions about this course. You need 70% to pass, and you can try again.', 'wpinterface-lms' ) ),
				'settings' => array( 'passing_grade' => 70 ),
			)
		);
		if ( is_int( $quiz ) ) {
			$this->questions->create(
				$quiz,
				array(
					'type'   => 'true_false',
					'title'  => __( 'Anyone can open a free preview lesson.', 'wpinterface-lms' ),
					'answer' => array( 'correct' => true ),
				)
			);
			$this->questions->create(
				$quiz,
				array(
					'type'    => 'single_choice',
					'title'   => __( 'What opens the next lesson?', 'wpinterface-lms' ),
					'options' => array(
						'choices' => array(
							array(
								'id'   => 'a',
								'text' => __( 'Marking this one complete', 'wpinterface-lms' ),
							),
							array(
								'id'   => 'b',
								'text' => __( 'Waiting a day', 'wpinterface-lms' ),
							),
						),
					),
					'answer'  => array( 'correct' => 'a' ),
				)
			);
			$this->questions->create(
				$quiz,
				array(
					'type'    => 'multiple_choice',
					'title'   => __( 'Which of these can a lesson contain?', 'wpinterface-lms' ),
					'options' => array(
						'choices' => array(
							array(
								'id'   => 'a',
								'text' => __( 'Video', 'wpinterface-lms' ),
							),
							array(
								'id'   => 'b',
								'text' => __( 'Images', 'wpinterface-lms' ),
							),
							array(
								'id'   => 'c',
								'text' => __( 'Nothing but plain text', 'wpinterface-lms' ),
							),
						),
					),
					'answer'  => array( 'correct' => array( 'a', 'b' ) ),
				)
			);
		}//end if
		$this->curriculum->create_item(
			$course->id,
			$next,
			ItemType::Assignment,
			__( 'Introduce yourself', 'wpinterface-lms' ),
			null,
			array(
				'content'  => $paragraph( __( 'Write a few sentences about what you would like to learn next. Your instructor reads it and replies with feedback.', 'wpinterface-lms' ) ),
				'settings' => array(
					'allow_files'    => false,
					'max_points'     => 10,
					'passing_points' => 5,
				),
			)
		);
		return $course->id;
	}
}
