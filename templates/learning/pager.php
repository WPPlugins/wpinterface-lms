<?php
/**
 * Previous, mark complete and next.
 *
 * @package PublicLMS
 * @version 0.3.0
 *
 * @var array<string, mixed> $args { learning: the learning area context }
 */

use PublicLMS\Frontend\FormHandler;

defined( 'ABSPATH' ) || exit;

$publms      = $args['learning'];
$publms_prev = $publms['previous'];
$publms_next = $publms['next'];
$publms_can  = 'lesson' === $publms['type'] && $publms['decision']->granted && null !== $publms['enrollment'] && $publms['enrollment']->grants_access();
$publms_done = 'completed' === $publms['status'];
?>
<nav class="publms-learn__pager" aria-label="<?php esc_attr_e( 'Previous and next', 'wpinterface-lms' ); ?>">
	<div class="publms-learn__pager-prev">
		<?php if ( null !== $publms_prev ) : ?>
			<a class="publms-pager-link" href="<?php echo esc_url( $publms_prev['url'] ); ?>" rel="prev">
				<span class="publms-pager-link__label"><?php esc_html_e( 'Previous', 'wpinterface-lms' ); ?></span>
				<span class="publms-pager-link__title"><?php echo esc_html( $publms_prev['title'] ); ?></span>
			</a>
		<?php endif; ?>
	</div>

	<div class="publms-learn__pager-main">
		<?php if ( $publms_can && ! $publms_done && $publms['manual'] ) : ?>
			<form method="post" action="<?php echo esc_url( FormHandler::action_url() ); ?>" data-wp-on--submit="actions.complete" data-wp-context='<?php echo esc_attr( (string) wp_json_encode( array( 'item' => $publms['item']->ID ) ) ); ?>'>
				<?php echo wp_kses( FormHandler::fields( 'publms_complete' ), \PublicLMS\Frontend\Kses::form() ); ?>
				<input type="hidden" name="item_id" value="<?php echo esc_attr( (string) $publms['item']->ID ); ?>">
				<?php if ( null !== $publms_next ) : ?>
					<input type="hidden" name="next" value="<?php echo esc_url( $publms_next['url'] ); ?>">
				<?php endif; ?>
				<button type="submit" class="publms-button publms-button--primary" data-wp-bind--disabled="state.busy">
					<?php echo null !== $publms_next ? esc_html__( 'Mark complete and continue', 'wpinterface-lms' ) : esc_html__( 'Mark complete', 'wpinterface-lms' ); ?>
				</button>
			</form>
		<?php elseif ( $publms_can && $publms_done ) : ?>
			<p class="publms-learn__done"><?php echo wp_kses( \PublicLMS\Frontend\View::icon( 'check' ), \PublicLMS\Frontend\Kses::svg() ); ?> <?php esc_html_e( 'Completed', 'wpinterface-lms' ); ?></p>
		<?php endif; ?>
	</div>

	<div class="publms-learn__pager-next">
		<?php if ( null !== $publms_next ) : ?>
			<a class="publms-pager-link publms-pager-link--next" href="<?php echo esc_url( $publms_next['url'] ); ?>" rel="next">
				<span class="publms-pager-link__label"><?php esc_html_e( 'Next', 'wpinterface-lms' ); ?></span>
				<span class="publms-pager-link__title"><?php echo esc_html( $publms_next['title'] ); ?></span>
			</a>
		<?php elseif ( null !== $publms['enrollment'] && 'completed' === $publms['enrollment']->status ) : ?>
			<a class="publms-pager-link publms-pager-link--next" href="<?php echo esc_url( (string) get_permalink( $publms['course'] ) ); ?>">
				<span class="publms-pager-link__label"><?php esc_html_e( 'Course completed', 'wpinterface-lms' ); ?></span>
				<span class="publms-pager-link__title"><?php esc_html_e( 'Back to the course page', 'wpinterface-lms' ); ?></span>
			</a>
		<?php endif; ?>
	</div>
</nav>
