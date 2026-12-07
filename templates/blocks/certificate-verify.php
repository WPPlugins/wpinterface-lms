<?php
/**
 * Certificate verification: a code lookup, and the certificate itself when the code is real.
 *
 * @package PublicLMS
 * @version 0.7.0
 *
 * @var array<string, mixed> $args Blocks::data_certificate_verify().
 */

use PublicLMS\Frontend\View;

defined( 'ABSPATH' ) || exit;

$publms_cert = $args['certificate'];
?>
<form class="publms-verify" method="get" action="<?php echo esc_url( '' !== $args['action'] ? $args['action'] : get_permalink() ); ?>">
	<label class="publms-field">
		<span class="publms-field__label"><?php esc_html_e( 'Certificate code', 'wpinterface-lms' ); ?></span>
		<input type="text" class="publms-input" name="code" value="<?php echo esc_attr( $args['code'] ); ?>" placeholder="K7QF-2M9X-H4TD" autocomplete="off" spellcheck="false">
	</label>
	<button type="submit" class="publms-button"><?php esc_html_e( 'Check code', 'wpinterface-lms' ); ?></button>
</form>

<?php if ( '' !== $args['code'] && null === $publms_cert ) : ?>
	<p class="publms-notice publms-notice--error" role="alert"><?php esc_html_e( 'No certificate has this code. Check it for typing mistakes.', 'wpinterface-lms' ); ?></p>
<?php elseif ( null !== $publms_cert && '' !== (string) ( $publms_cert['replaced_by'] ?? '' ) ) : ?>
	<p class="publms-notice publms-notice--error" role="status">
		<?php
		/* translators: %s: the newer certificate's code. */
		echo esc_html( sprintf( __( 'This certificate was genuine but has been renewed. The current certificate has the code %s.', 'wpinterface-lms' ), (string) $publms_cert['replaced_by'] ) );
		?>
	</p>
<?php elseif ( null !== $publms_cert ) : ?>
	<?php if ( ! empty( $publms_cert['expired'] ) ) : ?>
		<p class="publms-notice publms-notice--error" role="status">
			<?php
			/* translators: %s: date. */
			echo esc_html( sprintf( __( 'This certificate is genuine but expired on %s.', 'wpinterface-lms' ), View::date( (string) $publms_cert['expires_at'] ) ) );
			?>
		</p>
	<?php elseif ( '' !== (string) ( $publms_cert['expires_at'] ?? '' ) ) : ?>
		<p class="publms-notice publms-notice--success" role="status">
			<?php
			/* translators: %s: date. */
			echo esc_html( sprintf( __( 'This certificate is genuine and valid until %s.', 'wpinterface-lms' ), View::date( (string) $publms_cert['expires_at'] ) ) );
			?>
		</p>
	<?php else : ?>
		<p class="publms-notice publms-notice--success" role="status"><?php esc_html_e( 'This certificate is genuine.', 'wpinterface-lms' ); ?></p>
	<?php endif; ?>
	<?php if ( $args['is_owner'] ) : ?>
		<p class="publms-verify__print">
			<button type="button" class="publms-button publms-button--primary" data-publms-print hidden><?php esc_html_e( 'Download PDF', 'wpinterface-lms' ); ?></button>
			<span class="publms-muted" data-publms-print-hint hidden><?php esc_html_e( 'Choose “Save as PDF” as the printer. The certificate fills the page.', 'wpinterface-lms' ); ?></span>
		</p>
	<?php endif; ?>
	<div class="publms-cert-print">
		<?php
		/**
		 * Filter the certificate's markup, e.g. to add a link to a server-made PDF.
		 *
		 * @since 0.6.0
		 * @param string               $html        Markup ('' to draw the design).
		 * @param array<string, mixed> $certificate Certificate.
		 */
		$publms_custom = (string) apply_filters( 'publms_certificate_html', '', $publms_cert );
		if ( '' !== $publms_custom ) {
			echo wp_kses_post( $publms_custom );
		} else {
			View::part(
				'certificate/certificate',
				array(
					'certificate' => $publms_cert,
					'print'       => true,
				)
			);
		}
		?>
	</div>
<?php endif; ?>
