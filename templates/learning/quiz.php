<?php
/**
 * A quiz: its introduction and start button, the open attempt, or a result.
 *
 * @package PublicLMS
 * @version 1.0.0
 *
 * @var array<string, mixed> $args { learning: the learning area context }
 */

use PublicLMS\Frontend\FormHandler;
use PublicLMS\Frontend\View;
use PublicLMS\Learning\Quiz\Attempt;
use PublicLMS\Learning\Quiz\AttemptRepository;
use PublicLMS\Learning\Quiz\AttemptService;

defined( 'ABSPATH' ) || exit;

$publms          = $args['learning'];
$publms_service  = View::service( AttemptService::class );
$publms_store    = View::service( AttemptRepository::class );
$publms_quiz     = (int) $publms['item']->ID;
$publms_user     = (int) $publms['user_id'];
$publms_settings = $publms['settings'];
if ( null === $publms_service || null === $publms_store ) {
	return;
}

// A result just submitted (or linked from the dashboard): only the student's own.
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only; ownership is checked.
$publms_shown = isset( $_GET['attempt'] ) ? $publms_store->get( absint( $_GET['attempt'] ) ) : null;
if ( $publms_shown instanceof Attempt && $publms_shown->user_id === $publms_user && Attempt::STARTED !== $publms_shown->status && $publms_shown->quiz_id === $publms_quiz ) {
	View::part(
		'learning/quiz-result',
		array(
			'learning' => $publms,
			'result'   => $publms_service->result( $publms_shown ),
		)
	);
	return;
}

