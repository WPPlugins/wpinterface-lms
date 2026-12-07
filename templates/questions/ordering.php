<?php
/**
 * An ordering question: choose what comes at each position.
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
<?php $publms_choices = (array) ( $publms_q['options']['choices'] ?? array() ); ?>
<p class="publms-question__hint"><?php esc_html_e( 'Put the items in order: choose what comes first, second and so on.', 'wpinterface-lms' ); ?></p>
<ol class="publms-ordering">
	<?php foreach ( array_keys( $publms_choices ) as $publms_position ) : ?>
		<li>
			<label class="publms-field">
				<span class="screen-reader-text">
					<?php
					/* translators: %s: position. */
					echo esc_html( sprintf( __( 'Position %s', 'wpinterface-lms' ), number_format_i18n( $publms_position + 1 ) ) );
					?>
				</span>
				<select class="publms-input" name="<?php echo esc_attr( $publms_name ); ?>[order][]">
					<?php foreach ( $publms_choices as $publms_index => $publms_choice ) : ?>
						<option value="<?php echo esc_attr( (string) $publms_choice['id'] ); ?>" <?php selected( $publms_index, $publms_position ); ?>><?php echo esc_html( (string) $publms_choice['text'] ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
		</li>
	<?php endforeach; ?>
</ol>
