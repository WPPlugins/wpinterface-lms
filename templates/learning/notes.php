<?php
/**
 * The student's bookmark and private note on the current item.
 *
 * @package PublicLMS
 * @version 0.6.0
 *
 * @var array<string, mixed> $args { learning: the learning area context }
 */

use PublicLMS\Frontend\FormHandler;
use PublicLMS\Frontend\View;

defined( 'ABSPATH' ) || exit;

$publms      = $args['learning'];
$publms_note = (array) ( $publms['note'] ?? array() );
if ( (int) $publms['user_id'] <= 0 ) {
	return;
}
$publms_item = (int) $publms['item']->ID;
?>
<section class="publms-notes" aria-labelledby="publms-notes-title">
	<div class="publms-notes__head">
		<h2 id="publms-notes-title" class="publms-learn__subtitle"><?php esc_html_e( 'Your notes', 'wpinterface-lms' ); ?></h2>
		<form method="post" action="<?php echo esc_url( FormHandler::action_url() ); ?>">
			<?php echo wp_kses( FormHandler::fields( 'publms_bookmark' ), \PublicLMS\Frontend\Kses::form() ); ?>
			<input type="hidden" name="item_id" value="<?php echo esc_attr( (string) $publms_item ); ?>">
			<input type="hidden" name="bookmark" value="<?php echo empty( $publms_note['bookmarked'] ) ? '1' : '0'; ?>">
			<button type="submit" class="publms-button publms-button--quiet publms-button--small" aria-pressed="<?php echo empty( $publms_note['bookmarked'] ) ? 'false' : 'true'; ?>">
				<?php echo wp_kses( View::icon( empty( $publms_note['bookmarked'] ) ? 'bookmark' : 'saved' ), \PublicLMS\Frontend\Kses::svg() ); ?>
				<?php echo empty( $publms_note['bookmarked'] ) ? esc_html__( 'Bookmark', 'wpinterface-lms' ) : esc_html__( 'Bookmarked', 'wpinterface-lms' ); ?>
			</button>
		</form>
	</div>
	<form class="publms-notes__form" method="post" action="<?php echo esc_url( FormHandler::action_url() ); ?>">
		<?php echo wp_kses( FormHandler::fields( 'publms_note' ), \PublicLMS\Frontend\Kses::form() ); ?>
		<input type="hidden" name="item_id" value="<?php echo esc_attr( (string) $publms_item ); ?>">
		<label class="screen-reader-text" for="publms-note"><?php esc_html_e( 'Note', 'wpinterface-lms' ); ?></label>
		<textarea class="publms-input" id="publms-note" name="note" rows="4" maxlength="20000" placeholder="<?php esc_attr_e( 'Only you can see these notes. Find them later under My Learning → Saved.', 'wpinterface-lms' ); ?>"><?php echo esc_textarea( (string) ( $publms_note['content'] ?? '' ) ); ?></textarea>
		<p class="publms-notes__actions">
			<button type="submit" class="publms-button publms-button--small"><?php esc_html_e( 'Save note', 'wpinterface-lms' ); ?></button>
			<?php if ( '' !== (string) ( $publms_note['updated_at'] ?? '' ) && '' !== (string) ( $publms_note['content'] ?? '' ) ) : ?>
				<span class="publms-learn__muted">
					<?php
					/* translators: %s: date. */
					echo esc_html( sprintf( __( 'Saved %s', 'wpinterface-lms' ), View::date( (string) $publms_note['updated_at'] ) ) );
					?>
				</span>
			<?php endif; ?>
		</p>
	</form>
</section>