$publms_open = $publms_user > 0 ? $publms_service->open( $publms_user, $publms_quiz ) : null;
if ( null !== $publms_open ) :
	$publms_questions = $publms_service->public_questions( $publms_open );
	$publms_deadline  = $publms_open->deadline();
	$publms_remaining = $publms_deadline > 0 ? max( 0, $publms_deadline - time() ) : 0;
	$publms_clock     = $publms_remaining >= HOUR_IN_SECONDS ? sprintf( '%d:%02d:%02d', intdiv( $publms_remaining, 3600 ), intdiv( $publms_remaining % 3600, 60 ), $publms_remaining % 60 ) : sprintf( '%d:%02d', intdiv( $publms_remaining, 60 ), $publms_remaining % 60 );
	?>
	<form
		class="publms-quiz"
		method="post"
		action="<?php echo esc_url( FormHandler::action_url() ); ?>"
		data-wp-context='
		<?php
		echo esc_attr(
			(string) wp_json_encode(
				array(
					'attempt'        => $publms_open->id,
					'remaining'      => $publms_remaining,
					'timed'          => $publms_deadline > 0,
					'clock'          => $publms_clock,
					// The answers the server last saved, restored when this browser has none.
					'draft'          => AttemptService::draft( $publms_open ),
					'warning'        => '',
					/* translators: %s: question number. */
					'unansweredOne'  => __( 'Question %s has no answer yet.', 'wpinterface-lms' ),
					/* translators: %s: question numbers, such as "2, 5 and 7". */
					'unansweredMany' => __( 'Questions %s have no answer yet.', 'wpinterface-lms' ),
					'and'            => __( 'and', 'wpinterface-lms' ),
				)
			)
		);
		?>
							'
		data-wp-init="callbacks.restoreDraft"
		data-wp-on--change="actions.saveDraft"
		data-wp-on--input="actions.saveDraft"
		data-wp-on--submit="actions.submitQuiz"
	>
		<?php echo wp_kses( FormHandler::fields( 'publms_quiz' ), \PublicLMS\Frontend\Kses::form() ); ?>
		<input type="hidden" name="attempt_id" value="<?php echo esc_attr( (string) $publms_open->id ); ?>">

		<?php if ( $publms_deadline > 0 ) : ?>
			<p class="publms-quiz__timer" role="timer" data-wp-init="callbacks.timer">
				<?php echo wp_kses( View::icon( 'clock' ), \PublicLMS\Frontend\Kses::svg() ); ?>
				<span><?php esc_html_e( 'Time left', 'wpinterface-lms' ); ?></span>
				<strong class="publms-quiz__clock" data-wp-text="context.clock"><?php echo esc_html( $publms_clock ); ?></strong>
				<span class="publms-quiz__deadline">
					<?php
					/* translators: %s: time, such as 12:30. */
					echo esc_html( sprintf( __( 'Submit by %s', 'wpinterface-lms' ), wp_date( (string) get_option( 'time_format' ), $publms_deadline ) ) );
					?>
				</span>
			</p>
		<?php endif; ?>

		<ol class="publms-quiz__questions">
			<?php foreach ( $publms_questions as $publms_n => $publms_q ) : ?>
				<li class="publms-question publms-question--<?php echo esc_attr( $publms_q['type'] ); ?>" id="<?php echo esc_attr( 'publms-question-' . ( $publms_n + 1 ) ); ?>" data-number="<?php echo esc_attr( (string) ( $publms_n + 1 ) ); ?>">
					<fieldset>
						<legend class="publms-question__title">
							<?php echo esc_html( $publms_q['title'] ); ?>
							<span class="publms-question__points">
								<?php
								$publms_points = (float) $publms_q['points'];
								/* translators: %s: points. */
								echo esc_html( sprintf( _n( '%s point', '%s points', (int) ceil( $publms_points ), 'wpinterface-lms' ), number_format_i18n( $publms_points, floor( $publms_points ) === $publms_points ? 0 : 1 ) ) );
								?>
							</span>
						</legend>
						<?php if ( '' !== $publms_q['content'] ) : ?>
							<div class="publms-question__content"><?php echo wp_kses_post( wpautop( $publms_q['content'] ) ); ?></div>
						<?php endif; ?>
						<?php
						// A picture or a sound the question refers to (adoption plan R4).
						$publms_media = $publms_q['media'] ?? null;
						if ( is_array( $publms_media ) ) :
							?>
							<figure class="publms-question__media">
								<?php if ( 'audio' === $publms_media['kind'] ) : ?>
									<audio controls preload="none" src="<?php echo esc_url( $publms_media['url'] ); ?>" aria-label="<?php echo esc_attr( '' !== $publms_media['alt'] ? $publms_media['alt'] : $publms_q['title'] ); ?>"></audio>
								<?php else : ?>
									<img src="<?php echo esc_url( $publms_media['url'] ); ?>" alt="<?php echo esc_attr( $publms_media['alt'] ); ?>" loading="lazy" decoding="async">
								<?php endif; ?>
							</figure>
						<?php endif; ?>
						<?php
						View::part(
							'questions/' . str_replace( '_', '-', (string) $publms_q['type'] ),
							array(
								'question' => $publms_q,
								'name'     => 'answers[' . (int) $publms_q['id'] . ']',
							)
						);
						?>
					</fieldset>
				</li>
			<?php endforeach; ?>
		</ol>
		<div class="publms-quiz__warning" role="alert" hidden data-wp-bind--hidden="!context.warning">
			<p data-wp-text="context.warning"></p>
			<p>
				<button type="button" class="publms-button" data-wp-on--click="actions.confirmSubmit"><?php esc_html_e( 'Submit anyway', 'wpinterface-lms' ); ?></button>
				<?php esc_html_e( 'Or answer them first; nothing is sent until you submit.', 'wpinterface-lms' ); ?>
			</p>
		</div>
		<p class="publms-quiz__actions">
			<button type="submit" class="publms-button publms-button--primary" data-wp-bind--disabled="state.busy"><?php esc_html_e( 'Submit answers', 'wpinterface-lms' ); ?></button>
		</p>
	</form>
	<?php
	return;
endif;

$publms_usage       = $publms_user > 0 ? $publms_service->usage( $publms_user, $publms_quiz ) : null;
$publms_count       = count( (array) View::service( \PublicLMS\Content\Questions\QuestionRepository::class )?->for_quiz( $publms_quiz ) );
$publms_shown_count = $publms_settings['questions_shown'] > 0 ? min( $publms_count, (int) $publms_settings['questions_shown'] ) : $publms_count;
?>
<div class="publms-learn__content entry-content">
	<?php
	while ( have_posts() ) {
		the_post();
		the_content();
	}
	?>
</div>

