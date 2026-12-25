<?php
/**
 * Dependencies and version of the block's editor script (no build step).
 *
 * @package Performant\WarrantyRegistration
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'dependencies' => array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-server-side-render', 'wp-i18n' ),
	'version'      => PERFWARRANTY_VERSION,
);
