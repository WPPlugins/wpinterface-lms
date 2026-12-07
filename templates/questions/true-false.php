<?php
/**
 * A true or false question.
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
<div class="publms-choices publms-choices--inline">
	<label class="publms-choice"><input type="radio" name="<?php echo esc_attr( $publms_name ); ?>[value]" value="1"> <span><?php esc_html_e( 'True', 'wpinterface-lms' ); ?></span></label>
	<label class="publms-choice"><input type="radio" name="<?php echo esc_attr( $publms_name ); ?>[value]" value="0"> <span><?php esc_html_e( 'False', 'wpinterface-lms' ); ?></span></label>
</div>
