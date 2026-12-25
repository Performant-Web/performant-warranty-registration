<?php
/**
 * Plugin entry point.
 *
 * @package Performant\WarrantyRegistration
 */

namespace Performant\WarrantyRegistration;

/**
 * Wires the components together on plugins_loaded. Components are added as they're built (SPEC §9, ROADMAP).
 */
final class Plugin {

	/**
	 * Whether boot() has run.
	 *
	 * @var bool
	 */
	private static bool $booted = false;

	/**
	 * Hook everything up, once.
	 */
	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		Lifecycle::register_hooks();
		add_action( 'init', array( Form\Renderer::class, 'register_style' ) );

		/**
		 * Fires once the plugin has booted.
		 */
		do_action( 'perfwarranty_loaded' );
	}
}
