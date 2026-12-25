<?php
/**
 * Constants PHPStan can't see (defined by WordPress at runtime).
 *
 * @package Performant\WarrantyRegistration
 */

define( 'WP_UNINSTALL_PLUGIN', 'performant-warranty-registration/performant-warranty-registration.php' );

// WooCommerce is optional, so PHPStan has no copy of it: the one class Links\Orders names.
if ( ! class_exists( 'WC_Order' ) ) {
	// phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound, Generic.Classes.OpeningBraceSameLine
	class WC_Order {
		public function get_edit_order_url(): string {
			return '';
		}
	}
}