<dl class="publms-facts">
	<div><dt><?php esc_html_e( 'Questions', 'wpinterface-lms' ); ?></dt><dd><?php echo esc_html( number_format_i18n( $publms_shown_count ) ); ?></dd></div>
	<div><dt><?php esc_html_e( 'Time limit', 'wpinterface-lms' ); ?></dt><dd><?php echo esc_html( $publms_settings['time_limit'] > 0 ? View::duration( (int) $publms_settings['time_limit'] ) : __( 'None', 'wpinterface-lms' ) ); ?></dd></div>
	<div><dt><?php esc_html_e( 'Pass mark', 'wpinterface-lms' ); ?></dt><dd><?php echo esc_html( $publms_settings['passing_grade'] . '%' ); ?></dd></div>
	<div><dt><?php esc_html_e( 'Attempts', 'wpinterface-lms' ); ?></dt><dd>
		<?php
		if ( null === $publms_usage || null === $publms_usage['left'] ) {
			esc_html_e( 'Unlimited', 'wpinterface-lms' );
		} else {
			/* translators: 1: attempts left, 2: attempts allowed. */
			echo esc_html( sprintf( __( '%1$s of %2$s left', 'wpinterface-lms' ), number_format_i18n( (int) $publms_usage['left'] ), number_format_i18n( (int) $publms_usage['allowed'] ) ) );
		}
		?>
	</dd></div>
</dl>

<?php if ( null !== $publms_usage && $publms_usage['used'] > 0 ) : ?>
	<section class="publms-attempts" aria-labelledby="publms-attempts-title">
		<h2 id="publms-attempts-title" class="publms-learn__subtitle"><?php esc_html_e( 'Your attempts', 'wpinterface-lms' ); ?></h2>
		<ol class="publms-attempts__list">
			<?php foreach ( $publms_store->for_user( $publms_user, $publms_quiz ) as $publms_a ) : ?>
				<?php
				if ( Attempt::STARTED === $publms_a->status ) {
					continue;
				}
				?>
				<li>
					<a href="<?php echo esc_url( add_query_arg( 'attempt', $publms_a->id, (string) get_permalink( $publms_quiz ) ) ); ?>">
						<?php
						/* translators: 1: attempt number, 2: date. */
						echo esc_html( sprintf( __( 'Attempt %1$s, %2$s', 'wpinterface-lms' ), number_format_i18n( $publms_a->attempt_no ), View::date( $publms_a->submitted_at ) ) );
						?>
					</a>
					<span class="publms-attempts__score">
						<?php
						if ( Attempt::PENDING === $publms_a->status ) {
							esc_html_e( 'Waiting for grading', 'wpinterface-lms' );
						} else {
							echo esc_html( number_format_i18n( $publms_a->percent(), 0 ) . '% · ' . ( $publms_a->passed ? __( 'Passed', 'wpinterface-lms' ) : __( 'Not passed', 'wpinterface-lms' ) ) );
						}
						?>
					</span>
				</li>
			<?php endforeach; ?>
		</ol>
	</section>
<?php endif; ?>

<?php if ( $publms_user > 0 && 0 === $publms_count ) : ?>
	<p class="publms-learn__note"><?php esc_html_e( 'This quiz has no questions yet.', 'wpinterface-lms' ); ?></p>
<?php elseif ( null !== $publms_usage && 0 === $publms_usage['left'] ) : ?>
	<p class="publms-learn__note"><?php esc_html_e( 'You have used every attempt at this quiz.', 'wpinterface-lms' ); ?></p>
<?php elseif ( $publms_user > 0 ) : ?>
	<form method="post" action="<?php echo esc_url( FormHandler::action_url() ); ?>" class="publms-quiz__start">
		<?php echo wp_kses( FormHandler::fields( 'publms_quiz_start' ), \PublicLMS\Frontend\Kses::form() ); ?>
		<input type="hidden" name="quiz_id" value="<?php echo esc_attr( (string) $publms_quiz ); ?>">
		<button type="submit" class="publms-button publms-button--primary">
			<?php echo null !== $publms_usage && $publms_usage['used'] > 0 ? esc_html__( 'Try again', 'wpinterface-lms' ) : esc_html__( 'Start quiz', 'wpinterface-lms' ); ?>
		</button>
		<?php if ( $publms_settings['time_limit'] > 0 ) : ?>
			<span class="publms-quiz__start-note"><?php esc_html_e( 'The timer starts when you press the button.', 'wpinterface-lms' ); ?></span>
		<?php endif; ?>
	</form>
<?php endif; ?>
