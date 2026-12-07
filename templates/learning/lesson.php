<?php
/**
 * A lesson: its live session, its video, its content and its downloads.
 *
 * @package PublicLMS
 * @version 1.0.2
 *
 * @var array<string, mixed> $args { learning: the learning area context }
 */

use PublicLMS\Frontend\View;

defined( 'ABSPATH' ) || exit;

$publms          = $args['learning'];
$publms_settings = $publms['settings'];
$publms_video    = '';
// Adoption plan R2: a lesson plays a video (as before), plays audio, or shows a PDF.
$publms_kind    = (string) ( $publms_settings['media_type'] ?? 'video' );
$publms_source  = 'video' === $publms_kind ? (string) ( $publms_settings['video_source'] ?? 'none' ) : 'none';
$publms_files_s = View::service( \PublicLMS\Learning\LessonFiles::class );
// A Media Library file of this lesson, given like its downloads (signed in protected lessons).
$publms_file_url = static function ( int $id ) use ( $publms, $publms_files_s ): string {
	if ( $id <= 0 ) {
		return '';
	}
	return $publms_files_s instanceof \PublicLMS\Learning\LessonFiles ? $publms_files_s->url( (int) $publms['item']->ID, $id, get_current_user_id() ) : (string) wp_get_attachment_url( $id );
};
if ( 'self' === $publms_source ) {
	$publms_src = $publms_settings['video_id'] > 0 ? (string) wp_get_attachment_url( (int) $publms_settings['video_id'] ) : (string) $publms_settings['video_url'];
	if ( '' !== $publms_src ) {
		$publms_video = wp_video_shortcode( array( 'src' => $publms_src ) );
	}
} elseif ( 'none' !== $publms_source && '' !== (string) $publms_settings['video_url'] ) {
	// YouTube, Vimeo and other embeds go through WordPress's own oEmbed.
	$publms_video = \PublicLMS\Frontend\View::embed( (string) $publms_settings['video_url'] );
	if ( '' === $publms_video ) {
		// Adoption plan I10: the embed could not be loaded (a private video, an unknown service or
		// a network problem). Say so and link to it rather than leave an empty frame.
		$publms_video = sprintf(
			'<p class="publms-learn__embed-fallback">%1$s <a href="%2$s" target="_blank" rel="noopener">%3$s</a></p>',
			esc_html__( 'The video could not be shown here.', 'wpinterface-lms' ),
			esc_url( (string) $publms_settings['video_url'] ),
			esc_html__( 'Open it in a new tab', 'wpinterface-lms' )
		);
	}
}

// Live session (plan L10): the join button opens 15 minutes before the start, until the end.
$publms_live = $publms['live'] ?? null;
if ( is_array( $publms_live ) ) :
	$publms_now    = time();
	$publms_open   = $publms_now >= $publms_live['start'] - 15 * MINUTE_IN_SECONDS && $publms_now <= $publms_live['end'];
	$publms_over   = $publms_now > $publms_live['end'];
	$publms_format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
	?>
	<section class="publms-live<?php echo $publms_open ? ' is-open' : ''; ?><?php echo $publms_over ? ' is-over' : ''; ?>" aria-labelledby="publms-live-title">
		<?php echo wp_kses( View::icon( 'video' ), \PublicLMS\Frontend\Kses::svg() ); ?>
		<div class="publms-live__text">
			<h2 id="publms-live-title" class="publms-live__title">
				<?php
				if ( $publms_over ) {
					esc_html_e( 'This live session has ended', 'wpinterface-lms' );
				} elseif ( $publms_open ) {
					esc_html_e( 'Live now', 'wpinterface-lms' );
				} else {
					esc_html_e( 'Live session', 'wpinterface-lms' );
				}
				?>
			</h2>
			<p class="publms-live__when">
				<time datetime="<?php echo esc_attr( gmdate( 'c', $publms_live['start'] ) ); ?>"><?php echo esc_html( wp_date( $publms_format, $publms_live['start'] ) ); ?></time>
				<?php
				/* translators: %s: length in minutes. */
				echo esc_html( ' · ' . sprintf( _n( '%s minute', '%s minutes', (int) $publms_live['minutes'], 'wpinterface-lms' ), number_format_i18n( (int) $publms_live['minutes'] ) ) );
				?>
				<span class="publms-learn__muted"><?php echo esc_html( wp_timezone_string() ); ?></span>
			</p>
		</div>
		<div class="publms-live__actions">
			<?php if ( ! $publms_over && '' !== (string) ( $publms_live['host_url'] ?? '' ) ) : ?>
				<a class="publms-button" href="<?php echo esc_url( (string) $publms_live['host_url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Start as host', 'wpinterface-lms' ); ?></a>
			<?php endif; ?>
			<?php if ( $publms_open && '' !== $publms_live['url'] ) : ?>
				<a class="publms-button publms-button--primary" href="<?php echo esc_url( $publms_live['url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Join the session', 'wpinterface-lms' ); ?></a>
			<?php elseif ( ! $publms_over ) : ?>
				<a class="publms-button" href="<?php echo esc_url( add_query_arg( 'publms_ics', (int) $publms['item']->ID, home_url( '/' ) ) ); ?>"><?php esc_html_e( 'Add to calendar', 'wpinterface-lms' ); ?></a>
				<p class="publms-learn__muted publms-live__note"><?php esc_html_e( 'The join link appears here 15 minutes before the start.', 'wpinterface-lms' ); ?></p>
			<?php endif; ?>
		</div>
	</section>
