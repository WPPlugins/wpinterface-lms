<?php
/**
 * The instructor's area: overview, courses and work waiting for a grade.
 *
 * @package PublicLMS
 * @version 1.0.2
 *
 * @var array<string, mixed> $args BlockData::data_instructor_dashboard().
 */

use PublicLMS\Core\Terms;
use PublicLMS\Frontend\FormHandler;
use PublicLMS\Frontend\Notices;
use PublicLMS\Frontend\View;

defined( 'ABSPATH' ) || exit;

if ( ! $args['allowed'] ) :
	?>
	<div class="publms-empty-state">
		<?php echo wp_kses( View::icon( 'user' ), \PublicLMS\Frontend\Kses::svg() ); ?>
		<p><?php esc_html_e( 'This page is for instructors. Log in with an instructor account to see your courses.', 'wpinterface-lms' ); ?></p>
	</div>
	<?php
	return;
endif;

$publms_sections = array(
	'overview'  => array( __( 'Overview', 'wpinterface-lms' ), 'home', null ),
	'courses'   => array( Terms::label( Terms::COURSE, Terms::PLURAL ), 'book', $args['stats']['courses'] ),
	'students'  => array( Terms::label( Terms::STUDENT, Terms::PLURAL ), 'user', null ),
	'grading'   => array( __( 'Grading', 'wpinterface-lms' ), 'file', $args['stats']['waiting'] ),
	'questions' => array( __( 'Questions', 'wpinterface-lms' ), 'quiz', (int) ( $args['stats']['questions'] ?? 0 ) ),
	'reviews'   => array( __( 'Reviews', 'wpinterface-lms' ), 'award', null ),
);
/**
 * Filter the instructor dashboard's sections: id => array( label, icon, count or null ). A
 * section added here is printed by the publms_instructor_dashboard_section action.
 *
 * @since 0.9.0
 * @param array<string, array{0: string, 1: string, 2: int|null}> $sections Sections.
 * @param array<string, mixed>                                     $args     Dashboard data.
 */
