<?php
/**
 * Admin\ListScreen: the list, its queries and the bulk delete (SPEC §9, §10, §12 F5).
 *
 * @package Performant\WarrantyRegistration
 */

namespace Performant\WarrantyRegistration\Tests\Admin;

use Performant\WarrantyRegistration\Admin\ListScreen;
use Performant\WarrantyRegistration\Core\Settings;
use Performant\WarrantyRegistration\Links\Orders;
use Performant\WarrantyRegistration\Registration\Repository;
use Performant\WarrantyRegistration\Registration\Table;
use Performant\WarrantyRegistration\Tests\Registration\RepositoryTest;
use Performant\WarrantyRegistration\Warranty\Terms;
use Automattic\WooCommerce\Utilities\OrderUtil;
use WP_UnitTestCase;
use WPDieException;

require_once dirname( __DIR__, 2 ) . '/fixtures/registrations/registrations.php';

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.Security.NonceVerification -- tests drive the screen with crafted requests.

/**
 * Covers ListScreen and ListTable.
 */
class ListScreenTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->drop();
		Table::repair();
		set_current_screen( 'tools_page_' . ListScreen::SLUG );
	}

	/**
	 * Orders a test made: tear_down() deletes them, so a failed assertion leaves none behind.
	 *
	 * @var \WC_Order[]
	 */
	private array $orders = array();

	public function tear_down(): void {
		global $wpdb;
		$_GET  = array();
		$_POST = array();
		foreach ( $this->orders as $order ) {
			$order->delete( true );
		}
		$this->orders = array();
		delete_option( 'woocommerce_custom_orders_table_enabled' );
		$this->drop();
		$wpdb->query( 'COMMIT' );
		parent::tear_down();
	}

	private function drop(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS `' . Table::name() . '`' );
	}

	private function admin(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	private function html(): string {
		ob_start();
		ListScreen::render();
		return (string) ob_get_clean();
	}

	public function test_empty_state(): void {
		$this->admin();
		$html = $this->html();
		$this->assertStringContainsString( 'No registrations yet.', $html );
		$this->assertStringContainsString( '[performant_warranty_form]', $html );
	}

	public function test_missing_table_message(): void {
		$this->admin();
		$this->drop();
		$this->assertStringContainsString( 'The registrations table is missing.', $this->html() );
	}

	public function test_small_fixture_shows_25_rows_and_counts(): void {
		$this->admin();
		wrlab_registrations_small();
		$html = $this->html();
		$this->assertSame( 25, substr_count( $html, 'name="ids[]"' ) );
		$this->assertStringContainsString( 'Needs review <span class="count">(1)</span>', $html );
		$this->assertStringContainsString( 'All <span class="count">(30)</span>', $html );
		$_GET['status'] = 'needs_review';
		$this->assertStringContainsString( 'Same serial as #', $this->html() );
	}

	public function test_values_are_escaped(): void {
		$this->admin();
		Repository::insert(
			array(
				'model'         => '"><img src=x onerror=alert(1)>',
				'serial'        => 'A1',
				'serial_key'    => 'A1',
				'purchase_date' => '2026-01-02',
				'name'          => '<script>alert(1)</script>',
				'email'         => 'a@example.com',
				'ack_gmt'       => '2026-01-03 00:00:00',
			)
		);
		$html = $this->html();
		$this->assertStringNotContainsString( '<img src=x', $html );
		$this->assertStringNotContainsString( '<script>alert', $html );
	}

	public function test_no_match_message(): void {
		$this->admin();
		wrlab_registrations_small();
		$_GET['s'] = 'nothing-like-this@';
		$this->assertStringContainsString( 'No registrations match your search.', $this->html() );
	}

	private function rule( string $model, int $months ): array {
		return array(
			'model'  => $model,
			'months' => $months,
		);
	}

	private function reg( string $model, string $date, string $serial = 'AB-1234' ): array {
		return RepositoryTest::row(
			array(
				'model'         => $model,
				'purchase_date' => $date,
				'serial'        => $serial,
				'serial_key'    => str_replace( '-', '', $serial ),
			)
		);
	}

	private function terms( int $fallback, array $rules ): void {
		delete_option( 'perfwarranty_settings' );
		Settings::save(
			array(
				'warranty_terms' => array(
					'default' => $fallback,
					'rules'   => $rules,
				),
			)
		);
		Terms::reset();
	}

	public function test_expiry_column_is_computed_per_row(): void {
		$this->admin();
		$this->terms( 0, array( $this->rule( 'X100', 24 ) ) );
		Repository::insert( $this->reg( 'X100', '2001-01-01' ) );
		Repository::insert( $this->reg( 'Plain', '2026-01-02', 'P-1' ) );
		$html = $this->html();
		$this->assertStringContainsString( 'Warranty expires', $html );
		$this->assertStringContainsString( '2003-01-01 Expired', $html );
		$this->assertStringContainsString( '—', $html );
	}

	public function test_no_rules_means_no_expiry_column(): void {
		$this->admin();
		$this->terms( 0, array() );
		Repository::insert( RepositoryTest::row() );
		$this->assertStringNotContainsString( 'Warranty expires', $this->html() );
	}

	public function test_list_on_large_fixture_stays_within_12_queries_and_indexes(): void {
		global $wpdb;
		$this->admin();
		wrlab_registrations_large( 100000 );
		$this->terms( 24, array( $this->rule( 'Lab model 12', 12 ) ) );
		$queries = array();
		$capture = static function ( $sql ) use ( &$queries ) {
			if ( false !== strpos( $sql, Table::name() ) ) {
				$queries[] = $sql;
			}
			return $sql;
		};
		foreach ( array( array(), array( 's' => 'L-000123' ), array( 's' => 'customer12@' ), array( 's' => 'Lab Customer 123' ), array( 's' => 'Lab model 12' ), array( 'status' => 'needs_review' ) ) as $get ) {
			$queries = array();
			$_GET    = $get;
			add_filter( 'query', $capture );
			$this->html();
			remove_filter( 'query', $capture );
			$this->assertLessThanOrEqual( 12, count( $queries ) );
			foreach ( $queries as $sql ) {
				if ( 0 !== strpos( $sql, 'SELECT' ) || false !== strpos( $sql, 'GROUP BY' ) ) {
					continue;
				}
				foreach ( (array) $wpdb->get_results( 'EXPLAIN ' . $sql, ARRAY_A ) as $plan ) {
					$this->assertNotSame( 'ALL', $plan['type'], $sql );
				}
			}
		}
	}

	/**
	 * HPOS off and on.
	 *
	 * @return array<string,array{string}>
	 */
	public function storage_modes(): array {
		return array(
			'HPOS off' => array( 'no' ),
			'HPOS on'  => array( 'yes' ),
		);
	}

	/**
	 * The order column costs one lookup per page, not one per linked row (SPEC §10, F6).
	 *
	 * @dataProvider storage_modes
	 * @param string $hpos 'yes' or 'no'.
	 */
	public function test_linked_orders_cost_the_same_queries_at_5_and_25_rows( string $hpos ): void {
		global $wpdb;
		if ( ! Orders::available() ) {
			$this->markTestSkipped( 'WooCommerce is not active (start the stack with WOOCOMMERCE=on).' );
		}
		$this->admin();
		add_filter( 'wc_allow_changing_orders_storage_while_sync_is_pending', '__return_true' );
		update_option( 'woocommerce_custom_orders_table_enabled', $hpos );
		$this->assertSame( 'yes' === $hpos, OrderUtil::custom_orders_table_usage_is_enabled() );
		for ( $n = 1; $n <= 25; $n++ ) {
			$order = wc_create_order();
			$order->save();
			$this->orders[] = $order;
		}
		$add = function ( int $from, int $to ): void {
			for ( $n = $from; $n <= $to; $n++ ) {
				Repository::insert(
					RepositoryTest::row(
						array(
							'order_ref'  => (string) $this->orders[ $n - 1 ]->get_id(),
							'serial'     => 'LK-' . $n,
							'serial_key' => 'LK' . $n,
						)
					)
				);
			}
		};
		// Each measurement starts cold, as an admin request does. Warm caches would hide a lookup per row.
		$measure = function () use ( $wpdb ): int {
			wp_cache_flush();
			$before = $wpdb->num_queries;
			$this->html();
			return $wpdb->num_queries - $before;
		};

		$add( 1, 5 );
		$at_five = $measure();
		$add( 6, 25 );
		$at_twenty_five = $measure();
		$this->assertSame( $at_five, $at_twenty_five );
	}

	public function test_bulk_delete_needs_nonce_and_admin(): void {
		Repository::insert(
			array(
				'model'         => 'M',
				'serial'        => 'A1',
				'serial_key'    => 'A1',
				'purchase_date' => '2026-01-02',
				'name'          => 'N',
				'email'         => 'a@example.com',
				'ack_gmt'       => '2026-01-03 00:00:00',
			)
		);
		$_POST['ids'] = array( '1' );

		// An editor with a valid nonce.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$_REQUEST['_wpnonce'] = wp_create_nonce( 'perfwarranty_bulk_delete' );
		try {
			ListScreen::delete_confirmed();
			$this->fail( 'expected a refusal' );
		} catch ( WPDieException $e ) {
			$this->assertSame( 1, Repository::count_all() );
		}

		// An administrator with a bad nonce.
		$this->admin();
		$_REQUEST['_wpnonce'] = 'bad';
		try {
			ListScreen::delete_confirmed();
			$this->fail( 'expected a refusal' );
		} catch ( WPDieException $e ) {
			$this->assertSame( 1, Repository::count_all() );
		}

		// Both right.
		$_REQUEST['_wpnonce'] = wp_create_nonce( 'perfwarranty_bulk_delete' );
		$this->assertSame( 1, ListScreen::delete_confirmed() );
		$this->assertSame( 0, Repository::count_all() );
		unset( $_REQUEST['_wpnonce'] );
	}
}
