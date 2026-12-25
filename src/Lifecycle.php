<?php
/**
 * Install, upgrade and uninstall (CORE C12, SPEC §14, §11).
 *
 * @package Performant\WarrantyRegistration
 */

namespace Performant\WarrantyRegistration;

use Performant\WarrantyRegistration\Registration\Table;

/**
 * Runs versioned migrations keyed on perfwarranty_db_version, sets up and removes each site of a
 * network, and removes what carries our prefix on uninstall unless the site owner chose to keep data.
 * There is no deactivation hook: nothing runs in the background and nothing is removed then (§10, §14).
 */
final class Lifecycle {

	private const VERSION_OPTION = 'perfwarranty_db_version';
	private const KEEP_OPTION    = 'perfwarranty_keep_data';
	private const PREFIX         = 'perfwarranty_';
	private const BATCH          = 100;

	/**
	 * Hook the per-site setup and the site's table removal on multisite.
	 */
	public static function register_hooks(): void {
		// No admin_init: the version read is a query, and other admin screens add none (SPEC §10).
		add_action( 'upgrader_process_complete', array( self::class, 'upgraded' ), 10, 2 );
		add_action( 'wp_initialize_site', array( self::class, 'initialize_site' ), 200 );
		add_filter( 'wpmu_drop_tables', array( self::class, 'drop_tables' ), 10, 2 );
	}

	/**
	 * Activation: set up this site, or every site when activated network-wide.
	 *
	 * @param bool $network_wide Whether the plugin is being network-activated.
	 */
	public static function activate( $network_wide = false ): void {
		if ( is_multisite() && $network_wide ) {
			self::each_site( array( self::class, 'maybe_upgrade' ) );
			return;
		}
		self::maybe_upgrade();
	}

	/**
	 * Upgrade the schema after core updates this plugin, and not after any other.
	 *
	 * @param mixed $upgrader Unused.
	 * @param mixed $options  What was updated: action, type and plugins.
	 */
	public static function upgraded( $upgrader, $options ): void {
		unset( $upgrader );
		if ( ! is_array( $options ) || 'update' !== ( $options['action'] ?? '' ) || 'plugin' !== ( $options['type'] ?? '' ) ) {
			return;
		}
		if ( in_array( plugin_basename( PERFWARRANTY_FILE ), (array) ( $options['plugins'] ?? array() ), true ) ) {
			self::maybe_upgrade();
		}
	}

	/**
	 * Bring this site's schema up to date. On activation, after an update of this plugin, on our own screen and before a submission.
	 */
	public static function maybe_upgrade(): void {
		self::run_migrations( self::migrations() );
	}

	/**
	 * The migrations, keyed by schema version. Each returns true on success.
	 *
	 * @return array<int, callable>
	 */
	public static function migrations(): array {
		return array(
			1 => array( Table::class, 'create' ),
		);
	}

	/**
	 * The schema version this code expects: the highest migration number, or 0.
	 */
	public static function schema_version(): int {
		$keys = array_keys( self::migrations() );
		return $keys ? (int) max( $keys ) : 0;
	}

	/**
	 * Run each migration above the stored version in order, storing each number as it succeeds.
	 * Stops at the first failure, so the next admin visit retries it rather than skipping ahead.
	 *
	 * @param array<int, callable> $migrations Migrations keyed by schema version.
	 */
	public static function run_migrations( array $migrations ): void {
		ksort( $migrations );
		$current = (int) get_option( self::VERSION_OPTION, '0' );
		foreach ( $migrations as $version => $migration ) {
			if ( $version <= $current ) {
				continue;
			}
			if ( true !== call_user_func( $migration ) ) {
				return;
			}
			update_option( self::VERSION_OPTION, (string) $version, false );
		}
	}

	/**
	 * Set up a new site of a network where the plugin is network-active.
	 *
	 * @param \WP_Site $site The new site.
	 */
	public static function initialize_site( $site ): void {
		if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( ! is_plugin_active_for_network( plugin_basename( PERFWARRANTY_FILE ) ) ) {
			return;
		}
		switch_to_blog( (int) $site->blog_id );
		self::maybe_upgrade();
		restore_current_blog();
	}

	/**
	 * Add a deleted site's tables of ours to the ones core drops.
	 *
	 * @param string[] $tables  Table names core will drop.
	 * @param int      $site_id The site being deleted.
	 * @return string[]
	 */
	public static function drop_tables( $tables, $site_id ): array {
		global $wpdb;
		$ours = self::tables_with_prefix( $wpdb->get_blog_prefix( (int) $site_id ) . self::PREFIX );
		return array_values( array_unique( array_merge( (array) $tables, $ours ) ) );
	}

	/**
	 * Uninstall: clean this site, or every site of a network, then the network's own options.
	 */
	public static function uninstall(): void {
		if ( ! is_multisite() ) {
			self::uninstall_site();
			wp_cache_flush();
			return;
		}
		self::each_site( array( self::class, 'uninstall_site' ) );
		self::delete_like( 'sitemeta', 'meta_key', self::PREFIX );
		wp_cache_flush();
	}

	/**
	 * Clean the current site. Keep data keeps the tables and options, never the choice or transients.
	 */
	public static function uninstall_site(): void {
		global $wpdb;
		$keep = '1' === get_option( self::KEEP_OPTION );

		delete_option( self::KEEP_OPTION );
		self::delete_like( 'options', 'option_name', '_transient_' . self::PREFIX );
		self::delete_like( 'options', 'option_name', '_transient_timeout_' . self::PREFIX );
		if ( $keep ) {
			return;
		}
		foreach ( self::tables_with_prefix( $wpdb->prefix . self::PREFIX ) as $table ) {
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange -- uninstall drops our own tables.
		}
		self::delete_like( 'options', 'option_name', self::PREFIX );
	}

	/**
	 * Call a function on every site of the network, in batches.
	 *
	 * @param callable $callback Runs with each site switched in.
	 */
	private static function each_site( callable $callback ): void {
		$offset = 0;
		do {
			$count = 0;
			$ids   = get_sites(
				array(
					'fields' => 'ids',
					'number' => self::BATCH,
					'offset' => $offset,
				)
			);
			foreach ( $ids as $id ) {
				++$count;
				switch_to_blog( (int) $id );
				call_user_func( $callback );
				restore_current_blog();
			}
			$offset += self::BATCH;
		} while ( self::BATCH === $count );
	}

	/**
	 * The tables whose names start with the given prefix.
	 *
	 * @param string $prefix Table name prefix.
	 * @return string[]
	 */
	private static function tables_with_prefix( string $prefix ): array {
		global $wpdb;
		return array_map( 'strval', (array) $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $prefix ) . '%' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the schema, not data: no cache applies.
	}

	/**
	 * Delete rows of a core table whose key starts with the given prefix.
	 *
	 * @param string $table  'options' or 'sitemeta'.
	 * @param string $column 'option_name' or 'meta_key'.
	 * @param string $prefix Key prefix.
	 */
	private static function delete_like( string $table, string $column, string $prefix ): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE %i LIKE %s', $wpdb->$table, $column, $wpdb->esc_like( $prefix ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a prefix delete; wp_cache_flush() follows.
	}
}
