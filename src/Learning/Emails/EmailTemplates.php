<?php
/**
 * Editable emails.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Learning\Emails;

use PublicLMS\Core\Terms;

defined( 'ABSPATH' ) || exit;

/**
 * Plan G2: every email the plugin sends, with a version staff can rewrite: a subject, a heading,
 * text and a button label, with {placeholders} for the email's details. Rewritten emails are
 * kept in their own option; an email nobody rewrote uses its template file (themes can still
 * override those). Students can turn off the emails that are not about their own work or money
 * (OPTIONAL).
 */
final class EmailTemplates {

	public const OPTION   = 'publms_email_templates';
	public const OPT_OUT  = '_publms_email_optout';
	public const OPTIONAL = array( 'announcement', 'qa', 'reminder', 'unlocked' );

	/**
	 * Every email: name, who receives it, its placeholders and sample values.
	 *
	 * @return array<string, array{label: string, to: string, placeholders: array<string, string>}>
	 */
	public static function registry(): array {
		$common = array(
			'name' => __( 'Recipient’s name', 'wpinterface-lms' ),
			'site' => __( 'Site name', 'wpinterface-lms' ),
		);
		$emails = array(
			'enrolled'       => array(
				'label'        => __( 'Welcome to a course', 'wpinterface-lms' ),
				'to'           => Terms::label( Terms::STUDENT ),
				'placeholders' => $common + array(
					'course' => __( 'Course title', 'wpinterface-lms' ),
					'url'    => __( 'Course link', 'wpinterface-lms' ),
				),
			),
			'completed'      => array(
				'label'        => __( 'Course completed', 'wpinterface-lms' ),
				'to'           => Terms::label( Terms::STUDENT ),
				'placeholders' => $common + array(
					'course'      => __( 'Course title', 'wpinterface-lms' ),
					'url'         => __( 'Course link', 'wpinterface-lms' ),
					'certificate' => __( 'Certificate link', 'wpinterface-lms' ),
					'review'      => __( 'Link to rate the course', 'wpinterface-lms' ),
				),
			),
			'graded'         => array(
				'label'        => __( 'Work graded', 'wpinterface-lms' ),
				'to'           => Terms::label( Terms::STUDENT ),
				'placeholders' => $common + array(
					'item'     => __( 'Assignment or quiz', 'wpinterface-lms' ),
					'course'   => __( 'Course title', 'wpinterface-lms' ),
					'grade'    => __( 'Grade', 'wpinterface-lms' ),
					'feedback' => __( 'Feedback', 'wpinterface-lms' ),
					'url'      => __( 'Link', 'wpinterface-lms' ),
				),
			),
			'qa'             => array(
				'label'        => __( 'Questions and answers', 'wpinterface-lms' ),
				'to'           => __( 'Student or instructor', 'wpinterface-lms' ),
				'placeholders' => $common + array(
					'course'   => __( 'Course title', 'wpinterface-lms' ),
					'question' => __( 'Question', 'wpinterface-lms' ),
					'answer'   => __( 'Answer', 'wpinterface-lms' ),
					'author'   => __( 'Who wrote it', 'wpinterface-lms' ),
					'url'      => __( 'Link', 'wpinterface-lms' ),
				),
			),
			'announcement'   => array(
				'label'        => __( 'Course announcement', 'wpinterface-lms' ),
				'to'           => Terms::label( Terms::STUDENT ),
				'placeholders' => $common + array(
					'course'  => __( 'Course title', 'wpinterface-lms' ),
					'title'   => __( 'Announcement title', 'wpinterface-lms' ),
					'content' => __( 'Announcement text', 'wpinterface-lms' ),
					'author'  => __( 'Who posted it', 'wpinterface-lms' ),
					'url'     => __( 'Course link', 'wpinterface-lms' ),
				),
			),
			'instructor'     => array(
				'label'        => __( 'Instructor applications', 'wpinterface-lms' ),
				'to'           => __( 'Applicant and administrators', 'wpinterface-lms' ),
				'placeholders' => $common + array( 'url' => __( 'Link', 'wpinterface-lms' ) ),
			),
			'reminder'       => array(
				'label'        => __( 'Reminder after a quiet spell', 'wpinterface-lms' ),
				'to'           => Terms::label( Terms::STUDENT ),
				'placeholders' => $common + array(
					'course' => __( 'Course title', 'wpinterface-lms' ),
					'days'   => __( 'Days without progress', 'wpinterface-lms' ),
					'url'    => __( 'Course link', 'wpinterface-lms' ),
				),
			),
			'unlocked'       => array(
				'label'        => __( 'New lessons are open', 'wpinterface-lms' ),
				'to'           => Terms::label( Terms::STUDENT ),
				'placeholders' => $common + array(
					'items' => __( 'The lessons that opened, one per line', 'wpinterface-lms' ),
					'count' => __( 'How many opened', 'wpinterface-lms' ),
					'url'   => __( 'Link to the first one', 'wpinterface-lms' ),
				),
			),
			'order_receipt'  => array(
				'label'        => __( 'Receipt and payment instructions', 'wpinterface-lms' ),
				'to'           => __( 'Buyer', 'wpinterface-lms' ),
				'placeholders' => $common + array(
					'number' => __( 'Order number', 'wpinterface-lms' ),
					'total'  => __( 'Total', 'wpinterface-lms' ),
					'method' => __( 'Payment method', 'wpinterface-lms' ),
					'url'    => __( 'Receipt link', 'wpinterface-lms' ),
				),
			),
			'order_refunded' => array(
				'label'        => __( 'Refund', 'wpinterface-lms' ),
				'to'           => __( 'Buyer', 'wpinterface-lms' ),
				'placeholders' => $common + array(
					'number' => __( 'Order number', 'wpinterface-lms' ),
					'amount' => __( 'Amount refunded', 'wpinterface-lms' ),
				),
			),
			'order_admin'    => array(
				'label'        => __( 'New order (to the store)', 'wpinterface-lms' ),
				'to'           => __( 'Store', 'wpinterface-lms' ),
				'placeholders' => $common + array(
					'number' => __( 'Order number', 'wpinterface-lms' ),
					'buyer'  => __( 'Buyer', 'wpinterface-lms' ),
					'email'  => __( 'Buyer’s email', 'wpinterface-lms' ),
					'total'  => __( 'Total', 'wpinterface-lms' ),
					'admin'  => __( 'Order link (admin)', 'wpinterface-lms' ),
				),
			),
		);

		/**
		 * Filter the editable emails. Pro adds its own.
		 *
		 * @since 0.6.0
		 * @param array<string, array<string, mixed>> $emails Emails by key.
		 */
		return (array) apply_filters( 'publms_email_registry', $emails );
	}

