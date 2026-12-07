<?php
/**
 * Transactional emails.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Learning\Emails;

use PublicLMS\Content\Meta;
use PublicLMS\Core\Pages;
use PublicLMS\Core\Settings\Options;
use PublicLMS\Frontend\TemplateLoader;
use PublicLMS\Learning\Assignments\Submission;
use PublicLMS\Learning\Community\CommentTypes;
use PublicLMS\Learning\Enrollment;
use PublicLMS\Learning\Quiz\Attempt;

defined( 'ABSPATH' ) || exit;

/**
 * The emails of plan G1: welcome to a course, course completed (with the certificate), a grade
 * for an assignment or a hand-graded quiz, an answer to your question, a new question for the
 * course's instructor. Each can be switched off (emails section); each body is a template in
 * templates/emails/ that themes can override. Sent with wp_mail(), so SMTP plugins apply.
 */
final class Mailer {

	/**
	 * Constructor.
	 *
	 * @param Options        $options   Settings.
	 * @param TemplateLoader $templates Templates.
	 * @param Pages          $pages     The plugin's pages.
	 * @param EmailTemplates $editable  Emails rewritten by staff.
	 */
	public function __construct(
		private readonly Options $options,
		private readonly TemplateLoader $templates,
		private readonly Pages $pages,
		private readonly EmailTemplates $editable = new EmailTemplates()
	) {
	}

	/**
	 * Attach hooks.
	 */
	public function hooks(): void {
		add_action( 'publms_enrolled', array( $this, 'enrolled' ) );
		add_action( 'publms_course_completed', array( $this, 'completed' ), 20 );
		add_action( 'publms_assignment_graded', array( $this, 'assignment_graded' ), 10, 2 );
		add_action( 'publms_attempt_graded', array( $this, 'attempt_graded' ) );
		add_action( 'publms_question_answered', array( $this, 'question_answered' ), 10, 2 );
		add_action( 'publms_question_asked', array( $this, 'question_asked' ), 10, 2 );
	}

	/**
	 * Welcome to a course.
	 *
	 * @param Enrollment $enrollment Enrollment.
	 */
	public function enrolled( Enrollment $enrollment ): void {
		$this->send(
			'enrolled',
			$enrollment->user_id,
			/* translators: %s: course title. */
			sprintf( __( 'Welcome to %s', 'wpinterface-lms' ), get_the_title( $enrollment->course_id ) ),
			array(
				'course' => get_the_title( $enrollment->course_id ),
				'url'    => (string) get_permalink( $enrollment->course_id ),
			)
		);
	}

	/**
	 * Course completed. Runs after the certificate is issued (priority 20).
	 *
	 * @param Enrollment $enrollment Enrollment.
	 */
	public function completed( Enrollment $enrollment ): void {
		$certificate = apply_filters( 'publms_certificate_for_email', null, $enrollment );
		$this->send(
			'completed',
			$enrollment->user_id,
			/* translators: %s: course title. */
			sprintf( __( 'You completed %s', 'wpinterface-lms' ), get_the_title( $enrollment->course_id ) ),
			array(
				'course'      => get_the_title( $enrollment->course_id ),
				'url'         => (string) get_permalink( $enrollment->course_id ),
				'certificate' => is_array( $certificate ) ? (string) ( $certificate['url'] ?? '' ) : '',
				// Adoption plan R11: where to rate the course, for wording that asks for it.
				'review'      => (string) get_permalink( $enrollment->course_id ) . '#publms-reviews',
			)
		);
	}

	/**
	 * An assignment was graded.
	 *
	 * @param Submission $submission Submission.
	 * @param bool       $passed     Passed.
	 */
	public function assignment_graded( Submission $submission, bool $passed ): void {
		$this->send(
			'graded',
			$submission->user_id,
			/* translators: %s: assignment title. */
			sprintf( __( 'Your grade for %s', 'wpinterface-lms' ), get_the_title( $submission->assignment_id ) ),
			array(
				'item'     => get_the_title( $submission->assignment_id ),
				'course'   => get_the_title( $submission->course_id ),
				/* translators: 1: grade, 2: maximum points. */
				'grade'    => sprintf( __( '%1$s of %2$s points', 'wpinterface-lms' ), (string) $submission->grade, (string) ( Meta::settings( $submission->assignment_id )['max_points'] ?? 100 ) ),
				'passed'   => $passed,
				'feedback' => $submission->feedback,
				'url'      => (string) get_permalink( $submission->assignment_id ),
			)
		);
	}

