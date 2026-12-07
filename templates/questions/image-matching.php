<?php
/**
 * An image matching question: pick the right word for each picture.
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
<div class="publms-matching">
	<?php foreach ( (array) ( $publms_q['options']['lefts'] ?? array() ) as $publms_left ) : ?>
		<label class="publms-matching__row">
			<span class="publms-matching__left">
				<?php if ( ! empty( $publms_left['image_url'] ) ) : ?>
					<img src="<?php echo esc_url( (string) $publms_left['image_url'] ); ?>" alt="<?php echo esc_attr( (string) $publms_left['text'] ); ?>" loading="lazy">
				<?php endif; ?>
				<?php echo esc_html( (string) $publms_left['text'] ); ?>
			</span>
			<select class="publms-input" name="<?php echo esc_attr( $publms_name ); ?>[pairs][<?php echo esc_attr( (string) $publms_left['id'] ); ?>]">
				<option value=""><?php esc_html_e( 'Choose a match', 'wpinterface-lms' ); ?></option>
				<?php foreach ( (array) ( $publms_q['options']['rights'] ?? array() ) as $publms_right ) : ?>
					<option value="<?php echo esc_attr( (string) $publms_right['key'] ); ?>"><?php echo esc_html( (string) $publms_right['text'] ); ?></option>
				<?php endforeach; ?>
			</select>
		</label>
	<?php endforeach; ?>
</div>
