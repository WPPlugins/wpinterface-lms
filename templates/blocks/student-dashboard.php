<?php
/**
 * The student's area: a sidebar of sections beside the current one. No tabs: each section is a
 * page of its own (?section=), so the back button, bookmarks and sharing work.
 *
 * @package PublicLMS
 * @version 1.0.0
 *
 * @var array<string, mixed> $args BlockData::data_student_dashboard().
 */

use PublicLMS\Core\Terms;
use PublicLMS\Frontend\FormHandler;
use PublicLMS\Frontend\Notices;
use PublicLMS\Frontend\View;
use PublicLMS\Learning\Quiz\Attempt;

defined( 'ABSPATH' ) || exit;

if ( null === $args['user'] ) :
	?>
	<div class="publms-gate">
		<div class="publms-gate__text">
			<h2><?php esc_html_e( 'Your courses, progress and certificates in one place', 'wpinterface-lms' ); ?></h2>
			<p><?php esc_html_e( 'Log in to pick up where you left off.', 'wpinterface-lms' ); ?></p>
			<?php if ( '' !== $args['courses'] ) : ?>
				<a class="publms-button" href="<?php echo esc_url( $args['courses'] ); ?>"><?php esc_html_e( 'Browse courses', 'wpinterface-lms' ); ?></a>
			<?php endif; ?>
		</div>
		<div class="publms-gate__form"><?php View::part( 'blocks/login', $args['login'] ); ?></div>
	</div>
	<?php
	return;
endif;

$publms_sections = array(
	'overview'      => array( __( 'Overview', 'wpinterface-lms' ), 'home', null ),
	'courses'       => array( __( 'My courses', 'wpinterface-lms' ), 'book', count( $args['active'] ) + count( $args['completed'] ) ),
	'certificates'  => array( __( 'Certificates', 'wpinterface-lms' ), 'award', count( $args['certificates'] ) ),
	'quizzes'       => array( __( 'Quiz results', 'wpinterface-lms' ), 'quiz', count( $args['attempts'] ) ),
	'orders'        => array( __( 'Orders', 'wpinterface-lms' ), 'receipt', count( (array) ( $args['orders'] ?? array() ) ) ),
	'saved'         => array( __( 'Saved', 'wpinterface-lms' ), 'bookmark', count( (array) ( $args['saved'] ?? array() ) ) ),
	'notifications' => array( __( 'Notifications', 'wpinterface-lms' ), 'bell', (int) ( $args['unread'] ?? 0 ) > 0 ? (int) $args['unread'] : null ),
	'profile'       => array( __( 'Profile', 'wpinterface-lms' ), 'user', null ),
);
// Orders show once the buyer has some (the checkout module adds them); Saved and
// Notifications when the extras are loaded.
if ( array() === (array) ( $args['orders'] ?? array() ) ) {
	unset( $publms_sections['orders'] );
}
if ( ! isset( $args['saved'] ) ) {
	unset( $publms_sections['saved'], $publms_sections['notifications'] );
}
/**
 * Filter the student dashboard's sections: id => array( label, icon, count or null ). A section
 * added here is printed by the publms_student_dashboard_section action.
 *
 * @since 0.9.0
 * @param array<string, array{0: string, 1: string, 2: int|null}> $sections Sections.
 * @param array<string, mixed>                                     $args     Dashboard data.
 */