	/**
	 * A quiz with hand-graded answers was graded.
	 *
	 * @param Attempt $attempt Attempt.
	 */
	public function attempt_graded( Attempt $attempt ): void {
		$this->send(
			'graded',
			$attempt->user_id,
			/* translators: %s: quiz title. */
			sprintf( __( 'Your grade for %s', 'wpinterface-lms' ), get_the_title( $attempt->quiz_id ) ),
			array(
				'item'     => get_the_title( $attempt->quiz_id ),
				'course'   => get_the_title( $attempt->course_id ),
				/* translators: %s: percentage. */
				'grade'    => sprintf( __( '%s%%', 'wpinterface-lms' ), (string) $attempt->percent() ),
				'passed'   => $attempt->passed,
				'feedback' => '',
				'url'      => (string) get_permalink( $attempt->quiz_id ),
			)
		);
	}

	/**
	 * Someone answered your question (not sent for your own answers).
	 *
	 * @param int $answer_id   Answer.
	 * @param int $question_id Question.
	 */
	public function question_answered( int $answer_id, int $question_id ): void {
		$answer   = get_comment( $answer_id );
		$question = get_comment( $question_id );
		if ( ! $answer instanceof \WP_Comment || ! $question instanceof \WP_Comment || (int) $answer->user_id === (int) $question->user_id ) {
			return;
		}
		$this->send(
			'qa',
			(int) $question->user_id,
			/* translators: %s: course title. */
			sprintf( __( 'New answer to your question in %s', 'wpinterface-lms' ), get_the_title( (int) $question->comment_post_ID ) ),
			array(
				'course'   => get_the_title( (int) $question->comment_post_ID ),
				'question' => (string) $question->comment_content,
				'answer'   => (string) $answer->comment_content,
				'author'   => (string) $answer->comment_author,
				'url'      => (string) get_permalink( (int) $question->comment_post_ID ),
			)
		);
	}

	/**
	 * A student asked a question: tell the course's author.
	 *
	 * @param int $question_id Question.
	 * @param int $course_id   Course.
	 */
	public function question_asked( int $question_id, int $course_id ): void {
		$question = get_comment( $question_id );
		$author   = (int) get_post_field( 'post_author', $course_id );
		if ( ! $question instanceof \WP_Comment || CommentTypes::QUESTION !== $question->comment_type || $author === (int) $question->user_id ) {
			return;
		}
		$this->send(
			'qa',
			$author,
			/* translators: %s: course title. */
			sprintf( __( 'New question in %s', 'wpinterface-lms' ), get_the_title( $course_id ) ),
			array(
				'course'   => get_the_title( $course_id ),
				'question' => (string) $question->comment_content,
				'answer'   => '',
				'author'   => (string) $question->comment_author,
				'url'      => (string) get_permalink( $course_id ),
			)
		);
	}

	/**
	 * An email as it would be sent with sample details, for the editor's preview.
	 *
	 * @param string                                                                     $key    Email.
	 * @param array{subject: string, heading: string, body: string, button: string}|null $custom Wording to preview, or null for the saved one.
	 * @return array{subject: string, html: string}
	 */
	public function preview( string $key, ?array $custom = null ): array {
		$vars     = EmailTemplates::sample();
		$custom ??= $this->editable->custom( $key ) ?? EmailTemplates::defaults( $key );
		$rendered = EmailTemplates::render( $custom, $vars );
		return array(
			'subject' => $rendered['subject'],
			'html'    => $this->templates->capture(
				'emails/layout',
				array(
					'subject' => $rendered['subject'],
					'body'    => $rendered['body'],
					'site'    => $vars['site'],
				)
			),
		);
	}

	/**
	 * Send the preview of an email to an address.
	 *
	 * @param string $key Email.
	 * @param string $to  Address.
	 */
	public function send_test( string $key, string $to ): bool {
		$preview = $this->preview( $key );
		/* translators: %s: email subject. */
		return wp_mail( $to, wp_specialchars_decode( sprintf( __( '[Test] %s', 'wpinterface-lms' ), $preview['subject'] ) ), $preview['html'], array( 'Content-Type: text/html; charset=UTF-8' ) );
	}

	/**
	 * The editable emails' store.
	 */
	public function editable(): EmailTemplates {
		return $this->editable;
	}

	/**
	 * Render and send one email.
	 *
	 * @param string               $template Template (and on/off setting) name.
	 * @param int                  $user_id  Recipient.
	 * @param string               $subject  Subject.
	 * @param array<string, mixed> $vars     Template variables.
	 */
	public function send( string $template, int $user_id, string $subject, array $vars ): bool {
		$user = get_userdata( $user_id );
		if ( false === $user || '' === $user->user_email || EmailTemplates::opted_out( $user_id, $template ) ) {
			return false;
		}
		return $this->send_to( (string) $user->user_email, (string) $user->display_name, $template, $subject, $vars );
	}

