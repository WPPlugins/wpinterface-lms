<?php
/**
 * The email editor.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Learning\RestApi;

use PublicLMS\Core\Capabilities;
use PublicLMS\Core\Settings\Options;
use PublicLMS\Learning\Emails\CustomEmails;
use PublicLMS\Learning\Emails\EmailTemplates;
use PublicLMS\Learning\Emails\Mailer;
use PublicLMS\RestApi\RestController;

defined( 'ABSPATH' ) || exit;

/**
 * For administrators (plan G2):
 *
 * - GET /emails: every email, whether it is on, its wording (rewritten or built in), its
 *   placeholders;
 * - PUT /emails/{key} (enabled, subject, heading, body, button); DELETE /emails/{key} goes back to
 *   the built-in email;
 * - POST /emails/{key}/preview (wording) returns the email as HTML; POST /emails/{key}/test
 *   sends it to the current user;
 * - the site's own emails (adoption plan R8): GET and POST /custom-emails, PUT and DELETE
 *   /custom-emails/{id}, and POST /custom-emails/preview (wording and event) and
 *   /custom-emails/test, which send or show the email with sample details.
 */
final class EmailsController extends RestController {

	/**
	 * Constructor.
	 *
	 * @param Mailer  $mailer  Mailer.
	 * @param Options $options Settings.
	 */
	public function __construct(
		private readonly Mailer $mailer,
		private readonly Options $options
	) {
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		$admin = self::requires( Capabilities::MANAGE_LMS );
		$key   = '(?P<key>[a-z_]+)';
		register_rest_route(
			self::NAMESPACE,
			'/emails',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'index' ),
				'permission_callback' => $admin,
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/emails/' . $key,
			array(
				array(
					'methods'             => \WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update' ),
					'permission_callback' => $admin,
				),
				array(
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'reset' ),
					'permission_callback' => $admin,
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/emails/' . $key . '/preview',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'preview' ),
				'permission_callback' => $admin,
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/custom-emails',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'custom_index' ),
					'permission_callback' => $admin,
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => fn( \WP_REST_Request $request ) => $this->custom_save( $request, '' ),
					'permission_callback' => $admin,
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/custom-emails/(?P<id>c[a-f0-9]{8})',
			array(
				array(
					'methods'             => \WP_REST_Server::EDITABLE,
					'callback'            => fn( \WP_REST_Request $request ) => $this->custom_save( $request, (string) $request['id'] ),
					'permission_callback' => $admin,
				),
				array(
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => function ( \WP_REST_Request $request ) {
						if ( ! CustomEmails::delete( (string) $request['id'] ) ) {
							return self::not_found( __( 'That email does not exist.', 'wpinterface-lms' ) );
						}
						return $this->custom_index();
					},
					'permission_callback' => $admin,
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/custom-emails/(?P<action>preview|test)',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'custom_try' ),
				'permission_callback' => $admin,
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/emails/' . $key . '/test',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'test' ),
				'permission_callback' => $admin,
			)
		);
	}

	/**
	 * GET /emails.
	 */
	public function index(): \WP_REST_Response {
		$out = array();
		foreach ( EmailTemplates::registry() as $key => $email ) {
			$custom = $this->mailer->editable()->custom( $key );
			$out[]  = array(
				'key'          => $key,
				'label'        => $email['label'],
				'to'           => $email['to'],
				'placeholders' => $email['placeholders'],
				'enabled'      => (bool) $this->options->get( 'emails', $key ),
				'custom'       => null !== $custom,
				'wording'      => $custom ?? EmailTemplates::defaults( $key ),
				'optional'     => in_array( $key, EmailTemplates::OPTIONAL, true ),
			);
		}
		return self::private_response( $out );
	}

	/**
	 * PUT /emails/{key}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function update( \WP_REST_Request $request ) {
		$key = (string) $request['key'];
		if ( ! isset( EmailTemplates::registry()[ $key ] ) ) {
			return self::not_found( __( 'Unknown email.', 'wpinterface-lms' ) );
		}
		if ( null !== $request['enabled'] ) {
			$this->options->update( array( 'emails' => array( $key => (bool) $request['enabled'] ) ) );
		}
		if ( null !== $request['subject'] ) {
			$saved = $this->mailer->editable()->save( $key, (array) $request->get_params() );
			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
		}
		return $this->index();
	}

	/**
	 * DELETE /emails/{key}.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function reset( \WP_REST_Request $request ): \WP_REST_Response {
		$this->mailer->editable()->reset( (string) $request['key'] );
		return $this->index();
	}

	/**
	 * POST /emails/{key}/preview.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function preview( \WP_REST_Request $request ) {
		$key = (string) $request['key'];
		if ( ! isset( EmailTemplates::registry()[ $key ] ) ) {
			return self::not_found( __( 'Unknown email.', 'wpinterface-lms' ) );
		}
		$wording = null;
		if ( null !== $request['subject'] ) {
			$wording = array(
				'subject' => sanitize_text_field( (string) $request['subject'] ),
				'heading' => sanitize_text_field( (string) $request['heading'] ),
				'body'    => sanitize_textarea_field( (string) $request['body'] ),
				'button'  => sanitize_text_field( (string) $request['button'] ),
			);
		}
		return self::private_response( $this->mailer->preview( $key, $wording ) );
	}

	/**
	 * POST /emails/{key}/test.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function test( \WP_REST_Request $request ) {
		$to = wp_get_current_user()->user_email;
		if ( ! $this->mailer->send_test( (string) $request['key'], $to ) ) {
			return new \WP_Error( 'publms_mail', __( 'WordPress could not send the email. Check the site’s email setup.', 'wpinterface-lms' ), array( 'status' => 500 ) );
		}
		return self::private_response( array( 'sent' => $to ) );
	}

	/**
	 * GET /custom-emails: the site's own emails, the events and recipients they can use.
	 */
	public function custom_index(): \WP_REST_Response {
		$events = array();
		foreach ( CustomEmails::events() as $key => $event ) {
			$events[] = array(
				'value'        => $key,
				'label'        => $event['label'],
				'placeholders' => $event['placeholders'],
			);
		}
		$recipients = array();
		foreach ( CustomEmails::recipients() as $key => $label ) {
			$recipients[] = array(
				'value' => $key,
				'label' => $label,
			);
		}
		return self::private_response(
			array(
				'emails'     => CustomEmails::all(),
				'events'     => $events,
				'recipients' => $recipients,
				'max'        => CustomEmails::MAX,
			)
		);
	}

	/**
	 * POST /custom-emails, PUT /custom-emails/{id}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @param string           $id      Existing id ('' for new).
	 * @return \WP_REST_Response|\WP_Error
	 */
	private function custom_save( \WP_REST_Request $request, string $id ) {
		$saved = CustomEmails::save( (array) $request->get_json_params() + (array) $request->get_body_params(), $id );
		return is_wp_error( $saved ) ? $saved : $this->custom_index();
	}

	/**
	 * POST /custom-emails/preview or /custom-emails/test, with the wording and event in the body.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function custom_try( \WP_REST_Request $request ) {
		$email = CustomEmails::clean( array( 'id' => 'c00000000' ) + (array) $request->get_json_params() + (array) $request->get_body_params() );
		if ( null === $email ) {
			return self::bad_request( 'publms_custom_email', __( 'The email could not be read.', 'wpinterface-lms' ) );
		}
		$vars = array( 'name' => wp_get_current_user()->display_name ) + CustomEmails::sample( (string) $email['event'] );
		if ( 'preview' === $request['action'] ) {
			return self::private_response( $this->mailer->render_preview( $email, $vars ) );
		}
		$to               = wp_get_current_user()->user_email;
		$email['subject'] = sprintf(
			/* translators: %s: email subject. */
			__( '[Test] %s', 'wpinterface-lms' ),
			'' !== $email['subject'] ? $email['subject'] : __( '(no subject)', 'wpinterface-lms' )
		);
		if ( ! $this->mailer->send_custom( $to, $email, $vars, 'test' ) ) {
			return new \WP_Error( 'publms_mail', __( 'WordPress could not send the email. Check the site’s email setup.', 'wpinterface-lms' ), array( 'status' => 500 ) );
		}
		return self::private_response( array( 'sent' => $to ) );
	}
}
