<?php
/**
 * Uninstall: removes the tables, options and transients with our prefix on every site, unless the
 * site owner ticked "Keep data on uninstall" (SPEC §14). The work is in Lifecycle::uninstall().
 *
 * @package Performant\WarrantyRegistration
 */

// This file must parse on old PHP, as the bootstrap does: no PHP 8 syntax here.

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/src/Autoloader.php';
Performant\WarrantyRegistration\Autoloader::register( __DIR__ . '/src' );
Performant\WarrantyRegistration\Lifecycle::uninstall();
