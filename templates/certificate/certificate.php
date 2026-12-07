<?php
/**
 * A certificate, drawn from its course's design (plan C2). Themes can override this file or
 * certificate/designed.php.
 *
 * @package PublicLMS
 * @version 0.6.0
 *
 * @var array<string, mixed> $args { certificate: CertificateService shape, print?: bool }
 */

use PublicLMS\Frontend\View;
use PublicLMS\Learning\Certificates\CertificateLayout;
use PublicLMS\Learning\Certificates\CertificateTemplates;

defined( 'ABSPATH' ) || exit;

$publms_cert      = $args['certificate'];
$publms_templates = View::service( CertificateTemplates::class );
if ( $publms_templates instanceof CertificateTemplates ) {
	View::part(
		'certificate/designed',
		array(
			'layout' => $publms_templates->for_course( (int) $publms_cert['course_id'] ),
			'values' => CertificateLayout::values( $publms_cert ),
			'print'  => ! empty( $args['print'] ),
		)
	);
	return;
}
?>
<article class="publms-certificate" aria-label="<?php esc_attr_e( 'Certificate', 'wpinterface-lms' ); ?>">
	<p class="publms-certificate__site"><?php echo esc_html( '' !== $publms_cert['site'] ? $publms_cert['site'] : get_bloginfo( 'name' ) ); ?></p>
	<h2 class="publms-certificate__heading"><?php esc_html_e( 'Certificate of completion', 'wpinterface-lms' ); ?></h2>
	<p class="publms-certificate__name"><?php echo esc_html( $publms_cert['student'] ); ?></p>
	<p class="publms-certificate__course"><?php echo esc_html( $publms_cert['course'] ); ?></p>
	<p><?php echo esc_html( View::date( $publms_cert['completed'] ) . ' · ' . $publms_cert['code'] ); ?></p>
</article>
