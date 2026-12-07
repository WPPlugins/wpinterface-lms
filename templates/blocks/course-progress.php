<?php
/**
 * Course progress block (enrolled students only).
 *
 * @package PublicLMS
 * @version 0.3.0
 *
 * @var array<string, mixed> $args Blocks::data_course_progress().
 */

defined( 'ABSPATH' ) || exit;

$publms_s = $args['summary'];
?>
<p class="publms-progress__label" id="publms-progress-<?php echo esc_attr( (string) $args['enrollment']->course_id ); ?>">
	<?php
	/* translators: 1: items done, 2: items in the course. */
	echo esc_html( sprintf( __( 'Your progress: %1$s of %2$s done', 'wpinterface-lms' ), number_format_i18n( (int) $publms_s['done'] ), number_format_i18n( (int) $publms_s['total'] ) ) );
	?>
</p>
<span class="publms-meter" role="progressbar" aria-labelledby="publms-progress-<?php echo esc_attr( (string) $args['enrollment']->course_id ); ?>" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo esc_attr( (string) $publms_s['percent'] ); ?>">
	<span class="publms-meter__fill" style="--publms-fill:<?php echo esc_attr( (string) $publms_s['percent'] ); ?>%"></span>
</span>
