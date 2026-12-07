<?php
/**
 * Questions and answers about a course, each opening in place, with FAQ structured data for
 * search engines.
 *
 * @package PublicLMS
 * @version 1.0.2
 *
 * @var array<string, mixed> $args BlockData::data_course_faq().
 */

defined( 'ABSPATH' ) || exit;

$publms_schema = array(
	'@context'   => 'https://schema.org',
	'@type'      => 'FAQPage',
	'mainEntity' => array(),
);
?>
<section class="publms-faq" aria-labelledby="publms-faq-title">
	<h2 id="publms-faq-title" class="publms-block__title"><?php esc_html_e( 'Frequently asked questions', 'wpinterface-lms' ); ?></h2>
	<div class="publms-faq__list">
		<?php foreach ( (array) $args['pairs'] as $publms_pair ) : ?>
			<?php
			$publms_schema['mainEntity'][] = array(
				'@type'          => 'Question',
				'name'           => (string) $publms_pair['question'],
				'acceptedAnswer' => array(
					'@type' => 'Answer',
					'text'  => wp_strip_all_tags( (string) $publms_pair['answer'] ),
				),
			);
			?>
			<details class="publms-faq__item">
				<summary class="publms-faq__question"><?php echo esc_html( (string) $publms_pair['question'] ); ?></summary>
				<div class="publms-faq__answer"><?php echo wp_kses_post( wpautop( (string) $publms_pair['answer'] ) ); ?></div>
			</details>
		<?php endforeach; ?>
	</div>
</section>
<?php
// Printed in the footer, outside the block's escaped output.
\PublicLMS\Frontend\View::structured_data( $publms_schema );