$publms_sections = (array) apply_filters( 'publms_instructor_dashboard_sections', $publms_sections, $args );
$publms_section  = isset( $publms_sections[ $args['section'] ] ) ? (string) $args['section'] : 'overview';
$publms_status   = static fn( string $status ): string => (string) ( get_post_status_object( $status )->label ?? $status );
?>
<div class="publms-app">
	<nav class="publms-app__nav" aria-label="<?php esc_attr_e( 'Teaching', 'wpinterface-lms' ); ?>">
		<details class="publms-app__drawer" open data-publms-collapse>
			<summary class="publms-app__drawer-toggle">
				<?php echo wp_kses( View::icon( 'menu' ), \PublicLMS\Frontend\Kses::svg() ); ?>
				<span><?php echo esc_html( $publms_sections[ $publms_section ][0] ); ?></span>
			</summary>
		<div class="publms-app__me">
			<?php echo get_avatar( $args['user']->ID, 48, '', '', array( 'class' => 'publms-avatar' ) ); ?>
			<div>
				<p class="publms-app__name"><?php echo esc_html( $args['user']->display_name ); ?></p>
				<p class="publms-app__role"><?php echo esc_html( Terms::label( Terms::INSTRUCTOR, Terms::SINGULAR ) ); ?></p>
			</div>
		</div>
		<ul class="publms-app__menu">
			<?php foreach ( $publms_sections as $publms_key => $publms_item ) : ?>
				<li>
					<a href="<?php echo esc_url( 'overview' === $publms_key ? $args['base'] : add_query_arg( 'section', $publms_key, $args['base'] ) ); ?>"<?php echo $publms_section === $publms_key ? ' aria-current="page"' : ''; ?>>
						<?php echo wp_kses( View::icon( $publms_item[1] ), \PublicLMS\Frontend\Kses::svg() ); ?>
						<span><?php echo esc_html( $publms_item[0] ); ?></span>
						<?php if ( null !== $publms_item[2] && $publms_item[2] > 0 ) : ?>
							<span class="publms-app__count"><?php echo esc_html( number_format_i18n( (int) $publms_item[2] ) ); ?></span>
						<?php endif; ?>
					</a>
				</li>
			<?php endforeach; ?>
		</ul>
		<ul class="publms-app__menu publms-app__menu--secondary">
			<li><a href="<?php echo esc_url( $args['new_url'] ); ?>"><?php echo wp_kses( View::icon( 'book' ), \PublicLMS\Frontend\Kses::svg() ); ?><span><?php esc_html_e( 'New course', 'wpinterface-lms' ); ?></span></a></li>
			<li><a href="<?php echo esc_url( $args['admin_url'] ); ?>"><?php echo wp_kses( View::icon( 'grid' ), \PublicLMS\Frontend\Kses::svg() ); ?><span><?php esc_html_e( 'Course manager', 'wpinterface-lms' ); ?></span></a></li>
			<?php if ( '' !== $args['learn_url'] ) : ?>
				<li><a href="<?php echo esc_url( $args['learn_url'] ); ?>"><?php echo wp_kses( View::icon( 'user' ), \PublicLMS\Frontend\Kses::svg() ); ?><span><?php esc_html_e( 'My learning', 'wpinterface-lms' ); ?></span></a></li>
			<?php endif; ?>
		</ul>
		</details>
	</nav>

	<div class="publms-app__main">
		<?php Notices::render(); ?>
		<?php if ( 'overview' === $publms_section ) : ?>
			<h2 class="publms-app__title">
				<?php
				/* translators: %s: the instructor's name. */
				echo esc_html( sprintf( __( 'Hello, %s', 'wpinterface-lms' ), '' !== (string) $args['user']->first_name ? $args['user']->first_name : $args['user']->display_name ) );
				?>
			</h2>
			<ul class="publms-stats">
				<li><span class="publms-stats__value"><?php echo esc_html( number_format_i18n( (int) $args['stats']['published'] ) ); ?></span><span class="publms-stats__label"><?php esc_html_e( 'Published courses', 'wpinterface-lms' ); ?></span></li>
				<li><span class="publms-stats__value"><?php echo esc_html( number_format_i18n( (int) $args['stats']['students'] ) ); ?></span><span class="publms-stats__label"><?php echo esc_html( Terms::label( Terms::STUDENT, Terms::PLURAL ) ); ?></span></li>
				<li><span class="publms-stats__value"><?php echo esc_html( null === $args['stats']['rating'] ? '–' : number_format_i18n( (float) $args['stats']['rating'], 1 ) ); ?></span><span class="publms-stats__label"><?php esc_html_e( 'Average rating', 'wpinterface-lms' ); ?></span></li>
				<li class="<?php echo $args['stats']['waiting'] > 0 ? 'is-attention' : ''; ?>"><span class="publms-stats__value"><?php echo esc_html( number_format_i18n( (int) $args['stats']['waiting'] ) ); ?></span><span class="publms-stats__label"><?php esc_html_e( 'Waiting for a grade', 'wpinterface-lms' ); ?></span></li>
			</ul>
		<?php endif; ?>

		<?php if ( 'overview' === $publms_section || 'courses' === $publms_section ) : ?>
			<?php if ( 'courses' === $publms_section ) : ?>
				<h2 class="publms-app__title"><?php echo esc_html( Terms::label( Terms::COURSE, Terms::PLURAL ) ); ?></h2>
			<?php endif; ?>
			<section class="publms-panel">
				<div class="publms-panel__head">
					<h3><?php esc_html_e( 'Your courses', 'wpinterface-lms' ); ?></h3>
					<a class="publms-button publms-button--small publms-button--primary" href="<?php echo esc_url( $args['new_url'] ); ?>"><?php esc_html_e( 'New course', 'wpinterface-lms' ); ?></a>
				</div>
				<?php if ( array() === $args['courses'] ) : ?>
					<p class="publms-muted"><?php esc_html_e( 'You have no courses yet. Create your first one.', 'wpinterface-lms' ); ?></p>
				<?php else : ?>
					<div class="publms-table-wrap">
						<table class="publms-table">
							<thead>
								<tr>
									<th scope="col"><?php echo esc_html( Terms::label( Terms::COURSE, Terms::SINGULAR ) ); ?></th>
									<th scope="col"><?php esc_html_e( 'Status', 'wpinterface-lms' ); ?></th>
									<th scope="col"><?php esc_html_e( 'Content', 'wpinterface-lms' ); ?></th>
									<th scope="col"><?php echo esc_html( Terms::label( Terms::STUDENT, Terms::PLURAL ) ); ?></th>
									<th scope="col"><?php esc_html_e( 'Rating', 'wpinterface-lms' ); ?></th>
									<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'wpinterface-lms' ); ?></span></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( 'overview' === $publms_section ? array_slice( $args['courses'], 0, 6 ) : $args['courses'] as $publms_course ) : ?>
									<tr>
										<th scope="row">
											<span class="publms-table__course">
												<?php if ( '' !== $publms_course['image'] ) : ?>
													<img src="<?php echo esc_url( $publms_course['image'] ); ?>" alt="" width="48" height="48" loading="lazy">
												<?php endif; ?>
												<a href="<?php echo esc_url( $publms_course['url'] ); ?>"><?php echo esc_html( $publms_course['title'] ); ?></a>
											</span>
										</th>
										<td><span class="publms-pill<?php echo 'publish' === $publms_course['status'] ? ' publms-pill--ok' : ''; ?>"><?php echo esc_html( $publms_status( $publms_course['status'] ) ); ?></span></td>
										<td>
											<?php
											/* translators: %s: number of items. */
											echo esc_html( sprintf( _n( '%s item', '%s items', (int) $publms_course['counts']['items'], 'wpinterface-lms' ), number_format_i18n( (int) $publms_course['counts']['items'] ) ) );
											?>
										</td>
										<td><?php echo esc_html( number_format_i18n( (int) $publms_course['students'] ) ); ?></td>
										<td>
										<?php
										if ( $publms_course['rating']['count'] > 0 ) :
											?>
											<?php echo wp_kses( View::stars( (float) $publms_course['rating']['average'], (int) $publms_course['rating']['count'] ), \PublicLMS\Frontend\Kses::html() ); ?>
											<?php