	/**
	 * Render and send one email to an address (e.g. the store's order notices).
	 *
	 * @param string               $to       Address.
	 * @param string               $name     Recipient's name.
	 * @param string               $template Template (and on/off setting) name.
	 * @param string               $subject  Subject.
	 * @param array<string, mixed> $vars     Template variables.
	 */
	public function send_to( string $to, string $name, string $template, string $subject, array $vars ): bool {
		if ( '' === $to || ! $this->options->get( 'emails', $template ) ) {
			return false;
		}
		$vars += array(
			'name'      => $name,
			'site'      => get_bloginfo( 'name' ),
			'dashboard' => $this->pages->url( Pages::DASHBOARD ),
		);

		/**
		 * Filter an email before it is sent. Return null to skip it.
		 *
		 * @since 0.3.0
		 * @param array{to: string, subject: string, template: string, vars: array<string, mixed>}|null $email Email.
		 */
		$email = apply_filters(
			'publms_email',
			array(
				'to'       => $to,
				'subject'  => $subject,
				'template' => $template,
				'vars'     => $vars,
			)
		);
		if ( ! is_array( $email ) ) {
			return false;
		}
		// A version rewritten on LMS → Emails replaces the template file (plan G2).
		$custom = $this->editable->custom( (string) $email['template'] );
		if ( null !== $custom ) {
			$rendered         = EmailTemplates::render( $custom, (array) $email['vars'] );
			$email['subject'] = $rendered['subject'];
			$inner            = $rendered['body'];
		} else {
			/**
			 * Filters the template file of an email (Pro keeps its own under templates/pro/emails/).
			 *
			 * @since 0.7.0
			 * @param string $path     Template path without .php, e.g. "emails/enrolled".
			 * @param string $template Email key.
			 */
			$path  = (string) apply_filters( 'publms_email_template', 'emails/' . str_replace( '_', '-', (string) $email['template'] ), (string) $email['template'] );
			$inner = $this->templates->capture( $path, $email['vars'] );
		}
		$body = $this->templates->capture(
			'emails/layout',
			array(
				'subject' => $email['subject'],
				'body'    => $inner,
				'site'    => $vars['site'],
			)
		);
		return wp_mail( (string) $email['to'], wp_specialchars_decode( (string) $email['subject'] ), $body, $this->headers() );
	}

	/**
	 * Send an email the site wrote itself (adoption plan R8), through the same filter and layout.
	 *
	 * @param string                                                                $to      Address.
	 * @param array{subject: string, heading: string, body: string, button: string} $wording Wording.
	 * @param array<string, mixed>                                                  $vars    Placeholder values.
	 * @param string                                                                $id      The email's id.
	 */
	public function send_custom( string $to, array $wording, array $vars, string $id ): bool {
		$rendered = EmailTemplates::render( $wording, $vars );
		/** This filter is documented in src/Learning/Emails/Mailer.php */
		$email = apply_filters(
			'publms_email',
			array(
				'to'       => $to,
				'subject'  => $rendered['subject'],
				'template' => 'custom_' . $id,
				'vars'     => $vars,
			)
		);
		if ( ! is_array( $email ) || '' === (string) $email['to'] ) {
			return false;
		}
		$body = $this->templates->capture(
			'emails/layout',
			array(
				'subject' => $email['subject'],
				'body'    => $rendered['body'],
				'site'    => (string) ( $vars['site'] ?? get_bloginfo( 'name' ) ),
			)
		);
		return wp_mail( (string) $email['to'], wp_specialchars_decode( (string) $email['subject'] ), $body, $this->headers() );
	}

	/**
	 * An email as it would look, from wording and details.
	 *
	 * @param array{subject: string, heading: string, body: string, button: string} $wording Wording.
	 * @param array<string, mixed>                                                  $vars    Details.
	 * @return array{subject: string, html: string}
	 */
	public function render_preview( array $wording, array $vars ): array {
		$rendered = EmailTemplates::render( $wording, $vars );
		return array(
			'subject' => $rendered['subject'],
			'html'    => $this->templates->capture(
				'emails/layout',
				array(
					'subject' => $rendered['subject'],
					'body'    => $rendered['body'],
					'site'    => (string) ( $vars['site'] ?? get_bloginfo( 'name' ) ),
				)
			),
		);
	}

	/**
	 * The headers every email carries: HTML, and the sender set on LMS → Settings → Emails.
	 *
	 * @return list<string>
	 */
	private function headers(): array {
		$headers = array( 'Content-Type: text/html; charset=UTF-8' );
		$from    = sanitize_email( (string) $this->options->get( 'emails', 'from_email' ) );
		if ( '' !== $from ) {
			$from_name = (string) $this->options->get( 'emails', 'from_name' );
			$headers[] = 'From: ' . ( '' !== $from_name ? str_replace( array( "\r", "\n", '"' ), '', $from_name ) . ' <' . $from . '>' : $from );
		}
		return $headers;
	}
}
