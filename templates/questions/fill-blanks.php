<?php
/**
 * A fill in the blanks question.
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
$publms_parts = preg_split( '/(\{\{\s*[A-Za-z0-9_-]{1,20}\s*\}\})/', (string) ( $publms_q['options']['text'] ?? '' ), -1, PREG_SPLIT_DELIM_CAPTURE );
$publms_blank = 0;
?>
<p class="publms-blanks">
	<?php
	foreach ( (array) $publms_parts as $publms_part ) {
		if ( 1 === preg_match( '/^\{\{\s*([A-Za-z0-9_-]{1,20})\s*\}\}$/', (string) $publms_part, $publms_match ) ) {
			++$publms_blank;
			printf(
				'<label class="publms-blanks__blank"><span class="screen-reader-text">%1$s</span><input type="text" class="publms-input" autocomplete="off" name="%2$s"></label>',
				/* translators: %s: blank number. */
				esc_html( sprintf( __( 'Blank %s', 'wpinterface-lms' ), number_format_i18n( $publms_blank ) ) ),
				esc_attr( $publms_name . '[blanks][' . $publms_match[1] . ']' )
			);
		} else {
			echo esc_html( (string) $publms_part );
		}
	}
	?>
</p>
