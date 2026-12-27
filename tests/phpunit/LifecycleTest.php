<?php
/**
 * Lifecycle: migrations, activation, uninstall and multisite (SPEC §14, §11, §12 F8).
 *
 * @package Performant\WarrantyRegistration
 */

namespace Performant\WarrantyRegistration\Tests;

use Performant\WarrantyRegistration\Admin\ListScreen;
use Performant\WarrantyRegistration\Form\Submit;
use Performant\WarrantyRegistration\Lifecycle;
use Performant\WarrantyRegistration\Registration\Table;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- tests plant and inspect tables.

/**
 * Covers Lifecycle.
 */
class LifecycleTest extends WP_UnitTestCase {

	/**
	 * Tables planted by a test, dropped in tear_down.
	 *
	 * @var string[]
	 */
	private array $planted = array();

	/**
	 * Sites created by a test, deleted in tear_down.
	 *
	 * @var int[]
	 */
	private array $sites = array();

	public function set_up(): void {
		parent::set_up();
		// Real tables: SHOW TABLES doesn't list the temporary ones the test suite makes instead.
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		delete_option( 'perfwarranty_db_version' );
	}

	/**
	 * A CREATE or DROP TABLE commits the test's transaction, so what it planted is removed and committed here.
	 */
	public function tear_down(): void {
		global $wpdb;
		foreach ( $this->sites as $site ) {
			wp_delete_site( $site );
		}
		foreach ( $this->planted as $table ) {
			$wpdb->query( "DROP TABLE IF EXISTS `{$table}`" );
		}
		foreach ( array( 'perfwarranty_settings', 'perfwarranty_db_version', 'perfwarranty_keep_data', 'perfwarranty_last_mail_error', 'other_perfwarranty_x' ) as $option ) {
			delete_option( $option );
		}
		if ( is_multisite() ) {
			delete_site_option( 'perfwarranty_network' );
		}
		$wpdb->query( 'COMMIT' );
		parent::tear_down();
	}

	private function create_site(): int {
		$site          = (int) self::factory()->blog->create();
		$this->sites[] = $site;
		return $site;
	}

	private function plant_table( string $name ): void {
		global $wpdb;
		$this->planted[] = $name;
		$wpdb->query( "CREATE TABLE IF NOT EXISTS `{$name}` ( id INT )" );
	}