else :
	?>
											<span class="publms-muted"><?php esc_html_e( 'No reviews yet', 'wpinterface-lms' ); ?></span><?php endif; ?></td>
										<td><a class="publms-button publms-button--small" href="<?php echo esc_url( $publms_course['edit'] ); ?>"><?php esc_html_e( 'Edit', 'wpinterface-lms' ); ?></a></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				<?php endif; ?>
			</section>
		<?php endif; ?>

		<?php if ( 'overview' === $publms_section && $args['stats']['waiting'] > 0 ) : ?>
			<section class="publms-panel">
				<div class="publms-panel__head">
					<h3><?php esc_html_e( 'Waiting for a grade', 'wpinterface-lms' ); ?></h3>
					<a href="<?php echo esc_url( add_query_arg( 'section', 'grading', $args['base'] ) ); ?>"><?php esc_html_e( 'Grade now', 'wpinterface-lms' ); ?></a>
				</div>
				<ul class="publms-rows">
					<?php foreach ( array_merge( $args['ungraded'], $args['pending'] ) as $publms_row ) : ?>
						<li class="publms-row">
							<span class="publms-row__icon"><?php echo wp_kses( View::icon( isset( $publms_row['quiz'] ) ? 'quiz' : 'file' ), \PublicLMS\Frontend\Kses::svg() ); ?></span>
							<span class="publms-row__title">
								<?php echo esc_html( $publms_row['student'] ); ?>
								<span class="publms-muted">
									<?php
									/* translators: 1: assignment or quiz, 2: course. */
									echo esc_html( sprintf( __( '%1$s in %2$s', 'wpinterface-lms' ), $publms_row['assignment'] ?? $publms_row['quiz'], $publms_row['course'] ) );
									?>
								</span>
							</span>
							<span class="publms-muted"><?php echo esc_html( View::date( $publms_row['date'] ) ); ?></span>
						</li>
					<?php endforeach; ?>
				</ul>
			</section>
		<?php endif; ?>

		<?php if ( 'students' === $publms_section ) : ?>
			<h2 class="publms-app__title"><?php echo esc_html( Terms::label( Terms::STUDENT, Terms::PLURAL ) ); ?></h2>
			<?php if ( array() === $args['students'] ) : ?>
				<div class="publms-empty-state"><?php echo wp_kses( View::icon( 'user' ), \PublicLMS\Frontend\Kses::svg() ); ?><p><?php esc_html_e( 'No one has enrolled in your courses yet.', 'wpinterface-lms' ); ?></p></div>
			<?php else : ?>
				<div class="publms-table-wrap">
					<table class="publms-table">
						<thead><tr>
							<th scope="col"><?php echo esc_html( Terms::label( Terms::STUDENT, Terms::SINGULAR ) ); ?></th>
							<th scope="col"><?php echo esc_html( Terms::label( Terms::COURSE, Terms::PLURAL ) ); ?></th>
							<th scope="col"><?php esc_html_e( 'Completed', 'wpinterface-lms' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Average progress', 'wpinterface-lms' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Last enrolled', 'wpinterface-lms' ); ?></th>
						</tr></thead>
						<tbody>
							<?php foreach ( $args['students'] as $publms_row ) : ?>
								<tr>
									<th scope="row"><?php echo esc_html( $publms_row['name'] ); ?> <span class="publms-muted"><?php echo esc_html( $publms_row['email'] ); ?></span></th>
									<td><?php echo esc_html( number_format_i18n( (int) $publms_row['courses'] ) ); ?></td>
									<td><?php echo esc_html( number_format_i18n( (int) $publms_row['completed'] ) ); ?></td>
									<td><?php echo wp_kses( View::ring( (int) $publms_row['progress'], 44 ), \PublicLMS\Frontend\Kses::html() ); ?></td>
									<td><?php echo esc_html( View::date( $publms_row['last_enrolled'] ) ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>
		<?php endif; ?>

		<?php if ( 'grading' === $publms_section ) : ?>
			<h2 class="publms-app__title"><?php esc_html_e( 'Grading', 'wpinterface-lms' ); ?></h2>
			<?php if ( array() === $args['work'] ) : ?>
				<div class="publms-empty-state"><?php echo wp_kses( View::icon( 'check' ), \PublicLMS\Frontend\Kses::svg() ); ?><p><?php esc_html_e( 'No assignments are waiting. New submissions appear here.', 'wpinterface-lms' ); ?></p></div>
			<?php endif; ?>
			<?php foreach ( $args['work'] as $publms_work ) : ?>
				<?php $publms_sub = $publms_work['submission']; ?>
				<article class="publms-panel publms-grade">
					<header class="publms-panel__head">
						<h3>
							<?php
							/* translators: 1: student, 2: assignment. */
							echo esc_html( sprintf( __( '%1$s: %2$s', 'wpinterface-lms' ), $publms_work['student'], $publms_work['assignment'] ) );
							?>
						</h3>
						<span class="publms-muted"><?php echo esc_html( $publms_work['course'] . ', ' . View::date( $publms_sub->submitted_at ) ); ?></span>
					</header>
					<?php if ( '' !== $publms_sub->content ) : ?>
						<div class="publms-grade__answer"><?php echo wp_kses_post( wpautop( esc_html( $publms_sub->content ) ) ); ?></div>
					<?php endif; ?>
					<?php if ( array() !== $publms_work['files'] ) : ?>
						<ul class="publms-submission__files">
							<?php foreach ( $publms_work['files'] as $publms_file ) : ?>
								<li><a href="<?php echo esc_url( $publms_file['url'] ); ?>"><?php echo wp_kses( View::icon( 'file' ), \PublicLMS\Frontend\Kses::svg() ); ?><?php echo esc_html( $publms_file['name'] ); ?></a></li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
					<form method="post" action="<?php echo esc_url( FormHandler::action_url() ); ?>" class="publms-grade__form">
						<?php echo wp_kses( FormHandler::fields( 'publms_grade' ), \PublicLMS\Frontend\Kses::form() ); ?>
						<input type="hidden" name="submission_id" value="<?php echo esc_attr( (string) $publms_sub->id ); ?>">
						<label class="publms-field publms-grade__points">
							<span class="publms-field__label">
								<?php
								/* translators: %s: maximum points. */
								echo esc_html( sprintf( __( 'Points (out of %s)', 'wpinterface-lms' ), number_format_i18n( (int) $publms_work['max'] ) ) );
								?>
							</span>
							<input type="number" class="publms-input" name="grade" min="0" max="<?php echo esc_attr( (string) $publms_work['max'] ); ?>" step="0.5" required>
						</label>
						<label class="publms-field">
							<span class="publms-field__label"><?php esc_html_e( 'Feedback for the student', 'wpinterface-lms' ); ?></span>
							<textarea class="publms-input" name="feedback" rows="3"></textarea>
						</label>
						<button type="submit" class="publms-button publms-button--primary"><?php esc_html_e( 'Save grade', 'wpinterface-lms' ); ?></button>
					</form>
				</article>
			<?php endforeach; ?>
			<?php if ( array() !== $args['pending'] ) : ?>
				<p class="publms-muted">
					<?php esc_html_e( 'Quizzes with written answers are graded answer by answer.', 'wpinterface-lms' ); ?>
					<a href="<?php echo esc_url( $args['quizzes_url'] ); ?>"><?php esc_html_e( 'Open quiz grading', 'wpinterface-lms' ); ?></a>
				</p>
			<?php endif; ?>
		<?php endif; ?>

		<?php if ( 'questions' === $publms_section ) : ?>
			<h2 class="publms-app__title"><?php esc_html_e( 'Questions from students', 'wpinterface-lms' ); ?></h2>
			<?php if ( array() === $args['questions'] ) : ?>
				<div class="publms-empty-state"><?php echo wp_kses( View::icon( 'quiz' ), \PublicLMS\Frontend\Kses::svg() ); ?><p><?php esc_html_e( 'No questions yet.', 'wpinterface-lms' ); ?></p></div>
			<?php endif; ?>
			<?php foreach ( $args['questions'] as $publms_q ) : ?>
				<article class="publms-panel publms-qa<?php echo $publms_q['resolved'] ? ' is-resolved' : ''; ?>">
					<header class="publms-panel__head">
						<h3><?php echo esc_html( $publms_q['author'] ); ?> <span class="publms-muted"><?php echo esc_html( '' !== $publms_q['item_name'] ? $publms_q['item_name'] . ', ' . $publms_q['course'] : $publms_q['course'] ); ?></span></h3>
						<?php if ( $publms_q['resolved'] ) : ?>
							<span class="publms-pill publms-pill--ok"><?php esc_html_e( 'Answered', 'wpinterface-lms' ); ?></span>
						<?php endif; ?>
					</header>
					<div><?php echo wp_kses_post( wpautop( $publms_q['text'] ) ); ?></div>
					<?php foreach ( (array) ( $publms_q['answers'] ?? array() ) as $publms_a ) : ?>
						<div class="publms-qa__answer<?php echo $publms_a['staff'] ? ' is-staff' : ''; ?>">
							<strong><?php echo esc_html( $publms_a['author'] ); ?></strong>
							<?php echo wp_kses_post( wpautop( $publms_a['text'] ) ); ?>
						</div>
					<?php endforeach; ?>
					<form method="post" action="<?php echo esc_url( FormHandler::action_url() ); ?>" class="publms-qa__reply">
						<?php echo wp_kses( FormHandler::fields( 'publms_answer' ), \PublicLMS\Frontend\Kses::form() ); ?>
						<input type="hidden" name="question_id" value="<?php echo esc_attr( (string) $publms_q['id'] ); ?>">
						<label class="publms-field">
							<span class="screen-reader-text"><?php esc_html_e( 'Your answer', 'wpinterface-lms' ); ?></span>
							<textarea class="publms-input" name="text" rows="2" required placeholder="<?php esc_attr_e( 'Write an answer', 'wpinterface-lms' ); ?>"></textarea>
						</label>
						<button type="submit" class="publms-button publms-button--primary publms-button--small"><?php esc_html_e( 'Answer', 'wpinterface-lms' ); ?></button>
					</form>
					<form method="post" action="<?php echo esc_url( FormHandler::action_url() ); ?>" class="publms-inline-form">
						<?php echo wp_kses( FormHandler::fields( 'publms_resolve' ), \PublicLMS\Frontend\Kses::form() ); ?>
						<input type="hidden" name="question_id" value="<?php echo esc_attr( (string) $publms_q['id'] ); ?>">
						<?php if ( ! $publms_q['resolved'] ) : ?>
							<input type="hidden" name="resolved" value="1">
						<?php endif; ?>
						<button type="submit" class="publms-button publms-button--quiet publms-button--small"><?php echo $publms_q['resolved'] ? esc_html__( 'Open again', 'wpinterface-lms' ) : esc_html__( 'Mark answered', 'wpinterface-lms' ); ?></button>
					</form>
				</article>
			<?php endforeach; ?>
		<?php endif; ?>

		<?php if ( 'reviews' === $publms_section ) : ?>
			<h2 class="publms-app__title"><?php esc_html_e( 'Reviews', 'wpinterface-lms' ); ?></h2>
			<?php if ( array() === $args['reviews'] ) : ?>
				<div class="publms-empty-state"><?php echo wp_kses( View::icon( 'award' ), \PublicLMS\Frontend\Kses::svg() ); ?><p><?php esc_html_e( 'No reviews yet.', 'wpinterface-lms' ); ?></p></div>
			<?php else : ?>
				<ul class="publms-reviews__list">
					<?php foreach ( $args['reviews'] as $publms_review ) : ?>
						<li class="publms-review">
							<p class="publms-review__meta">
								<strong><?php echo esc_html( $publms_review['author'] ); ?></strong>
								<?php echo wp_kses( View::stars( (float) $publms_review['rating'] ), \PublicLMS\Frontend\Kses::html() ); ?>
								<?php if ( 'approved' !== $publms_review['status'] ) : ?>
									<span class="publms-pill"><?php esc_html_e( 'Awaiting approval', 'wpinterface-lms' ); ?></span>
								<?php endif; ?>
							</p>
							<p class="publms-muted"><?php echo esc_html( $publms_review['course_title'] . ', ' . View::date( $publms_review['date'] ) ); ?></p>
							<?php if ( '' !== $publms_review['text'] ) : ?>
								<div class="publms-review__text"><?php echo wp_kses_post( wpautop( $publms_review['text'] ) ); ?></div>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		<?php endif; ?>

		<?php
		/**
		 * Print a section added with publms_instructor_dashboard_sections.
		 *
		 * @since 0.9.0
		 * @param string               $section Section id.
		 * @param array<string, mixed> $args    Dashboard data.
		 */
		do_action( 'publms_instructor_dashboard_section', $publms_section, $args );
		?>
	</div>
</div>
