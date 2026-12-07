<?php
/**
 * Email: instructor applications (to managers) and decisions (to applicants).
 *
 * @package PublicLMS
 * @version 0.6.0
 *
 * @var array{name: string, site: string, url: string, note: string, approved?: bool, applicant?: string} $args
 */

defined( 'ABSPATH' ) || exit;

// Mail clients ignore logical CSS properties: the quote's rule goes on the side text starts.
$publms_start = is_rtl() ? 'right' : 'left';

$publms_button = static function ( string $url, string $label ): void {
	printf( '<p><a href="%1$s" style="display:inline-block;background:#1d4ed8;color:#ffffff;padding:10px 18px;border-radius:6px;text-decoration:none;">%2$s</a></p>', esc_url( $url ), esc_html( $label ) );
};

if ( isset( $args['applicant'] ) ) :
	?>
	<h1 style="font-size:20px;margin:0 0 12px;"><?php echo esc_html( sprintf( /* translators: %s: applicant's name. */ __( '%s applied to teach', 'wpinterface-lms' ), $args['applicant'] ) ); ?></h1>
	<?php if ( '' !== $args['note'] ) : ?>
		<blockquote style="margin:0 0 16px;padding-<?php echo esc_attr( $publms_start ); ?>:12px;border-<?php echo esc_attr( $publms_start ); ?>:3px solid #ccc;"><?php echo wp_kses_post( wpautop( $args['note'] ) ); ?></blockquote>
	<?php endif; ?>
	<?php $publms_button( $args['url'], __( 'Review the application', 'wpinterface-lms' ) ); ?>
<?php elseif ( ! empty( $args['approved'] ) ) : ?>
	<h1 style="font-size:20px;margin:0 0 12px;"><?php esc_html_e( 'Welcome aboard', 'wpinterface-lms' ); ?></h1>
	<p><?php echo esc_html( sprintf( /* translators: 1: name, 2: site name. */ __( 'Hi %1$s, you can now create and teach courses on %2$s.', 'wpinterface-lms' ), $args['name'], $args['site'] ) ); ?></p>
	<?php $publms_button( $args['url'], __( 'Create your first course', 'wpinterface-lms' ) ); ?>
<?php else : ?>
	<h1 style="font-size:20px;margin:0 0 12px;"><?php esc_html_e( 'About your application', 'wpinterface-lms' ); ?></h1>
	<p><?php echo esc_html( sprintf( /* translators: 1: name, 2: site name. */ __( 'Hi %1$s, thank you for applying to teach on %2$s. We are not able to accept your application this time.', 'wpinterface-lms' ), $args['name'], $args['site'] ) ); ?></p>
	<?php if ( '' !== $args['note'] ) : ?>
		<blockquote style="margin:0 0 16px;padding-<?php echo esc_attr( $publms_start ); ?>:12px;border-<?php echo esc_attr( $publms_start ); ?>:3px solid #ccc;"><?php echo wp_kses_post( wpautop( $args['note'] ) ); ?></blockquote>
	<?php endif; ?>
<?php endif; ?>
