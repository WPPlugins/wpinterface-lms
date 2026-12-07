<?php
/**
 * Email layout. Override by copying to {theme}/wpinterface-lms/emails/layout.php.
 *
 * @package PublicLMS
 * @version 0.6.0
 *
 * @var array{subject: string, body: string, site: string} $args
 */

defined( 'ABSPATH' ) || exit;
?>
<!DOCTYPE html>
<html lang="<?php echo esc_attr( get_bloginfo( 'language' ) ); ?>" dir="<?php echo is_rtl() ? 'rtl' : 'ltr'; ?>">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title><?php echo esc_html( $args['subject'] ); ?></title></head>
<body dir="<?php echo is_rtl() ? 'rtl' : 'ltr'; ?>" style="margin:0;padding:24px;background:#f4f5f7;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;color:#1e1e1e;">
	<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;margin:0 auto;background:#ffffff;border-radius:8px;">
		<tr><td style="padding:28px 32px 8px;font-size:13px;color:#6b7280;"><?php echo esc_html( $args['site'] ); ?></td></tr>
		<tr><td style="padding:0 32px 28px;font-size:15px;line-height:1.6;">
			<?php echo wp_kses_post( $args['body'] ); ?>
		</td></tr>
	</table>
</body>
</html>
