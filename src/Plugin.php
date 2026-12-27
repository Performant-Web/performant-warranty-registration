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
		add_action( 'init', array( Form\Block::class, 'register' ) );
		add_action( 'init', array( Form\Shortcode::class, 'register' ) );
		add_action( 'rest_api_init', array( Form\Submit::class, 'register_route' ) );
		add_action( 'admin_post_nopriv_perfwarranty_submit', array( Form\Submit::class, 'handle_post' ) );
		add_action( 'admin_post_perfwarranty_submit', array( Form\Submit::class, 'handle_post' ) );
		add_action( 'perfwarranty_registered', array( Mail\Receipt::class, 'send' ) );
		add_action( 'perfwarranty_registered', array( Mail\OwnerNotice::class, 'send' ) );

		add_action( 'admin_menu', array( Admin\ListScreen::class, 'register_menu' ) );
		Status\Header::register();
		Status\Insights::register();
		Admin\SettingsPanel::register();
		Admin\TermsForm::register();
		Admin\DetailScreen::register();
		Admin\Certificate::register();
		Admin\Diagnostics::register();
		Export\Csv::register();
		add_filter( 'wp_privacy_personal_data_exporters', array( Privacy\Exporter::class, 'register' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( Privacy\Eraser::class, 'register' ) );
		add_action( 'admin_init', array( Privacy\PolicyText::class, 'register' ) );

		/**
		 * Fires once the plugin has booted.
		 */
		do_action( 'perfwarranty_loaded' );
	}
}