	/**
	 * The built-in wording of an email, as a starting point for rewriting it.
	 *
	 * @param string $key Email.
	 * @return array{subject: string, heading: string, body: string, button: string}
	 */
	public static function defaults( string $key ): array {
		$defaults = array(
			'enrolled'       => array( __( 'Welcome to {course}', 'wpinterface-lms' ), __( 'Welcome to {course}', 'wpinterface-lms' ), __( 'Hi {name}, you are enrolled. Start whenever you like; your progress is saved as you go.', 'wpinterface-lms' ), __( 'Start learning', 'wpinterface-lms' ) ),
			'completed'      => array( __( 'You completed {course}', 'wpinterface-lms' ), __( 'Congratulations, {name}!', 'wpinterface-lms' ), __( 'You completed {course}. Your certificate is ready: {certificate}', 'wpinterface-lms' ), __( 'Go to the course', 'wpinterface-lms' ) ),
			'graded'         => array( __( 'Your grade for {item}', 'wpinterface-lms' ), __( '{item} was graded', 'wpinterface-lms' ), __( "Hi {name}, your work on {item} in {course} was graded: {grade}.\n\n{feedback}", 'wpinterface-lms' ), __( 'See the details', 'wpinterface-lms' ) ),
			'qa'             => array( __( 'News about a question in {course}', 'wpinterface-lms' ), __( 'Questions in {course}', 'wpinterface-lms' ), __( "{author} wrote:\n\n{answer}\n\nThe question: {question}", 'wpinterface-lms' ), __( 'Open the discussion', 'wpinterface-lms' ) ),
			'announcement'   => array( __( '{course}: {title}', 'wpinterface-lms' ), '{title}', "{content}\n\n{author}", __( 'Go to the course', 'wpinterface-lms' ) ),
			'instructor'     => array( __( 'About teaching on {site}', 'wpinterface-lms' ), __( 'Teaching on {site}', 'wpinterface-lms' ), __( 'Hi {name}, there is news about an application to teach on {site}.', 'wpinterface-lms' ), __( 'Open', 'wpinterface-lms' ) ),
			'reminder'       => array( __( 'Pick up {course} where you left off', 'wpinterface-lms' ), __( 'Ready to continue?', 'wpinterface-lms' ), __( 'Hi {name}, it has been {days} days since your last step in {course}. Your progress is saved, so you can continue right where you stopped.', 'wpinterface-lms' ), __( 'Continue the course', 'wpinterface-lms' ) ),
			'unlocked'       => array( __( 'New lessons are open for you', 'wpinterface-lms' ), __( 'New lessons are open', 'wpinterface-lms' ), __( "Hi {name}, these opened for you:\n\n{items}", 'wpinterface-lms' ), __( 'Open the first one', 'wpinterface-lms' ) ),
			'order_receipt'  => array( __( 'Your receipt for order #{number}', 'wpinterface-lms' ), __( 'Thanks for order #{number}', 'wpinterface-lms' ), __( 'Hi {name}, thank you. Total: {total}, paid with {method}.', 'wpinterface-lms' ), __( 'View your order', 'wpinterface-lms' ) ),
			'order_refunded' => array( __( 'Refund for order #{number}', 'wpinterface-lms' ), __( 'We refunded {amount}', 'wpinterface-lms' ), __( 'Hi {name}, we sent a refund of {amount} for order #{number}. It can take a few days to show on your statement.', 'wpinterface-lms' ), '' ),
			'order_admin'    => array( __( 'New order #{number}: {total}', 'wpinterface-lms' ), __( 'New order #{number}', 'wpinterface-lms' ), __( '{buyer} ({email}) placed an order for {total}.', 'wpinterface-lms' ), __( 'Open the order', 'wpinterface-lms' ) ),
		);
		/**
		 * Filters the built-in wording of the editable emails (Pro adds its emails'), as
		 * [subject, heading, body, button] by key.
		 *
		 * @since 0.7.0
		 * @param array<string, array{0: string, 1: string, 2: string, 3: string}> $defaults Wording.
		 */
		$defaults = (array) apply_filters( 'publms_email_defaults', $defaults );
		$row      = $defaults[ $key ] ?? array( '', '', '', '' );
		return array(
			'subject' => $row[0],
			'heading' => $row[1],
			'body'    => $row[2],
			'button'  => $row[3],
		);
	}

