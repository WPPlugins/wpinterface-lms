<?php
/**
 * An image answering question: name what each picture shows.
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
<div class="publms-image-answers">
	<?php foreach ( (array) ( $publms_q['options']['choices'] ?? array() ) as $publms_index => $publms_choice ) : ?>
		<label class="publms-image-answers__item">
			<?php if ( ! empty( $publms_choice['image_url'] ) ) : ?>
				<img src="<?php echo esc_url( (string) $publms_choice['image_url'] ); ?>" alt="" loading="lazy">
			<?php endif; ?>
			<span class="screen-reader-text">
				<?php
				/* translators: %s: picture number. */
				echo esc_html( sprintf( __( 'What picture %s shows', 'wpinterface-lms' ), number_format_i18n( (int) $publms_index + 1 ) ) );
				?>
			</span>
			<input type="text" class="publms-input" autocomplete="off" name="<?php echo esc_attr( $publms_name ); ?>[answers][<?php echo esc_attr( (string) $publms_choice['id'] ); ?>]">
		</label>
	<?php endforeach; ?>
</div>
