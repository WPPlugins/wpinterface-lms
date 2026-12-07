<?php
/**
 * A short answer question.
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
<label class="publms-field">
	<span class="screen-reader-text"><?php esc_html_e( 'Your answer', 'wpinterface-lms' ); ?></span>
	<input type="text" class="publms-input" name="<?php echo esc_attr( $publms_name ); ?>[text]" autocomplete="off">
</label>
