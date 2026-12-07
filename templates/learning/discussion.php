<?php
/**
 * Questions and answers about the current item.
 *
 * @package PublicLMS
 * @version 1.0.0
 *
 * @var array<string, mixed> $args { learning: the learning area context }
 */

use PublicLMS\Core\Terms;
use PublicLMS\Frontend\FormHandler;
use PublicLMS\Frontend\View;
use PublicLMS\Learning\Community\QuestionService;

defined( 'ABSPATH' ) || exit;

$publms         = $args['learning'];
$publms_service = View::service( QuestionService::class );
if ( null === $publms_service ) {
	return;
}
$publms_list = $publms_service->list( (int) $publms['user_id'], (int) $publms['course_id'], (int) $publms['item']->ID );
if ( is_wp_error( $publms_list ) ) {
	return;
}
?>
<section class="publms-discussion" aria-labelledby="publms-discussion-title">
	<details class="publms-discussion__details" <?php echo array() !== $publms_list ? 'open' : ''; ?>>
		<summary>
			<h2 id="publms-discussion-title" class="publms-learn__subtitle">
				<?php
				/* translators: %s: number of questions. */
				echo esc_html( array() === $publms_list ? __( 'Questions and answers', 'wpinterface-lms' ) : sprintf( _n( '%s question and its answers', '%s questions and their answers', count( $publms_list ), 'wpinterface-lms' ), number_format_i18n( count( $publms_list ) ) ) );
				?>
			</h2>
		</summary>

		<?php if ( array() !== $publms_list ) : ?>
			<ol class="publms-discussion__list">
				<?php foreach ( $publms_list as $publms_q ) : ?>
					<li class="publms-discussion__question<?php echo $publms_q['resolved'] ? ' is-resolved' : ''; ?>">
						<p class="publms-discussion__meta">
							<strong><?php echo esc_html( $publms_q['author'] ); ?></strong>
							<span><?php echo esc_html( View::date( $publms_q['date'] ) ); ?></span>
							<?php if ( $publms_q['resolved'] ) : ?>
								<span class="publms-tag"><?php esc_html_e( 'Answered', 'wpinterface-lms' ); ?></span>
							<?php endif; ?>
						</p>
						<div class="publms-discussion__text"><?php echo wp_kses_post( wpautop( $publms_q['text'] ) ); ?></div>
						<?php if ( ! empty( $publms_q['answers'] ) ) : ?>
							<ol class="publms-discussion__answers">
								<?php foreach ( $publms_q['answers'] as $publms_a ) : ?>
									<li class="publms-discussion__answer<?php echo $publms_a['staff'] ? ' is-staff' : ''; ?>">
										<p class="publms-discussion__meta">
											<strong><?php echo esc_html( $publms_a['author'] ); ?></strong>
											<?php if ( $publms_a['staff'] ) : ?>
												<span class="publms-tag"><?php echo esc_html( Terms::label( Terms::INSTRUCTOR, Terms::SINGULAR ) ); ?></span>
											<?php endif; ?>
											<span><?php echo esc_html( View::date( $publms_a['date'] ) ); ?></span>
										</p>
										<div class="publms-discussion__text"><?php echo wp_kses_post( wpautop( $publms_a['text'] ) ); ?></div>
									</li>
								<?php endforeach; ?>
							</ol>
						<?php endif; ?>
						<form method="post" action="<?php echo esc_url( FormHandler::action_url() ); ?>" class="publms-discussion__reply">
							<?php echo wp_kses( FormHandler::fields( 'publms_answer' ), \PublicLMS\Frontend\Kses::form() ); ?>
							<input type="hidden" name="question_id" value="<?php echo esc_attr( (string) $publms_q['id'] ); ?>">
							<label class="publms-field">
								<span class="screen-reader-text"><?php esc_html_e( 'Your reply', 'wpinterface-lms' ); ?></span>
								<textarea class="publms-input" name="text" rows="2" required placeholder="<?php esc_attr_e( 'Write a reply', 'wpinterface-lms' ); ?>"></textarea>
							</label>
							<button type="submit" class="publms-button publms-button--quiet"><?php esc_html_e( 'Reply', 'wpinterface-lms' ); ?></button>
						</form>
					</li>
				<?php endforeach; ?>
			</ol>
		<?php endif; ?>

		<form method="post" action="<?php echo esc_url( FormHandler::action_url() ); ?>" class="publms-discussion__ask">
			<?php echo wp_kses( FormHandler::fields( 'publms_ask' ), \PublicLMS\Frontend\Kses::form() ); ?>
			<input type="hidden" name="course_id" value="<?php echo esc_attr( (string) $publms['course_id'] ); ?>">
			<input type="hidden" name="item_id" value="<?php echo esc_attr( (string) $publms['item']->ID ); ?>">
			<label class="publms-field">
				<span class="publms-field__label"><?php esc_html_e( 'Ask the instructor', 'wpinterface-lms' ); ?></span>
				<textarea class="publms-input" name="text" rows="3" required></textarea>
			</label>
			<button type="submit" class="publms-button"><?php esc_html_e( 'Post question', 'wpinterface-lms' ); ?></button>
		</form>
	</details>
</section>