<?php endif; ?>

<?php if ( '' !== $publms_video ) : ?>
	<figure class="publms-learn__video"><?php echo wp_kses( $publms_video, \PublicLMS\Frontend\Kses::media() ); ?></figure>
	<?php
	// Pro (plan E9): how much of the video must be watched before completing the lesson.
	$publms_watch = $publms['watch'] ?? null;
	if ( is_array( $publms_watch ) ) :
		?>
		<p class="publms-watch<?php echo $publms_watch['percent'] >= $publms_watch['required'] ? ' is-done' : ''; ?>" data-publms-watch="<?php echo esc_attr( (string) wp_json_encode( $publms_watch ) ); ?>" aria-live="polite">
			<span class="publms-watch__bar" aria-hidden="true"><span style="--publms-fill:<?php echo esc_attr( (string) min( 100, (int) $publms_watch['percent'] ) ); ?>%"></span></span>
			<span class="publms-watch__text">
				<?php
				/* translators: 1: percent required, 2: percent watched. */
				echo esc_html( sprintf( __( 'Watch at least %1$d%% of the video to complete this lesson. Watched: %2$d%%.', 'wpinterface-lms' ), (int) $publms_watch['required'], (int) $publms_watch['percent'] ) );
				?>
			</span>
		</p>
	<?php endif; ?>
<?php endif; ?>

<?php
// A protected upload chosen as the lesson's audio, PDF or transcript wins over a Media Library
// file: it is only ever given through a link signed for this viewer (demo QA S1).
$publms_protected = static function ( string $given_as ) use ( $publms, $publms_files_s ): string {
	$row = \PublicLMS\Learning\LessonFiles::private_for( (int) $publms['item']->ID, $given_as );
	return null !== $row && $publms_files_s instanceof \PublicLMS\Learning\LessonFiles ? $publms_files_s->url( (int) $publms['item']->ID, $row['id'], get_current_user_id() ) : '';
};
if ( 'audio' === $publms_kind ) :
	$publms_audio = $publms_protected( 'audio' );
	if ( '' === $publms_audio ) {
		$publms_audio = (int) $publms_settings['audio_id'] > 0 ? $publms_file_url( (int) $publms_settings['audio_id'] ) : (string) $publms_settings['audio_url'];
	}
	if ( '' !== $publms_audio ) :
		?>
		<figure class="publms-learn__audio">
			<audio controls preload="metadata" src="<?php echo esc_url( $publms_audio ); ?>" aria-label="<?php echo esc_attr( get_the_title( $publms['item'] ) ); ?>"></audio>
		</figure>
		<?php
	endif;
elseif ( 'document' === $publms_kind ) :
	$publms_doc = $publms_protected( 'document' );
	if ( '' === $publms_doc ) {
		$publms_doc = $publms_file_url( (int) $publms_settings['document_id'] );
	}
	if ( '' !== $publms_doc ) :
		?>
		<figure class="publms-learn__document">
			<iframe src="<?php echo esc_url( $publms_doc ); ?>" title="<?php echo esc_attr( get_the_title( $publms['item'] ) ); ?>" loading="lazy"></iframe>
			<figcaption><a href="<?php echo esc_url( $publms_doc ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open the document in a new tab', 'wpinterface-lms' ); ?></a></figcaption>
		</figure>
		<?php
	endif;
