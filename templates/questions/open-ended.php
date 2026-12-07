<?php
/**
 * An open ended question, graded by the instructor.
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
<?php
$publms_min = (int) ( $publms_q['options']['min_words'] ?? 0 );
$publms_max = (int) ( $publms_q['options']['max_words'] ?? 0 );
if ( $publms_min > 0 || $publms_max > 0 ) :
	?>
	<p class="publms-question__hint">
		<?php
		if ( $publms_min > 0 && $publms_max > 0 ) {
			/* translators: 1: minimum words, 2: maximum words. */
			echo esc_html( sprintf( __( 'Write between %1$s and %2$s words.', 'wpinterface-lms' ), number_format_i18n( $publms_min ), number_format_i18n( $publms_max ) ) );
		} elseif ( $publms_min > 0 ) {
			/* translators: %s: minimum words. */
			echo esc_html( sprintf( __( 'Write at least %s words.', 'wpinterface-lms' ), number_format_i18n( $publms_min ) ) );
		} else {
			/* translators: %s: maximum words. */
			echo esc_html( sprintf( __( 'Write up to %s words.', 'wpinterface-lms' ), number_format_i18n( $publms_max ) ) );
		}
		?>
	</p>
<?php endif; ?>
<label class="publms-field">
	<span class="screen-reader-text"><?php esc_html_e( 'Your answer', 'wpinterface-lms' ); ?></span>
	<textarea class="publms-input" rows="6" name="<?php echo esc_attr( $publms_name ); ?>[text]"></textarea>
</label>
