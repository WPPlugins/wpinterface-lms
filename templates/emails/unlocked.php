<?php
/**
 * Email: lessons that opened on a schedule, one digest a day (adoption plan R3). The wording is
 * the email's built-in text from LMS → Emails, filled with the variables below.
 *
 * @package PublicLMS
 * @version 1.0.2
 *
 * @var array<string, mixed> $args The email key (key) and the placeholders it fills.
 */

use PublicLMS\Learning\Emails\EmailTemplates;

defined( 'ABSPATH' ) || exit;

echo wp_kses_post( EmailTemplates::render( EmailTemplates::defaults( (string) $args['key'] ), $args )['body'] );