endif;

// A transcript of the video or audio, as text, a file, or both (adoption plan R2). No tabs.
$publms_transcript      = (string) ( $publms_settings['transcript'] ?? '' );
$publms_transcript_file = $publms_protected( 'transcript' );
if ( '' === $publms_transcript_file ) {
	$publms_transcript_file = $publms_file_url( (int) ( $publms_settings['transcript_id'] ?? 0 ) );
}
if ( '' !== $publms_transcript || '' !== $publms_transcript_file ) :
	?>
	<details class="publms-learn__transcript">
		<summary><?php esc_html_e( 'Transcript', 'wpinterface-lms' ); ?></summary>
		<?php if ( '' !== $publms_transcript ) : ?>
			<div class="publms-learn__transcript-text"><?php echo wp_kses_post( wpautop( esc_html( $publms_transcript ) ) ); ?></div>
		<?php endif; ?>
		<?php if ( '' !== $publms_transcript_file ) : ?>
			<p><a href="<?php echo esc_url( $publms_transcript_file ); ?>" download><?php esc_html_e( 'Download the transcript', 'wpinterface-lms' ); ?></a></p>
		<?php endif; ?>
	</details>
<?php endif; ?>

<div class="publms-learn__content entry-content">
	<?php
	while ( have_posts() ) {
		the_post();
		the_content();
	}
	?>
</div>

<?php
// Downloads (plan B14): the attachments list, plus the single attachment of older lessons. In
// protected lessons the links are signed for this viewer (ADR 0010).
$publms_files    = \PublicLMS\Learning\LessonFiles::files( (int) $publms['item']->ID );
$publms_private  = array_values( array_filter( \PublicLMS\Learning\LessonFiles::private_files( (int) $publms['item']->ID ), static fn( array $row ): bool => 'download' === $row['use'] ) );
$publms_download = View::service( \PublicLMS\Learning\LessonFiles::class );
if ( array() !== $publms_files || ( array() !== $publms_private && $publms_download instanceof \PublicLMS\Learning\LessonFiles ) ) :
	?>
	<section class="publms-learn__downloads" aria-labelledby="publms-downloads-title">
		<h2 id="publms-downloads-title" class="publms-learn__subtitle"><?php esc_html_e( 'Downloads', 'wpinterface-lms' ); ?></h2>
		<ul>
			<?php foreach ( $publms_files as $publms_file ) : ?>
				<?php $publms_path = get_attached_file( $publms_file->ID ); ?>
				<li>
					<a href="<?php echo esc_url( $publms_download instanceof \PublicLMS\Learning\LessonFiles ? $publms_download->url( (int) $publms['item']->ID, (int) $publms_file->ID, get_current_user_id() ) : (string) wp_get_attachment_url( $publms_file->ID ) ); ?>" download>
						<?php echo wp_kses( View::icon( 'file' ), \PublicLMS\Frontend\Kses::svg() ); ?>
						<span><?php echo esc_html( get_the_title( $publms_file ) ); ?></span>
					</a>
					<?php if ( is_string( $publms_path ) && is_readable( $publms_path ) ) : ?>
						<span class="publms-learn__muted"><?php echo esc_html( strtoupper( (string) pathinfo( $publms_path, PATHINFO_EXTENSION ) ) . ' · ' . size_format( (int) filesize( $publms_path ) ) ); ?></span>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
			<?php
			// Protected uploads (ADR 0010): outside the Media Library, always through a signed link.
			foreach ( $publms_download instanceof \PublicLMS\Learning\LessonFiles ? $publms_private : array() as $publms_row ) :
				?>
				<li>
					<a href="<?php echo esc_url( $publms_download->url( (int) $publms['item']->ID, $publms_row['id'], get_current_user_id() ) ); ?>" download>
						<?php echo wp_kses( View::icon( 'file' ), \PublicLMS\Frontend\Kses::svg() ); ?>
						<span><?php echo esc_html( (string) pathinfo( $publms_row['name'], PATHINFO_FILENAME ) ); ?></span>
					</a>
					<span class="publms-learn__muted"><?php echo esc_html( strtoupper( (string) pathinfo( $publms_row['name'], PATHINFO_EXTENSION ) ) . ' · ' . size_format( $publms_row['size'] ) ); ?></span>
				</li>
			<?php endforeach; ?>
		</ul>
	</section>
<?php endif; ?>