	/**
	 * Sample details for previews and test emails.
	 *
	 * @return array<string, string>
	 */
	public static function sample(): array {
		return array(
			'name'        => wp_get_current_user()->display_name,
			'site'        => get_bloginfo( 'name' ),
			'course'      => __( 'Photography Masterclass', 'wpinterface-lms' ),
			'url'         => home_url( '/' ),
			'certificate' => home_url( '/verify-certificate/?code=K7QF-2M9X-H4TD' ),
			'item'        => __( 'Shoot a portrait', 'wpinterface-lms' ),
			'grade'       => __( '18 of 20 points', 'wpinterface-lms' ),
			'feedback'    => __( 'Lovely light. Watch the background next time.', 'wpinterface-lms' ),
			'question'    => __( 'Which lens do you recommend?', 'wpinterface-lms' ),
			'answer'      => __( 'A 50 mm prime is a great start.', 'wpinterface-lms' ),
			'author'      => __( 'Sam Lee', 'wpinterface-lms' ),
			'title'       => __( 'Live session moved to Friday', 'wpinterface-lms' ),
			'content'     => __( 'Same time, same link. See you there!', 'wpinterface-lms' ),
			'number'      => '1042',
			'total'       => '$49.00',
			'method'      => __( 'Card', 'wpinterface-lms' ),
			'amount'      => '$49.00',
			'buyer'       => __( 'Alex Morgan', 'wpinterface-lms' ),
			'email'       => 'alex@example.com',
			'admin'       => admin_url( 'admin.php?page=publms-orders' ),
			'days'        => '14',
			'items'       => __( 'Lesson 3: Light and shadow (Photography Masterclass)', 'wpinterface-lms' ),
			'count'       => '1',
			'review'      => home_url( '/#publms-reviews' ),
		);
	}

	/**
	 * The rewritten version of an email, or null.
	 *
	 * @param string $key Email.
	 * @return array{subject: string, heading: string, body: string, button: string}|null
	 */
	public function custom( string $key ): ?array {
		$all = get_option( self::OPTION, array() );
		$row = is_array( $all ) ? ( $all[ $key ] ?? null ) : null;
		return is_array( $row ) ? self::clean( $row ) : null;
	}

