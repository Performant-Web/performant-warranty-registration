<?php
/**
 * Nothing deletes a registration on a timer: no cron event, no Action Scheduler action (SPEC §6
 * Must never 3, §10 "no cron event is registered", §12). Issues that delete rows add their cases here.
 *
 * @package Performant\WarrantyRegistration
 */

namespace Performant\WarrantyRegistration\Tests;

use Performant\WarrantyRegistration\Lifecycle;
use Performant\WarrantyRegistration\Plugin;
use WP_UnitTestCase;

/**
 * Covers the absence of any scheduled job of ours.
 */
class NoAutoDeleteTest extends WP_UnitTestCase {

	public function test_no_cron_event_or_scheduled_action_of_ours(): void {
		Lifecycle::activate( is_multisite() );
		Plugin::boot();
		// Core's own admin_init callbacks send headers and call WordPress.org: keep only ours.
		$this->keep_only_our_callbacks( 'admin_init' );
		do_action( 'init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core's hook, fired as WordPress does.
		do_action( 'admin_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core's hook, fired as WordPress does.

		$ours = array();
		foreach ( (array) _get_cron_array() as $hooks ) {
			foreach ( array_keys( (array) $hooks ) as $hook ) {
				if ( false !== strpos( (string) $hook, 'perfwarranty' ) ) {
					$ours[] = $hook;
				}
			}
		}
		$this->assertSame( array(), $ours, 'cron hooks of ours' );

		if ( function_exists( 'as_get_scheduled_actions' ) ) {
			foreach ( as_get_scheduled_actions( array( 'per_page' => -1 ) ) as $action ) {
				$this->assertStringNotContainsString( 'perfwarranty', $action->get_hook() . ' ' . $action->get_group() );
			}
		}
	}

	/**
	 * Remove every callback on a hook that isn't a static method of our namespace.
	 *
	 * @param string $hook Hook name.
	 */
	private function keep_only_our_callbacks( string $hook ): void {
		global $wp_filter;
		foreach ( $wp_filter[ $hook ]->callbacks ?? array() as $priority => $callbacks ) {
			foreach ( $callbacks as $callback ) {
				$function = $callback['function'];
				$owner    = is_array( $function ) && is_string( $function[0] ) ? $function[0] : '';
				if ( ! str_starts_with( $owner, 'Performant\\WarrantyRegistration\\' ) ) {
					remove_action( $hook, $function, $priority );
				}
			}
		}
	}
}
