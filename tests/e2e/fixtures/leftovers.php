<?php
/**
 * Test-only: the leftover scan of QUALITY §3.1 for tests/e2e/org/lifecycle.spec.ts. Run with
 * `wp eval-file <this file>`, with the plugin inactive or uninstalled: it uses no plugin code.
 *
 * Prints a JSON list of what still carries our prefix, each as `<where>:<name>`: options and network
 * options, user and post meta keys, cron hooks on any site, Action Scheduler groups, tables, and an
 * uploads folder.
 *
 * @package Performant\WarrantyRegistration
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.NamingConventions.PrefixAllGlobals -- a test-only scan.

global $wpdb;
$perfwarranty_like  = '%' . $wpdb->esc_like( 'perfwarranty' ) . '%';
$perfwarranty_found = array();
$perfwarranty_scan  = static function ( string $where, string $sql ) use ( $wpdb, &$perfwarranty_found ) {
	foreach ( (array) $wpdb->get_col( $sql ) as $name ) {
		$perfwarranty_found[] = $where . ':' . $name;
	}
};

$perfwarranty_sites = is_multisite() ? get_sites(
	array(
		'fields' => 'ids',
		'number' => 0,
	)
) : array( get_current_blog_id() );
foreach ( $perfwarranty_sites as $perfwarranty_site ) {
	if ( is_multisite() ) {
		switch_to_blog( (int) $perfwarranty_site );
	}
	$perfwarranty_scan( 'option', $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $perfwarranty_like ) );
	$perfwarranty_scan( 'postmeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $perfwarranty_like ) );
	wp_cache_delete( 'cron', 'options' );
	foreach ( (array) _get_cron_array() as $perfwarranty_hooks ) {
		foreach ( array_keys( (array) $perfwarranty_hooks ) as $perfwarranty_hook ) {
			if ( false !== strpos( (string) $perfwarranty_hook, 'perfwarranty' ) ) {
				$perfwarranty_found[] = 'cron:' . $perfwarranty_hook;
			}
		}
	}
	// Tables named with this site's prefix: the database also holds other installs' (Plugin Check's `wp_pc_`).
	$perfwarranty_scan( 'table', $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'perfwarranty' ) . '%' ) );
	$perfwarranty_groups = $wpdb->prefix . 'actionscheduler_groups';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $perfwarranty_groups ) ) ) ) {
		$perfwarranty_scan( 'actionscheduler_group', $wpdb->prepare( "SELECT slug FROM {$perfwarranty_groups} WHERE slug LIKE %s", $perfwarranty_like ) );
	}
	if ( is_multisite() ) {
		restore_current_blog();
	}
}
if ( is_multisite() ) {
	$perfwarranty_scan( 'sitemeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s", $perfwarranty_like ) );
}
$perfwarranty_scan( 'usermeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $perfwarranty_like ) );
foreach ( (array) glob( wp_upload_dir( null, false )['basedir'] . '/*perfwarranty*' ) as $perfwarranty_path ) {
	$perfwarranty_found[] = 'uploads:' . basename( (string) $perfwarranty_path );
}

$perfwarranty_found = array_values( array_unique( $perfwarranty_found ) );
sort( $perfwarranty_found );
echo wp_json_encode( $perfwarranty_found );
