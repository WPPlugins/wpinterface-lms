<?php
/**
 * Server render of the enroll button block: see PublicLMS\Frontend\Blocks and templates/blocks/enroll-button.php.
 *
 * @package PublicLMS
 *
 * @var array<string, mixed> $attributes Block attributes.
 * @var WP_Block             $block      Block instance.
 */

defined( 'ABSPATH' ) || exit;

$publms_blocks = \PublicLMS\Frontend\View::blocks();
if ( null !== $publms_blocks ) {
	echo wp_kses( $publms_blocks->render( 'enroll-button', (array) $attributes, $block ), \PublicLMS\Frontend\Kses::html() );
}
