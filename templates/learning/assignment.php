<?php
/**
 * An assignment: the brief, the student's latest submission with its grade, and the form.
 *
 * @package PublicLMS
 * @version 1.0.2
 *
 * @var array<string, mixed> $args { learning: the learning area context }
 */

use PublicLMS\Frontend\FormHandler;
use PublicLMS\Frontend\View;
use PublicLMS\Learning\Assignments\Submission;
use PublicLMS\Learning\Assignments\SubmissionRepository;
use PublicLMS\Learning\Assignments\SubmissionService;

defined( 'ABSPATH' ) || exit;

$publms          = $args['learning'];
$publms_settings = $publms['settings'];
$publms_user     = (int) $publms['user_id'];
$publms_store    = View::service( SubmissionRepository::class );
$publms_service  = View::service( SubmissionService::class );
$publms_latest   = null !== $publms_store && $publms_user > 0 ? $publms_store->latest( $publms_user, (int) $publms['item']->ID ) : null;
$publms_passed   = null !== $publms_latest && Submission::GRADED === $publms_latest->status && null !== $publms_latest->grade && $publms_latest->grade >= (float) $publms_settings['passing_points'];
$publms_can_send = null !== $publms['enrollment'] && $publms['enrollment']->grants_access() && ( null === $publms_latest || ( ! empty( $publms_settings['allow_resubmit'] ) && ! $publms_passed ) );
$publms_due      = '';
if ( $publms_settings['due_days'] > 0 && null !== $publms['enrollment'] ) {
	$publms_due = (string) wp_date( (string) get_option( 'date_format' ), (int) strtotime( $publms['enrollment']->enrolled_at . ' UTC' ) + (int) $publms_settings['due_days'] * DAY_IN_SECONDS );
}
$publms_types = implode( ', ', array_filter( array_map( 'trim', explode( ',', (string) $publms_settings['file_types'] ) ) ) );
?>
<div class="publms-learn__content entry-content">
	<?php
	while ( have_posts() ) {
		the_post();
		the_content();
	}
	?>
</div>

<dl class="publms-facts">
	<div><dt><?php esc_html_e( 'Points', 'wpinterface-lms' ); ?></dt><dd><?php echo esc_html( number_format_i18n( (int) $publms_settings['max_points'] ) ); ?></dd></div>
	<div><dt><?php esc_html_e( 'Points to pass', 'wpinterface-lms' ); ?></dt><dd><?php echo esc_html( number_format_i18n( (int) $publms_settings['passing_points'] ) ); ?></dd></div>
	<?php if ( '' !== $publms_due ) : ?>
		<div><dt><?php esc_html_e( 'Due', 'wpinterface-lms' ); ?></dt><dd><?php echo esc_html( $publms_due ); ?></dd></div>
	<?php endif; ?>
</dl>

<?php if ( null !== $publms_latest ) : ?>
	<section class="publms-submission" aria-labelledby="publms-submission-title">
		<h2 id="publms-submission-title" class="publms-learn__subtitle"><?php esc_html_e( 'Your submission', 'wpinterface-lms' ); ?></h2>
		<p class="publms-submission__status">
			<?php
			if ( Submission::GRADED !== $publms_latest->status ) {
				/* translators: %s: date. */
				echo esc_html( sprintf( __( 'Submitted on %s. Waiting for grading.', 'wpinterface-lms' ), View::date( $publms_latest->submitted_at ) ) );
			} else {
				/* translators: 1: grade, 2: maximum points. */
				echo esc_html( sprintf( __( 'Graded: %1$s of %2$s points.', 'wpinterface-lms' ), View::points( (float) $publms_latest->grade ), number_format_i18n( (int) $publms_settings['max_points'] ) ) );
				echo ' ' . esc_html( $publms_passed ? __( 'You passed.', 'wpinterface-lms' ) : __( 'Not passed yet.', 'wpinterface-lms' ) );
			}
			?>
		</p>
		<?php if ( '' !== $publms_latest->feedback ) : ?>
			<blockquote class="publms-submission__feedback"><?php echo wp_kses_post( wpautop( $publms_latest->feedback ) ); ?></blockquote>
		<?php endif; ?>
		<?php if ( '' !== $publms_latest->content ) : ?>
			<div class="publms-submission__content"><?php echo wp_kses_post( wpautop( esc_html( $publms_latest->content ) ) ); ?></div>
		<?php endif; ?>
		<?php if ( array() !== $publms_latest->attachments && null !== $publms_service ) : ?>
			<ul class="publms-submission__files">
				<?php foreach ( $publms_latest->attachments as $publms_index => $publms_file ) : ?>
					<li>
						<a href="<?php echo esc_url( $publms_service->file_url( $publms_latest, (int) $publms_index, $publms_user ) ); ?>">
							<?php echo wp_kses( View::icon( 'file' ), \PublicLMS\Frontend\Kses::svg() ); ?>
							<?php echo esc_html( (string) $publms_file['name'] ); ?>
						</a>
						<span class="publms-submission__size"><?php echo esc_html( size_format( (int) $publms_file['size'] ) ); ?></span>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	</section>
<?php endif; ?>

<?php if ( $publms_can_send ) : ?>
	<form class="publms-assignment-form" method="post" enctype="multipart/form-data" action="<?php echo esc_url( FormHandler::action_url() ); ?>">
		<?php echo wp_kses( FormHandler::fields( 'publms_assignment' ), \PublicLMS\Frontend\Kses::form() ); ?>
		<input type="hidden" name="assignment_id" value="<?php echo esc_attr( (string) $publms['item']->ID ); ?>">
		<h2 class="publms-learn__subtitle"><?php echo null === $publms_latest ? esc_html__( 'Submit your work', 'wpinterface-lms' ) : esc_html__( 'Submit again', 'wpinterface-lms' ); ?></h2>
		<?php if ( ! empty( $publms_settings['allow_text'] ) ) : ?>
			<label class="publms-field">
				<span class="publms-field__label"><?php esc_html_e( 'Your answer', 'wpinterface-lms' ); ?></span>
				<textarea class="publms-input" name="content" rows="8"></textarea>
			</label>
		<?php endif; ?>
		<?php if ( ! empty( $publms_settings['allow_files'] ) && $publms_settings['max_files'] > 0 ) : ?>
			<label class="publms-field">
				<span class="publms-field__label"><?php echo esc_html( _n( 'File', 'Files', (int) $publms_settings['max_files'], 'wpinterface-lms' ) ); ?></span>
				<input type="file" class="publms-input" name="files[]" <?php echo $publms_settings['max_files'] > 1 ? 'multiple' : ''; ?> accept="<?php echo esc_attr( implode( ',', array_map( static fn( string $ext ): string => '.' . $ext, array_filter( array_map( 'trim', explode( ',', (string) $publms_settings['file_types'] ) ) ) ) ) ); ?>">
				<span class="publms-field__help">
					<?php
					/* translators: 1: number of files, 2: size in megabytes, 3: file types. */
					echo esc_html( sprintf( __( 'Up to %1$s, %2$s MB each. Types: %3$s.', 'wpinterface-lms' ), sprintf( _n( '%s file', '%s files', (int) $publms_settings['max_files'], 'wpinterface-lms' ), number_format_i18n( (int) $publms_settings['max_files'] ) ), number_format_i18n( (int) $publms_settings['max_file_mb'] ), $publms_types ) );
					?>
				</span>
			</label>
		<?php endif; ?>
		<p><button type="submit" class="publms-button publms-button--primary"><?php esc_html_e( 'Submit work', 'wpinterface-lms' ); ?></button></p>
	</form>
<?php endif; ?>