	/**
	 * Save a rewritten email.
	 *
	 * @param string               $key   Email.
	 * @param array<string, mixed> $input subject, heading, body, button.
	 * @return array{subject: string, heading: string, body: string, button: string}|\WP_Error
	 */
	public function save( string $key, array $input ) {
		if ( ! isset( self::registry()[ $key ] ) ) {
			return new \WP_Error( 'publms_not_found', __( 'Unknown email.', 'wpinterface-lms' ), array( 'status' => 404 ) );
		}
		$clean = self::clean( $input );
		if ( '' === $clean['subject'] || '' === $clean['body'] ) {
			return new \WP_Error( 'publms_email_empty', __( 'An email needs a subject and some text.', 'wpinterface-lms' ), array( 'status' => 400 ) );
		}
		$all         = get_option( self::OPTION, array() );
		$all         = is_array( $all ) ? $all : array();
		$all[ $key ] = $clean;
		update_option( self::OPTION, $all, false );
		return $clean;
	}

	/**
	 * Go back to the built-in email.
	 *
	 * @param string $key Email.
	 */
	public function reset( string $key ): void {
		$all = get_option( self::OPTION, array() );
		if ( is_array( $all ) && isset( $all[ $key ] ) ) {
			unset( $all[ $key ] );
			update_option( self::OPTION, $all, false );
		}
	}

	/**
	 * A rewritten email's subject and body with the placeholders filled in (escaped).
	 *
	 * @param array{subject: string, heading: string, body: string, button: string} $custom Rewritten email.
	 * @param array<string, mixed>                                                  $vars   Email details.
	 * @return array{subject: string, body: string}
	 */
	public static function render( array $custom, array $vars ): array {
		$fill = static function ( string $text, bool $html ) use ( $vars ): string {
			return (string) preg_replace_callback(
				'/\{([a-z_]+)\}/',
				static function ( array $m ) use ( $vars, $html ): string {
					$value = $vars[ $m[1] ] ?? null;
					if ( ! is_scalar( $value ) ) {
						return $m[0];
					}
					return $html ? esc_html( (string) $value ) : (string) $value;
				},
				$text
			);
		};
		$body = '';
		if ( '' !== $custom['heading'] ) {
			$body .= '<h1 style="font-size:20px;margin:0 0 12px;">' . $fill( esc_html( $custom['heading'] ), true ) . '</h1>';
		}
		$body .= wpautop( $fill( esc_html( $custom['body'] ), true ) );
		$link  = (string) ( $vars['url'] ?? ( $vars['admin'] ?? '' ) );
		if ( '' !== $custom['button'] && '' !== $link ) {
			$body .= '<p><a href="' . esc_url( $link ) . '" style="display:inline-block;background:#1d4ed8;color:#ffffff;padding:10px 18px;border-radius:6px;text-decoration:none;">' . $fill( esc_html( $custom['button'] ), true ) . '</a></p>';
		}
		return array(
			'subject' => wp_strip_all_tags( $fill( $custom['subject'], false ) ),
			'body'    => $body,
		);
	}

	/**
	 * Whether a user turned an email off.
	 *
	 * @param int    $user_id User.
	 * @param string $key     Email.
	 */
	public static function opted_out( int $user_id, string $key ): bool {
		if ( ! in_array( $key, self::OPTIONAL, true ) ) {
			return false;
		}
		$off = get_user_meta( $user_id, self::OPT_OUT, true );
		return is_array( $off ) && in_array( $key, $off, true );
	}

	/**
	 * Save a user's choices: the optional emails they want.
	 *
	 * @param int          $user_id User.
	 * @param list<string> $wanted  Optional emails to keep.
	 */
	public static function set_preferences( int $user_id, array $wanted ): void {
		update_user_meta( $user_id, self::OPT_OUT, array_values( array_diff( self::OPTIONAL, $wanted ) ) );
	}

	/**
	 * Clean rewritten email fields.
	 *
	 * @param array<string, mixed> $input Fields.
	 * @return array{subject: string, heading: string, body: string, button: string}
	 */
	private static function clean( array $input ): array {
		return array(
			'subject' => mb_substr( sanitize_text_field( (string) ( $input['subject'] ?? '' ) ), 0, 200 ),
			'heading' => mb_substr( sanitize_text_field( (string) ( $input['heading'] ?? '' ) ), 0, 200 ),
			'body'    => mb_substr( sanitize_textarea_field( (string) ( $input['body'] ?? '' ) ), 0, 5000 ),
			'button'  => mb_substr( sanitize_text_field( (string) ( $input['button'] ?? '' ) ), 0, 60 ),
		);
	}
}