$publms_sections  = (array) apply_filters( 'publms_student_dashboard_sections', $publms_sections, $args );
$publms_section   = isset( $publms_sections[ $args['section'] ] ) ? $args['section'] : 'overview';
$publms_activity  = array(
	/* translators: %s: course or lesson title. */
	'enrolled'             => __( 'Enrolled in %s', 'wpinterface-lms' ),
	/* translators: %s: course or lesson title. */
	'item_completed'       => __( 'Completed %s', 'wpinterface-lms' ),
	/* translators: %s: course or lesson title. */
	'course_completed'     => __( 'Finished the course %s', 'wpinterface-lms' ),
	/* translators: %s: course or lesson title. */
	'certificate_issued'   => __( 'Earned a certificate for %s', 'wpinterface-lms' ),
	/* translators: %s: course or lesson title. */
	'quiz_started'         => __( 'Started the quiz %s', 'wpinterface-lms' ),
	/* translators: %s: course or lesson title. */
	'assignment_submitted' => __( 'Submitted %s', 'wpinterface-lms' ),
	/* translators: %s: course or lesson title. */
	'course_retake'        => __( 'Started %s again', 'wpinterface-lms' ),
);
$publms_card_list = static function ( array $cards ): void {
	echo '<ul class="publms-grid publms-grid--grid">';
	foreach ( $cards as $publms_card ) {
		echo '<li>';
		View::part(
			'blocks/course-card',
			array(
				'card'    => $publms_card,
				'heading' => 3,
			)
		);
		echo '</li>';
	}
	echo '</ul>';
};
?>
<div class="publms-app">
	<nav class="publms-app__nav" aria-label="<?php esc_attr_e( 'My learning', 'wpinterface-lms' ); ?>">
		<details class="publms-app__drawer" open data-publms-collapse>
			<summary class="publms-app__drawer-toggle">
				<?php echo wp_kses( View::icon( 'menu' ), \PublicLMS\Frontend\Kses::svg() ); ?>
				<span><?php echo esc_html( $publms_sections[ $publms_section ][0] ); ?></span>
			</summary>
		<div class="publms-app__me">
			<?php echo get_avatar( $args['user']->ID, 48, '', '', array( 'class' => 'publms-avatar' ) ); ?>
			<div>
				<p class="publms-app__name"><?php echo esc_html( $args['user']->display_name ); ?></p>
				<p class="publms-app__role"><?php echo esc_html( Terms::label( Terms::STUDENT, Terms::SINGULAR ) ); ?></p>
			</div>
		</div>
		<ul class="publms-app__menu">
			<?php foreach ( $publms_sections as $publms_key => $publms_item ) : ?>
				<li>
					<a href="<?php echo esc_url( 'overview' === $publms_key ? $args['base'] : add_query_arg( 'section', $publms_key, $args['base'] ) ); ?>"<?php echo $publms_section === $publms_key ? ' aria-current="page"' : ''; ?>>
						<?php echo wp_kses( View::icon( $publms_item[1] ), \PublicLMS\Frontend\Kses::svg() ); ?>
						<span><?php echo esc_html( $publms_item[0] ); ?></span>
						<?php if ( null !== $publms_item[2] ) : ?>
							<span class="publms-app__count"><?php echo esc_html( number_format_i18n( (int) $publms_item[2] ) ); ?></span>
						<?php endif; ?>
					</a>
				</li>
			<?php endforeach; ?>
		</ul>
		<ul class="publms-app__menu publms-app__menu--secondary">
			<?php if ( $args['is_teacher'] && '' !== $args['teach_url'] ) : ?>
				<li><a href="<?php echo esc_url( $args['teach_url'] ); ?>"><?php echo wp_kses( View::icon( 'chart' ), \PublicLMS\Frontend\Kses::svg() ); ?><span><?php esc_html_e( 'Teaching', 'wpinterface-lms' ); ?></span></a></li>
			<?php endif; ?>
			<li><a href="<?php echo esc_url( $args['courses_url'] ); ?>"><?php echo wp_kses( View::icon( 'grid' ), \PublicLMS\Frontend\Kses::svg() ); ?><span><?php esc_html_e( 'Browse courses', 'wpinterface-lms' ); ?></span></a></li>
			<li><a href="<?php echo esc_url( $args['profile_url'] ); ?>"><?php echo wp_kses( View::icon( 'level' ), \PublicLMS\Frontend\Kses::svg() ); ?><span><?php esc_html_e( 'Account settings', 'wpinterface-lms' ); ?></span></a></li>
			<li><a href="<?php echo esc_url( $args['logout_url'] ); ?>"><?php echo wp_kses( View::icon( 'logout' ), \PublicLMS\Frontend\Kses::svg() ); ?><span><?php esc_html_e( 'Log out', 'wpinterface-lms' ); ?></span></a></li>
		</ul>
		</details>
	</nav>

	<div class="publms-app__main">
		<?php Notices::render(); ?>

		<?php if ( 'overview' === $publms_section ) : ?>
			<h2 class="publms-app__title">
				<?php
				/* translators: %s: the student's first name or display name. */
				echo esc_html( sprintf( __( 'Welcome back, %s', 'wpinterface-lms' ), '' !== (string) $args['user']->first_name ? $args['user']->first_name : $args['user']->display_name ) );
				?>
			</h2>

			<?php if ( null !== $args['continue'] ) : ?>
				<?php
				$publms_cont = $args['continue'];
				// A course never opened is started, not resumed (as in the list below).
				$publms_started = $publms_cont['enrollment']->progress > 0;
				?>
				<section class="publms-resume<?php echo '' === $publms_cont['image'] ? ' publms-resume--text' : ''; ?>" aria-labelledby="publms-resume-title">
					<?php if ( '' !== $publms_cont['image'] ) : ?>
						<div class="publms-resume__media"><?php echo wp_kses( $publms_cont['image'], \PublicLMS\Frontend\Kses::media() ); ?></div>
					<?php endif; ?>
					<div class="publms-resume__text">
						<p class="publms-resume__label"><?php echo $publms_started ? esc_html__( 'Continue where you left off', 'wpinterface-lms' ) : esc_html__( 'Ready when you are', 'wpinterface-lms' ); ?></p>
						<h3 id="publms-resume-title" class="publms-resume__title"><a href="<?php echo esc_url( $publms_cont['url'] ); ?>"><?php echo esc_html( $publms_cont['title'] ); ?></a></h3>
						<?php if ( '' !== $publms_cont['next'] ) : ?>
							<p class="publms-resume__next">
								<?php
								/* translators: 1: item type, 2: item title. */
								echo esc_html( sprintf( __( 'Next %1$s: %2$s', 'wpinterface-lms' ), strtolower( View::type_label( (string) ( $publms_cont['next_type'] ?? 'lesson' ) ) ), $publms_cont['next'] ) );
								?>
							</p>
						<?php endif; ?>
						<div class="publms-resume__progress">
							<span class="publms-meter" aria-hidden="true"><span class="publms-meter__fill" style="--publms-fill:<?php echo esc_attr( (string) $publms_cont['summary']['percent'] ); ?>%"></span></span>
							<span>
								<?php
								/* translators: 1: items done, 2: items in the course. */
								echo esc_html( sprintf( __( '%1$s of %2$s done', 'wpinterface-lms' ), number_format_i18n( (int) $publms_cont['summary']['done'] ), number_format_i18n( (int) $publms_cont['summary']['total'] ) ) );
								?>
							</span>
						</div>
						<a class="publms-button publms-button--primary" href="<?php echo esc_url( $publms_cont['resume'] ); ?>"><?php echo $publms_started ? esc_html__( 'Resume', 'wpinterface-lms' ) : esc_html__( 'Start', 'wpinterface-lms' ); ?></a>
					</div>
				</section>
			<?php endif; ?>

			<ul class="publms-stats">
				<li><span class="publms-stats__value"><?php echo esc_html( number_format_i18n( (int) $args['stats']['active'] ) ); ?></span><span class="publms-stats__label"><?php esc_html_e( 'In progress', 'wpinterface-lms' ); ?></span></li>
				<li><span class="publms-stats__value"><?php echo esc_html( number_format_i18n( (int) $args['stats']['completed'] ) ); ?></span><span class="publms-stats__label"><?php esc_html_e( 'Completed', 'wpinterface-lms' ); ?></span></li>
				<li><span class="publms-stats__value"><?php echo esc_html( number_format_i18n( count( $args['certificates'] ) ) ); ?></span><span class="publms-stats__label"><?php esc_html_e( 'Certificates', 'wpinterface-lms' ); ?></span></li>
				<li><span class="publms-stats__value"><?php echo esc_html( null === $args['stats']['average'] ? '–' : number_format_i18n( (float) $args['stats']['average'] ) . '%' ); ?></span><span class="publms-stats__label"><?php esc_html_e( 'Average quiz score', 'wpinterface-lms' ); ?></span></li>
			</ul>

			<div class="publms-app__columns">
				<section class="publms-panel" aria-labelledby="publms-progress-title">
					<div class="publms-panel__head">
						<h3 id="publms-progress-title"><?php esc_html_e( 'In progress', 'wpinterface-lms' ); ?></h3>
						<?php if ( count( $args['active'] ) > 4 ) : ?>
							<a href="<?php echo esc_url( add_query_arg( 'section', 'courses', $args['base'] ) ); ?>"><?php esc_html_e( 'See all', 'wpinterface-lms' ); ?></a>
						<?php endif; ?>
					</div>
					<?php if ( array() === $args['active'] ) : ?>
						<p class="publms-muted">
							<?php esc_html_e( 'You are not taking a course right now.', 'wpinterface-lms' ); ?>
							<a href="<?php echo esc_url( $args['courses_url'] ); ?>"><?php esc_html_e( 'Find one to start', 'wpinterface-lms' ); ?></a>
						</p>
					<?php else : ?>
						<ul class="publms-rows">
							<?php foreach ( array_slice( $args['active'], 0, 4 ) as $publms_card ) : ?>
								<li class="publms-row">
									<?php echo wp_kses( View::ring( (int) $publms_card['enrollment']->progress, 44 ), \PublicLMS\Frontend\Kses::html() ); ?>
									<a class="publms-row__title" href="<?php echo esc_url( $publms_card['url'] ); ?>"><?php echo esc_html( $publms_card['title'] ); ?></a>
									<a class="publms-button publms-button--small" href="<?php echo esc_url( $publms_card['resume'] ); ?>"><?php echo $publms_card['enrollment']->progress > 0 ? esc_html__( 'Continue', 'wpinterface-lms' ) : esc_html__( 'Start', 'wpinterface-lms' ); ?></a>
								</li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
				</section>

				<section class="publms-panel" aria-labelledby="publms-activity-title">
					<div class="publms-panel__head"><h3 id="publms-activity-title"><?php esc_html_e( 'Recent activity', 'wpinterface-lms' ); ?></h3></div>
					<?php if ( array() === $args['activity'] ) : ?>
						<p class="publms-muted"><?php esc_html_e( 'What you do in your courses shows up here.', 'wpinterface-lms' ); ?></p>
					<?php else : ?>
						<ol class="publms-timeline">
							<?php foreach ( $args['activity'] as $publms_row ) : ?>
								<?php
								if ( ! isset( $publms_activity[ $publms_row['type'] ] ) ) {
									continue;
								}
								$publms_subject = $publms_row['item_id'] > 0 ? get_the_title( $publms_row['item_id'] ) : get_the_title( $publms_row['course_id'] );
								?>
								<li>
									<span class="publms-timeline__text"><?php echo esc_html( sprintf( $publms_activity[ $publms_row['type'] ], $publms_subject ) ); ?></span>
									<time datetime="<?php echo esc_attr( mysql2date( 'c', $publms_row['created_at'] . ' UTC', false ) ); ?>">
										<?php
										/* translators: %s: time ago, such as "2 hours". */
										echo esc_html( sprintf( __( '%s ago', 'wpinterface-lms' ), human_time_diff( (int) strtotime( $publms_row['created_at'] . ' UTC' ) ) ) );
										?>
									</time>
								</li>
							<?php endforeach; ?>
						</ol>
					<?php endif; ?>
				</section>
			</div>

			<?php if ( array() !== (array) ( $args['live'] ?? array() ) || array() !== (array) ( $args['announcements'] ?? array() ) ) : ?>
				<div class="publms-app__columns">
					<?php if ( array() !== (array) ( $args['live'] ?? array() ) ) : ?>
						<section class="publms-panel" aria-labelledby="publms-live-panel">
							<div class="publms-panel__head"><h3 id="publms-live-panel"><?php esc_html_e( 'Upcoming live sessions', 'wpinterface-lms' ); ?></h3></div>
							<ul class="publms-rows">
								<?php foreach ( (array) $args['live'] as $publms_live ) : ?>
									<li class="publms-row">
										<?php echo wp_kses( View::icon( 'video' ), \PublicLMS\Frontend\Kses::svg() ); ?>
										<span class="publms-row__title">
											<a href="<?php echo esc_url( (string) $publms_live['url'] ); ?>"><?php echo esc_html( (string) $publms_live['title'] ); ?></a>
											<span class="publms-muted"><?php echo esc_html( (string) $publms_live['course'] ); ?></span>
										</span>
										<time datetime="<?php echo esc_attr( gmdate( 'c', (int) $publms_live['start'] ) ); ?>"><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $publms_live['start'] ) ); ?></time>
									</li>
								<?php endforeach; ?>
							</ul>
						</section>
					<?php endif; ?>
					<?php if ( array() !== (array) ( $args['announcements'] ?? array() ) ) : ?>
						<section class="publms-panel" aria-labelledby="publms-news-panel">
							<div class="publms-panel__head"><h3 id="publms-news-panel"><?php esc_html_e( 'Announcements', 'wpinterface-lms' ); ?></h3></div>
							<ul class="publms-news">
								<?php foreach ( (array) $args['announcements'] as $publms_news ) : ?>
									<li>
										<details>
											<summary>
												<span class="publms-news__title"><?php echo esc_html( (string) $publms_news['title'] ); ?></span>
												<span class="publms-muted">
													<?php
													/* translators: 1: course title, 2: time ago. */
													echo esc_html( sprintf( __( '%1$s · %2$s ago', 'wpinterface-lms' ), (string) $publms_news['course'], human_time_diff( (int) strtotime( $publms_news['created_at'] . ' UTC' ) ) ) );
													?>
												</span>
											</summary>
											<div class="publms-news__body"><?php echo wp_kses_post( wpautop( (string) $publms_news['content'] ) ); ?></div>
										</details>
									</li>
								<?php endforeach; ?>
							</ul>
						</section>
					<?php endif; ?>
				</div>
			<?php endif; ?>

		<?php elseif ( 'saved' === $publms_section ) : ?>
			<h2 class="publms-app__title"><?php esc_html_e( 'Saved', 'wpinterface-lms' ); ?></h2>
			<?php if ( array() === (array) ( $args['saved'] ?? array() ) ) : ?>
				<div class="publms-empty-state">
					<?php echo wp_kses( View::icon( 'bookmark' ), \PublicLMS\Frontend\Kses::svg() ); ?>
					<p><?php esc_html_e( 'Bookmark lessons or write notes while you learn; they are kept here.', 'wpinterface-lms' ); ?></p>
				</div>
			<?php else : ?>
				<ul class="publms-saved">
					<?php foreach ( (array) $args['saved'] as $publms_saved ) : ?>
						<li class="publms-saved__item">
							<div class="publms-saved__head">
								<?php echo wp_kses( View::icon( $publms_saved['bookmarked'] ? 'saved' : 'file' ), \PublicLMS\Frontend\Kses::svg() ); ?>
								<a href="<?php echo esc_url( (string) $publms_saved['url'] ); ?>"><?php echo esc_html( (string) $publms_saved['title'] ); ?></a>
								<span class="publms-muted"><?php echo esc_html( (string) $publms_saved['course'] ); ?></span>
							</div>
							<?php if ( '' !== (string) $publms_saved['content'] ) : ?>
								<div class="publms-saved__note"><?php echo wp_kses_post( wpautop( esc_html( (string) $publms_saved['content'] ) ) ); ?></div>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>

		<?php elseif ( 'notifications' === $publms_section ) : ?>
			<div class="publms-app__title-row">
				<h2 class="publms-app__title"><?php esc_html_e( 'Notifications', 'wpinterface-lms' ); ?></h2>
				<?php if ( (int) ( $args['unread'] ?? 0 ) > 0 ) : ?>
					<form method="post" action="<?php echo esc_url( FormHandler::action_url() ); ?>">
						<?php echo wp_kses( FormHandler::fields( 'publms_notifications_read' ), \PublicLMS\Frontend\Kses::form() ); ?>
						<button type="submit" class="publms-button publms-button--small"><?php esc_html_e( 'Mark all read', 'wpinterface-lms' ); ?></button>
					</form>
				<?php endif; ?>
			</div>
			<?php if ( array() === (array) ( $args['notifications'] ?? array() ) ) : ?>
				<div class="publms-empty-state">
					<?php echo wp_kses( View::icon( 'bell' ), \PublicLMS\Frontend\Kses::svg() ); ?>
					<p><?php esc_html_e( 'Grades, answers to your questions and course announcements show up here.', 'wpinterface-lms' ); ?></p>
				</div>
			<?php else : ?>
				<ul class="publms-inbox">
					<?php foreach ( (array) $args['notifications'] as $publms_note ) : ?>
						<li class="publms-inbox__item<?php echo $publms_note['read'] ? '' : ' is-unread'; ?>">
							<form method="post" action="<?php echo esc_url( FormHandler::action_url() ); ?>">
								<?php echo wp_kses( FormHandler::fields( 'publms_notifications_read' ), \PublicLMS\Frontend\Kses::form() ); ?>
								<input type="hidden" name="id" value="<?php echo esc_attr( (string) $publms_note['id'] ); ?>">
								<button type="submit" class="publms-inbox__open">
									<span class="publms-inbox__title"><?php echo esc_html( (string) $publms_note['title'] ); ?></span>
									<?php if ( '' !== (string) $publms_note['body'] ) : ?>
										<span class="publms-inbox__body"><?php echo esc_html( wp_trim_words( (string) $publms_note['body'], 30 ) ); ?></span>
									<?php endif; ?>
									<time class="publms-muted" datetime="<?php echo esc_attr( mysql2date( 'c', $publms_note['created_at'] . ' UTC', false ) ); ?>">
										<?php
										/* translators: %s: time ago, such as "2 hours". */
										echo esc_html( sprintf( __( '%s ago', 'wpinterface-lms' ), human_time_diff( (int) strtotime( $publms_note['created_at'] . ' UTC' ) ) ) );
										?>
									</time>
									<?php if ( ! $publms_note['read'] ) : ?>
										<span class="screen-reader-text"><?php esc_html_e( 'Unread', 'wpinterface-lms' ); ?></span>
									<?php endif; ?>
								</button>
							</form>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>

		<?php elseif ( 'courses' === $publms_section ) : ?>
			<h2 class="publms-app__title"><?php esc_html_e( 'My courses', 'wpinterface-lms' ); ?></h2>
			<?php if ( array() === $args['active'] && array() === $args['completed'] ) : ?>
				<div class="publms-empty-state">
					<?php echo wp_kses( View::icon( 'book' ), \PublicLMS\Frontend\Kses::svg() ); ?>
					<p><?php esc_html_e( 'You have not enrolled in a course yet.', 'wpinterface-lms' ); ?></p>
					<a class="publms-button publms-button--primary" href="<?php echo esc_url( $args['courses_url'] ); ?>"><?php esc_html_e( 'Browse courses', 'wpinterface-lms' ); ?></a>
				</div>
			<?php endif; ?>
			<?php if ( array() !== $args['active'] ) : ?>
				<h3 class="publms-app__subtitle"><?php esc_html_e( 'In progress', 'wpinterface-lms' ); ?></h3>
				<?php $publms_card_list( $args['active'] ); ?>
			<?php endif; ?>
			<?php if ( array() !== $args['completed'] ) : ?>
				<h3 class="publms-app__subtitle"><?php esc_html_e( 'Completed', 'wpinterface-lms' ); ?></h3>
				<?php $publms_card_list( $args['completed'] ); ?>
			<?php endif; ?>

		<?php elseif ( 'certificates' === $publms_section ) : ?>
			<h2 class="publms-app__title"><?php esc_html_e( 'Certificates', 'wpinterface-lms' ); ?></h2>
			<?php if ( array() === $args['certificates'] ) : ?>
				<div class="publms-empty-state">
					<?php echo wp_kses( View::icon( 'award' ), \PublicLMS\Frontend\Kses::svg() ); ?>
					<p><?php esc_html_e( 'Finish a course to earn its certificate.', 'wpinterface-lms' ); ?></p>
				</div>
			<?php else : ?>
				<ul class="publms-cert-grid">
					<?php foreach ( $args['certificates'] as $publms_cert ) : ?>
						<li class="publms-cert-tile">
							<?php echo wp_kses( View::icon( 'award' ), \PublicLMS\Frontend\Kses::svg() ); ?>
							<h3><a href="<?php echo esc_url( $publms_cert['url'] ); ?>"><?php echo esc_html( $publms_cert['course'] ); ?></a></h3>
							<p class="publms-muted">
								<?php
								/* translators: %s: date. */
								echo esc_html( sprintf( __( 'Issued %s', 'wpinterface-lms' ), View::date( $publms_cert['issued_at'] ) ) );
								?>
							</p>
							<p class="publms-cert-tile__code"><?php echo esc_html( $publms_cert['code'] ); ?></p>
							<?php if ( ! empty( $publms_cert['expired'] ) ) : ?>
								<p class="publms-pill publms-pill--bad">
									<?php
									/* translators: %s: date. */
									echo esc_html( sprintf( __( 'Expired %s', 'wpinterface-lms' ), View::date( (string) $publms_cert['expires_at'] ) ) );
									?>
								</p>
							<?php elseif ( '' !== (string) ( $publms_cert['expires_at'] ?? '' ) ) : ?>
								<p class="publms-muted">
									<?php
									/* translators: %s: date. */
									echo esc_html( sprintf( __( 'Valid until %s', 'wpinterface-lms' ), View::date( (string) $publms_cert['expires_at'] ) ) );
									?>
								</p>
							<?php endif; ?>
							<?php if ( ! empty( $publms_cert['renew'] ) ) : ?>
								<form method="post" action="<?php echo esc_url( \PublicLMS\Frontend\FormHandler::action_url() ); ?>">
									<?php echo wp_kses( \PublicLMS\Frontend\FormHandler::fields( 'publms_retake' ), \PublicLMS\Frontend\Kses::form() ); ?>
									<input type="hidden" name="course_id" value="<?php echo esc_attr( (string) $publms_cert['course_id'] ); ?>">
									<button type="submit" class="publms-button publms-button--small"><?php esc_html_e( 'Renew: take the course again', 'wpinterface-lms' ); ?></button>
								</form>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>

		<?php elseif ( 'profile' === $publms_section ) : ?>
			<?php $publms_p = $args['profile']; ?>
			<h2 class="publms-app__title"><?php esc_html_e( 'Profile', 'wpinterface-lms' ); ?></h2>
			<div class="publms-app__columns">
				<section class="publms-panel">
					<form method="post" action="<?php echo esc_url( \PublicLMS\Frontend\FormHandler::action_url() ); ?>" class="publms-stack">
						<?php echo wp_kses( \PublicLMS\Frontend\FormHandler::fields( 'publms_profile' ), \PublicLMS\Frontend\Kses::form() ); ?>
						<label class="publms-field">
							<span class="publms-field__label"><?php esc_html_e( 'About you', 'wpinterface-lms' ); ?></span>
							<textarea class="publms-input" name="bio" rows="5"><?php echo esc_textarea( $publms_p['bio'] ); ?></textarea>
						</label>
						<?php if ( $publms_p['enabled'] ) : ?>
							<label class="publms-check">
								<input type="checkbox" name="public" value="1" <?php checked( $publms_p['public'] ); ?>>
								<span><?php esc_html_e( 'Show my profile, completed courses and certificates publicly', 'wpinterface-lms' ); ?></span>
							</label>
							<?php if ( '' !== $publms_p['url'] ) : ?>
								<p class="publms-muted"><?php esc_html_e( 'Your public profile:', 'wpinterface-lms' ); ?> <a href="<?php echo esc_url( $publms_p['url'] ); ?>"><?php echo esc_html( $publms_p['url'] ); ?></a></p>
							<?php endif; ?>
						<?php endif; ?>
						<fieldset class="publms-stack">
							<legend class="publms-field__label"><?php esc_html_e( 'Emails', 'wpinterface-lms' ); ?></legend>
							<label class="publms-check">
								<input type="checkbox" name="emails[]" value="announcement" <?php checked( ! empty( $publms_p['emails']['announcement'] ) ); ?>>
								<span><?php esc_html_e( 'Course announcements from instructors', 'wpinterface-lms' ); ?></span>
							</label>
							<label class="publms-check">
								<input type="checkbox" name="emails[]" value="qa" <?php checked( ! empty( $publms_p['emails']['qa'] ) ); ?>>
								<span><?php esc_html_e( 'Answers to my questions', 'wpinterface-lms' ); ?></span>
							</label>
							<label class="publms-check">
								<input type="checkbox" name="emails[]" value="reminder" <?php checked( ! empty( $publms_p['emails']['reminder'] ) ); ?>>
								<span><?php esc_html_e( 'A reminder when I have not continued a course for a while', 'wpinterface-lms' ); ?></span>
							</label>
							<label class="publms-check">
								<input type="checkbox" name="emails[]" value="unlocked" <?php checked( ! empty( $publms_p['emails']['unlocked'] ) ); ?>>
								<span><?php esc_html_e( 'New lessons that open on a schedule', 'wpinterface-lms' ); ?></span>
							</label>
							<p class="publms-muted"><?php esc_html_e( 'Emails about your enrollments, grades, certificates and orders are always sent.', 'wpinterface-lms' ); ?></p>
						</fieldset>
						<p><button type="submit" class="publms-button publms-button--primary"><?php esc_html_e( 'Save profile', 'wpinterface-lms' ); ?></button></p>
					</form>
				</section>
				<?php if ( $publms_p['can_apply'] || '' !== $publms_p['instructor'] ) : ?>
					<section class="publms-panel">
						<div class="publms-panel__head"><h3><?php esc_html_e( 'Teach on this site', 'wpinterface-lms' ); ?></h3></div>
						<?php if ( 'approved' === $publms_p['instructor'] ) : ?>
							<p><?php esc_html_e( 'You are an instructor.', 'wpinterface-lms' ); ?> <a href="<?php echo esc_url( $args['teach_url'] ); ?>"><?php esc_html_e( 'Open your teaching area', 'wpinterface-lms' ); ?></a></p>
						<?php elseif ( 'pending' === $publms_p['instructor'] ) : ?>
							<p><?php esc_html_e( 'Your application is waiting for a decision. You will get an email.', 'wpinterface-lms' ); ?></p>
						<?php else : ?>
							<?php if ( 'declined' === $publms_p['instructor'] ) : ?>
								<p class="publms-muted"><?php esc_html_e( 'Your last application was not accepted. You may apply again.', 'wpinterface-lms' ); ?></p>
							<?php endif; ?>
							<form method="post" action="<?php echo esc_url( \PublicLMS\Frontend\FormHandler::action_url() ); ?>" class="publms-stack">
								<?php echo wp_kses( \PublicLMS\Frontend\FormHandler::fields( 'publms_apply' ), \PublicLMS\Frontend\Kses::form() ); ?>
								<label class="publms-field">
									<span class="publms-field__label"><?php esc_html_e( 'What would you like to teach?', 'wpinterface-lms' ); ?></span>
									<textarea class="publms-input" name="message" rows="4" required></textarea>
								</label>
								<p><button type="submit" class="publms-button"><?php esc_html_e( 'Apply to teach', 'wpinterface-lms' ); ?></button></p>
							</form>
						<?php endif; ?>
					</section>
				<?php endif; ?>
			</div>

		<?php elseif ( ! in_array( $publms_section, array( 'orders', 'quizzes' ), true ) ) : ?>
			<?php
			/**
			 * Print a section added with publms_student_dashboard_sections.
			 *
			 * @since 0.9.0
			 * @param string               $section Section id.
			 * @param array<string, mixed> $args    Dashboard data.
			 */
			do_action( 'publms_student_dashboard_section', $publms_section, $args );
			?>
		<?php elseif ( 'orders' === $publms_section ) : ?>
			<?php
			$publms_order_status = array(
				'completed'          => array( __( 'Paid', 'wpinterface-lms' ), 'ok' ),
				'on-hold'            => array( __( 'Awaiting payment', 'wpinterface-lms' ), '' ),
				'pending'            => array( __( 'Pending', 'wpinterface-lms' ), '' ),
				'failed'             => array( __( 'Failed', 'wpinterface-lms' ), 'bad' ),
				'cancelled'          => array( __( 'Cancelled', 'wpinterface-lms' ), '' ),
				'refunded'           => array( __( 'Refunded', 'wpinterface-lms' ), '' ),
				'partially-refunded' => array( __( 'Partly refunded', 'wpinterface-lms' ), 'ok' ),
			);
			?>
			<h2 class="publms-app__title"><?php esc_html_e( 'Orders', 'wpinterface-lms' ); ?></h2>
			<div class="publms-table-wrap">
				<table class="publms-table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Order', 'wpinterface-lms' ); ?></th>
							<th scope="col"><?php echo esc_html( Terms::label( Terms::COURSE, Terms::PLURAL ) ); ?></th>
							<th scope="col"><?php esc_html_e( 'Date', 'wpinterface-lms' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Total', 'wpinterface-lms' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Status', 'wpinterface-lms' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( (array) $args['orders'] as $publms_o ) : ?>
							<?php $publms_os = $publms_order_status[ $publms_o['status'] ] ?? array( $publms_o['status'], '' ); ?>
							<tr>
								<th scope="row"><a href="<?php echo esc_url( (string) $publms_o['url'] ); ?>">#<?php echo esc_html( (string) $publms_o['number'] ); ?></a></th>
								<td><?php echo esc_html( (string) $publms_o['courses'] ); ?></td>
								<td><?php echo esc_html( View::date( (string) $publms_o['date'] ) ); ?></td>
								<td><?php echo esc_html( (string) $publms_o['total'] ); ?></td>
								<td>
									<span class="publms-pill<?php echo '' !== $publms_os[1] ? ' publms-pill--' . esc_attr( $publms_os[1] ) : ''; ?>"><?php echo esc_html( $publms_os[0] ); ?></span>
									<?php foreach ( (array) ( $publms_o['links'] ?? array() ) as $publms_link ) : ?>
										<a class="publms-table__link" href="<?php echo esc_url( (string) $publms_link['url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( (string) $publms_link['label'] ); ?></a>
									<?php endforeach; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>

		<?php else : ?>
			<h2 class="publms-app__title"><?php esc_html_e( 'Quiz results', 'wpinterface-lms' ); ?></h2>
			<?php if ( array() === $args['attempts'] ) : ?>
				<div class="publms-empty-state">
					<?php echo wp_kses( View::icon( 'quiz' ), \PublicLMS\Frontend\Kses::svg() ); ?>
					<p><?php esc_html_e( 'Your quiz results show up here after you submit a quiz.', 'wpinterface-lms' ); ?></p>
				</div>
			<?php else : ?>
				<div class="publms-table-wrap">
					<table class="publms-table">
						<thead>
							<tr>
								<th scope="col"><?php esc_html_e( 'Quiz', 'wpinterface-lms' ); ?></th>
								<th scope="col"><?php echo esc_html( Terms::label( Terms::COURSE, Terms::SINGULAR ) ); ?></th>
								<th scope="col"><?php esc_html_e( 'Date', 'wpinterface-lms' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Score', 'wpinterface-lms' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Result', 'wpinterface-lms' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $args['attempts'] as $publms_a ) : ?>
								<tr>
									<th scope="row"><a href="<?php echo esc_url( add_query_arg( 'attempt', $publms_a->id, (string) get_permalink( $publms_a->quiz_id ) ) ); ?>"><?php echo esc_html( get_the_title( $publms_a->quiz_id ) ); ?></a></th>
									<td><?php echo esc_html( get_the_title( $publms_a->course_id ) ); ?></td>
									<td><?php echo esc_html( View::date( $publms_a->submitted_at ) ); ?></td>
									<td><?php echo esc_html( Attempt::PENDING === $publms_a->status ? '–' : number_format_i18n( $publms_a->percent(), 0 ) . '%' ); ?></td>
									<td>
										<?php if ( Attempt::PENDING === $publms_a->status ) : ?>
											<span class="publms-pill"><?php esc_html_e( 'Being graded', 'wpinterface-lms' ); ?></span>
										<?php elseif ( $publms_a->passed ) : ?>
											<span class="publms-pill publms-pill--ok"><?php esc_html_e( 'Passed', 'wpinterface-lms' ); ?></span>
										<?php else : ?>
											<span class="publms-pill publms-pill--bad"><?php esc_html_e( 'Not passed', 'wpinterface-lms' ); ?></span>
										<?php endif; ?>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>
		<?php endif; ?>
	</div>
</div>
