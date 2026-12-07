<?php
/**
 * A multiple choice question: every right answer must be picked.
 *
 * @package PublicLMS
 * @version 0.3.0
 *
 * @var array<string, mixed> $args { question: public question, name: field name prefix }
 */

defined( 'ABSPATH' ) || exit;

$publms_q    = $args['question'];
$publms_name = $args['name'];
?>
<p class="publms-question__hint"><?php esc_html_e( 'Choose every answer that applies.', 'wpinterface-lms' ); ?></p>
<div class="publms-choices">
	<?php foreach ( (array) ( $publms_q['options']['choices'] ?? array() ) as $publms_choice ) : ?>
		<label class="publms-choice">
			<input type="checkbox" name="<?php echo esc_attr( $publms_name ); ?>[choices][]" value="<?php echo esc_attr( (string) $publms_choice['id'] ); ?>">
			<?php if ( ! empty( $publms_choice['image_url'] ) ) : ?>
				<img src="<?php echo esc_url( (string) $publms_choice['image_url'] ); ?>" alt="" loading="lazy">
			<?php endif; ?>
			<span><?php echo esc_html( (string) $publms_choice['text'] ); ?></span>
		</label>
	<?php endforeach; ?>
</div>