	private function table_exists( string $name ): bool {
		global $wpdb;
		return $name === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $name ) ) );
	}

	/**
	 * Migrations that count their runs.
	 *
	 * @param array<int, bool> $results Result of each migration, by number.
	 * @param array<int, int>  $runs    Run counts, by number.
	 * @return array<int, callable>
	 */
	private function counting( array $results, array &$runs ): array {
		$migrations = array();
		foreach ( $results as $number => $result ) {
			$runs[ $number ]       = 0;
			$migrations[ $number ] = static function () use ( $number, $result, &$runs ) {
				++$runs[ $number ];
				return $result;
			};
		}
		return $migrations;
	}

	public function test_runs_each_pending_migration_once_and_stores_the_last(): void {
		$runs       = array();
		$migrations = $this->counting( array( 1 => true, 2 => true ), $runs ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		Lifecycle::run_migrations( $migrations );
		$this->assertSame( '2', get_option( 'perfwarranty_db_version' ) );
		$this->assertSame( array( 1 => 1, 2 => 1 ), $runs ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

		Lifecycle::run_migrations( $migrations );
		$this->assertSame( array( 1 => 1, 2 => 1 ), $runs, 'a second call runs none' ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
	}

	public function test_runs_only_migrations_above_the_stored_version(): void {
		update_option( 'perfwarranty_db_version', '1', false );
		$runs = array();
		Lifecycle::run_migrations( $this->counting( array( 1 => true, 2 => true ), $runs ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$this->assertSame( array( 1 => 0, 2 => 1 ), $runs ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$this->assertSame( '2', get_option( 'perfwarranty_db_version' ) );
	}

	public function test_stops_at_the_first_failed_migration(): void {
		$runs = array();
		Lifecycle::run_migrations( $this->counting( array( 1 => true, 2 => false, 3 => true ), $runs ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$this->assertSame( '1', get_option( 'perfwarranty_db_version' ) );
		$this->assertSame( 0, $runs[3] );
	}

	public function test_no_upgrade_runs_on_admin_init(): void {
		Lifecycle::register_hooks();
		$this->assertFalse( has_action( 'admin_init', array( Lifecycle::class, 'maybe_upgrade' ) ) );
	}

	public function test_upgrades_after_this_plugin_is_updated_and_not_another(): void {
		delete_option( 'perfwarranty_db_version' );
		$other = array(
			'action'  => 'update',
			'type'    => 'plugin',
			'plugins' => array( 'other/other.php' ),
		);
		Lifecycle::upgraded( null, $other );
		$this->assertFalse( get_option( 'perfwarranty_db_version' ) );
		$ours = array_merge( $other, array( 'plugins' => array( plugin_basename( PERFWARRANTY_FILE ) ) ) );
		Lifecycle::upgraded( null, $ours );
		$this->assertSame( '1', get_option( 'perfwarranty_db_version' ) );
	}

	/**
	 * A valid submission, for the submit path.
	 *
	 * @return array<string,mixed>
	 */
	private function valid_post(): array {
		return array(
			'model'         => 'X1',
			'serial'        => 'SN-LC-1',
			'purchase_date' => '2024-01-02',
			'dealer'        => 'Shop',
			'name'          => 'Ann',
			'email'         => 'ann@example.com',
			'ack'           => '1',
		);
	}

	/**
	 * A submission on a site whose schema is behind upgrades it first (SPEC §14, §10).
	 */
	public function test_a_submit_upgrades_a_schema_that_is_behind(): void {
		$this->planted[] = Table::name();
		delete_option( 'perfwarranty_db_version' );
		Submit::process( $this->valid_post() );
		$this->assertSame( (string) Lifecycle::schema_version(), get_option( 'perfwarranty_db_version' ) );
		$this->assertTrue( $this->table_exists( Table::name() ) );
	}

	/**
	 * Our own screen upgrades a schema that is behind before it loads (SPEC §14, §10).
	 */
	public function test_our_screen_upgrades_a_schema_that_is_behind(): void {
		$this->planted[] = Table::name();
		$admin           = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );
		delete_option( 'perfwarranty_db_version' );
		$_SERVER['REQUEST_METHOD'] = 'GET';

		ListScreen::load();

		unset( $_SERVER['REQUEST_METHOD'] );
		$this->assertSame( (string) Lifecycle::schema_version(), get_option( 'perfwarranty_db_version' ) );
		$this->assertTrue( $this->table_exists( Table::name() ) );
	}

	public function test_the_schema_version_is_the_highest_migration(): void {
		$this->assertSame( 1, Lifecycle::schema_version() );
	}

	public function test_the_version_option_is_not_autoloaded(): void {
		Lifecycle::run_migrations( array( 1 => '__return_true' ) );
		wp_cache_delete( 'alloptions', 'options' );
		$this->assertArrayNotHasKey( 'perfwarranty_db_version', wp_load_alloptions() );
	}

	public function test_activate_makes_no_request_and_prints_nothing(): void {
		$requests = array();
		add_filter(
			'pre_http_request',
			static function ( $pre, $args, $url ) use ( &$requests ) {
				$requests[] = $url;
				return $pre;
			},
			10,
			3
		);
		ob_start();
		Lifecycle::activate( false );
		Lifecycle::activate( true );
		$this->assertSame( '', ob_get_clean() );
		$this->assertSame( array(), $requests );
	}

	private function plant_site_data( string $keep ): string {
		global $wpdb;
		update_option( 'perfwarranty_settings', array( 'a' => 1 ) );
		update_option( 'perfwarranty_db_version', '1', false );
		update_option( 'perfwarranty_keep_data', $keep );
		update_option( 'other_perfwarranty_x', 'stays' );
		update_option( 'perfwarranty_last_mail_error', array( 'which' => 'receipt' ), false );
		set_transient( 'perfwarranty_test', 'x', HOUR_IN_SECONDS );
		set_transient( 'perfwarranty_rl_abc', array( 'count' => 1 ), HOUR_IN_SECONDS );
		set_transient( 'perfwarranty_turned_away', array( 'hour' => 'x' ), HOUR_IN_SECONDS );
		set_transient( 'perfwarranty_insights', array( 'total' => 1 ), HOUR_IN_SECONDS );
		$table = $wpdb->prefix . 'perfwarranty_test';
		$this->plant_table( $table );
		return $table;
	}

	public function test_uninstall_removes_ours_and_leaves_others(): void {
		$table = $this->plant_site_data( '0' );
		Lifecycle::uninstall();
		$this->assertFalse( $this->table_exists( $table ) );
		foreach ( array( 'perfwarranty_settings', 'perfwarranty_db_version', 'perfwarranty_keep_data', 'perfwarranty_last_mail_error' ) as $option ) {
			$this->assertFalse( get_option( $option ), $option );
		}
		$this->assertFalse( get_transient( 'perfwarranty_test' ) );
		$this->assertFalse( get_transient( 'perfwarranty_rl_abc' ) );
		$this->assertFalse( get_transient( 'perfwarranty_turned_away' ) );
		$this->assertFalse( get_transient( 'perfwarranty_insights' ) );
		$this->assertSame( 'stays', get_option( 'other_perfwarranty_x' ) );
	}

	public function test_uninstall_with_keep_data_keeps_the_data_not_the_choice(): void {
		$table = $this->plant_site_data( '1' );
		Lifecycle::uninstall();
		$this->assertTrue( $this->table_exists( $table ) );
		$this->assertSame( array( 'a' => 1 ), get_option( 'perfwarranty_settings' ) );
		$this->assertSame( '1', get_option( 'perfwarranty_db_version' ) );
		$this->assertFalse( get_option( 'perfwarranty_keep_data' ) );
		$this->assertFalse( get_transient( 'perfwarranty_test' ) );
		$this->assertFalse( get_transient( 'perfwarranty_insights' ) );
	}

	/**
	 * Uninstall on a network cleans every site and the network's options.
	 *
	 * @group ms-required
	 */
	public function test_uninstall_cleans_every_site_of_a_network(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		global $wpdb;
		$sites = array( get_current_blog_id(), $this->create_site(), $this->create_site() );
		foreach ( $sites as $site ) {
			switch_to_blog( $site );
			update_option( 'perfwarranty_settings', 'x' );
			$this->plant_table( $wpdb->prefix . 'perfwarranty_test' );
			restore_current_blog();
		}
		update_site_option( 'perfwarranty_network', 'x' );

		Lifecycle::uninstall();

		foreach ( $sites as $site ) {
			switch_to_blog( $site );
			$this->assertFalse( get_option( 'perfwarranty_settings' ), "site {$site} option" );
			$this->assertFalse( $this->table_exists( $wpdb->prefix . 'perfwarranty_test' ), "site {$site} table" );
			restore_current_blog();
		}
		$this->assertFalse( get_site_option( 'perfwarranty_network' ) );
	}

	/**
	 * Deleting a site drops its tables of ours and no other site's.
	 *
	 * @group ms-required
	 */
	public function test_a_deleted_site_drops_its_own_tables_only(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		global $wpdb;
		$one = $this->create_site();
		$two = $this->create_site();
		$this->plant_table( $wpdb->get_blog_prefix( $one ) . 'perfwarranty_test' );
		$this->plant_table( $wpdb->get_blog_prefix( $two ) . 'perfwarranty_test' );

		$tables = apply_filters( 'wpmu_drop_tables', array(), $one ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core's filter, applied as wp_uninitialize_site() does.

		$this->assertContains( $wpdb->get_blog_prefix( $one ) . 'perfwarranty_test', $tables );
		$this->assertNotContains( $wpdb->get_blog_prefix( $two ) . 'perfwarranty_test', $tables );
	}

	/**
	 * A new site of a network gets its table, a deleted site loses it, and uninstall clears every site.
	 *
	 * @group ms-required
	 */
	public function test_the_table_follows_the_sites_of_a_network(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		global $wpdb;
		$plugin = plugin_basename( PERFWARRANTY_FILE );
		$active = get_site_option( 'active_sitewide_plugins', array() );
		update_site_option( 'active_sitewide_plugins', $active + array( $plugin => time() ) );

		try {
			$site  = $this->create_site();
			$table = $wpdb->get_blog_prefix( $site ) . 'perfwarranty_registrations';
			$this->assertTrue( $this->table_exists( $table ), 'new site table' );

			wp_delete_site( $site );
			$this->assertFalse( $this->table_exists( $table ), 'deleted site table' );

			$other       = $this->create_site();
			$other_table = $wpdb->get_blog_prefix( $other ) . 'perfwarranty_registrations';
			$this->assertTrue( $this->table_exists( $other_table ), 'second site table' );
			Lifecycle::uninstall();
			$this->assertFalse( $this->table_exists( $other_table ), 'uninstall' );
		} finally {
			// Restored even when an assertion fails, so the failure doesn't leak into later tests.
			update_site_option( 'active_sitewide_plugins', $active );
		}
	}
}
