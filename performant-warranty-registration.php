<?php
/**
 * Plugin Name:       Performant Warranty Registration
 * Description:       Let customers register what they bought. You keep a searchable list and a CSV export on your own site, and nothing is sent anywhere.
 * Version:           0.1.0
 * Requires at least: 6.8
 * Requires PHP:      8.0
 * Author:            Performant
 * Author URI:        https://performantweb.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       performant-warranty-registration
 *
 * @package Performant\WarrantyRegistration
 */

// This file must parse on old PHP so the requirement check can run: no PHP 8 syntax here.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PERFWARRANTY_VERSION', '0.1.0' );
define( 'PERFWARRANTY_FILE', __FILE__ );
define( 'PERFWARRANTY_DIR', __DIR__ );

require_once __DIR__ . '/src/Requirements.php';

if ( ! Performant\WarrantyRegistration\Requirements::are_met( PHP_VERSION, get_bloginfo( 'version' ) ) ) {
	// The message is translated at display time (translations can't load this early), on the Plugins screen only.
	add_action( 'admin_notices', array( 'Performant\\WarrantyRegistration\\Requirements', 'render_notice' ) );
	return;
}

require_once __DIR__ . '/src/Autoloader.php';
Performant\WarrantyRegistration\Autoloader::register( __DIR__ . '/src' );

register_activation_hook( PERFWARRANTY_FILE, array( 'Performant\\WarrantyRegistration\\Lifecycle', 'activate' ) );

add_action( 'before_woocommerce_init', array( 'Performant\\WarrantyRegistration\\Links\\Orders', 'declare_compatibility' ) );

add_action( 'plugins_loaded', array( Performant\WarrantyRegistration\Plugin::class, 'boot' ) );
