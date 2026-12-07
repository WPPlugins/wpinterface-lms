<?php
/**
 * The result of a quiz attempt. While answers wait for the instructor, it shows the points so far
 * and what is still to be graded, with no percentage or verdict yet.
 *
 * @package PublicLMS
 * @version 1.0.0
 *
 * @var array<string, mixed> $args { learning: context, result: AttemptService::result() }
 */

use PublicLMS\Frontend\FormHandler;
use PublicLMS\Frontend\View;
use PublicLMS\Learning\Quiz\Attempt;

defined( 'ABSPATH' ) || exit;

$publms        = $args['learning'];
$publms_result = $args['result'];
$publms_wait   = Attempt::PENDING === $publms_result['status'];
$publms_state  = $publms_wait ? 'pending' : ( $publms_result['passed'] ? 'passed' : 'failed' );
?>
<section class="publms-result publms-result--<?php echo esc_attr( $publms_state ); ?>" aria-labelledby="publms-result-title">
	<h2 id="publms-result-title" class="publms-result__title">
		<?php
		if ( $publms_wait ) {
			esc_html_e( 'Submitted. Some answers wait for your instructor.', 'wpinterface-lms' );
		} elseif ( $publms_result['passed'] ) {
			esc_html_e( 'You passed', 'wpinterface-lms' );
		} else {
			esc_html_e( 'Not passed this time', 'wpinterface-lms' );
		}
		?>
	</h2>
	<p class="publms-result__score">
		<?php if ( ! $publms_wait ) : ?>
			<span class="publms-result__percent"><?php echo esc_html( number_format_i18n( (float) $publms_result['percent'], 0 ) . '%' ); ?></span>
		<?php endif; ?>
		<span class="publms-result__detail">
			<?php
			if ( $publms_wait ) {
				$publms_waiting = (float) ( $publms_result['pending_max'] ?? 0 );
				echo esc_html(
					sprintf(
						/* translators: 1: points so far, 2: points of the questions graded so far, 3: points waiting for the instructor, 4: pass mark. */
						__( 'So far %1$s of %2$s points. Your instructor grades answers worth %3$s more points; your score and whether you passed show here then. The pass mark is %4$s%%.', 'wpinterface-lms' ),
						View::points( (float) $publms_result['score'] ),
						View::points( max( 0.0, (float) $publms_result['max_score'] - $publms_waiting ) ),
						View::points( $publms_waiting ),
						number_format_i18n( (int) $publms_result['passing_grade'] )
					)
				);
			} else {
				/* translators: 1: score, 2: maximum, 3: pass mark. */
				echo esc_html( sprintf( __( '%1$s of %2$s points. The pass mark is %3$s%%.', 'wpinterface-lms' ), View::points( (float) $publms_result['score'] ), View::points( (float) $publms_result['max_score'] ), number_format_i18n( (int) $publms_result['passing_grade'] ) ) );
			}
			if ( ! empty( $publms_result['late'] ) ) {
				echo ' ' . esc_html__( 'Submitted after the time limit.', 'wpinterface-lms' );
			}
			?>
		</span>
	</p>

	<?php if ( array() !== ( $publms_result['by_type'] ?? array() ) ) : ?>
		<table class="publms-table publms-result__types">
			<caption><?php esc_html_e( 'Points by kind of question', 'wpinterface-lms' ); ?></caption>
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Kind', 'wpinterface-lms' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Questions', 'wpinterface-lms' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Points', 'wpinterface-lms' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $publms_result['by_type'] as $publms_t ) : ?>
					<tr>
						<th scope="row"><?php echo esc_html( (string) $publms_t['label'] ); ?></th>
						<td><?php echo esc_html( number_format_i18n( (int) $publms_t['questions'] ) ); ?></td>
						<td>
							<?php
							if ( (int) ( $publms_t['pending'] ?? 0 ) > 0 && (int) $publms_t['pending'] === (int) $publms_t['questions'] ) {
								esc_html_e( 'Waiting for grading', 'wpinterface-lms' );
							} else {
								/* translators: 1: points scored, 2: points possible. */
								echo esc_html( sprintf( __( '%1$s of %2$s', 'wpinterface-lms' ), View::points( (float) $publms_t['points'] ), View::points( (float) $publms_t['max'] ) ) );
								if ( (int) ( $publms_t['pending'] ?? 0 ) > 0 ) {
									echo ' ' . esc_html__( '(some wait for grading)', 'wpinterface-lms' );
								}
							}
							?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>

	<?php if ( null !== ( $publms_result['questions'][0]['correct'] ?? null ) ) : ?>
		<ol class="publms-result__questions">
			<?php foreach ( $publms_result['questions'] as $publms_q ) : ?>
				<?php
				$publms_mark = null === $publms_q['correct'] || ! empty( $publms_q['pending'] ) ? 'pending' : ( $publms_q['correct'] ? 'right' : ( (float) $publms_q['points'] > 0 ? 'partial' : 'wrong' ) );
				$publms_text = array(
					'right'   => __( 'Correct', 'wpinterface-lms' ),
					'partial' => __( 'Partly correct', 'wpinterface-lms' ),
					'wrong'   => __( 'Incorrect', 'wpinterface-lms' ),
					'pending' => __( 'Waiting for grading', 'wpinterface-lms' ),
				);
				?>
				<li class="publms-result__question is-<?php echo esc_attr( $publms_mark ); ?>">
					<p class="publms-result__question-title"><?php echo esc_html( $publms_q['title'] ); ?></p>
					<p class="publms-result__question-mark">
						<?php
						if ( 'pending' === $publms_mark ) {
							/* translators: 1: "Waiting for grading", 2: points the question is worth. */
							echo esc_html( sprintf( _n( '%1$s, worth %2$s point', '%1$s, worth %2$s points', (int) ceil( (float) $publms_q['max'] ), 'wpinterface-lms' ), $publms_text['pending'], View::points( (float) $publms_q['max'] ) ) );
						} else {
							/* translators: 1: verdict, 2: points, 3: maximum. */
							echo esc_html( sprintf( __( '%1$s, %2$s of %3$s', 'wpinterface-lms' ), $publms_text[ $publms_mark ], View::points( (float) $publms_q['points'] ), View::points( (float) $publms_q['max'] ) ) );
						}
						?>
					</p>
					<?php if ( ! empty( $publms_q['feedback'] ) ) : ?>
						<p class="publms-result__feedback"><?php echo esc_html( (string) $publms_q['feedback'] ); ?></p>
					<?php endif; ?>
					<?php if ( ! empty( $publms_q['explanation'] ) ) : ?>
						<div class="publms-result__explanation"><?php echo wp_kses_post( wpautop( (string) $publms_q['explanation'] ) ); ?></div>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ol>
	<?php endif; ?>

	<p class="publms-result__actions">
		<a class="publms-button publms-button--quiet" href="<?php echo esc_url( (string) get_permalink( $publms['item'] ) ); ?>"><?php esc_html_e( 'Back to the quiz', 'wpinterface-lms' ); ?></a>
		<?php if ( ! $publms_result['passed'] && ! $publms_wait && 0 !== $publms_result['usage']['left'] ) : ?>
			<form method="post" action="<?php echo esc_url( FormHandler::action_url() ); ?>" class="publms-inline-form">
				<?php echo wp_kses( FormHandler::fields( 'publms_quiz_start', (string) get_permalink( $publms['item'] ) ), \PublicLMS\Frontend\Kses::form() ); ?>
				<input type="hidden" name="quiz_id" value="<?php echo esc_attr( (string) $publms['item']->ID ); ?>">
				<button type="submit" class="publms-button publms-button--primary"><?php esc_html_e( 'Try again', 'wpinterface-lms' ); ?></button>
			</form>
		<?php endif; ?>
	</p>
</section>
