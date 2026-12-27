<?php
/**
 * Links\Orders: the optional WooCommerce order link (SPEC §9 component 15, F6).
 *
 * @package Performant\WarrantyRegistration
 */

namespace Performant\WarrantyRegistration\Tests\Links;

use Performant\WarrantyRegistration\Admin\DetailScreen;
use Performant\WarrantyRegistration\Core\Settings;
use Performant\WarrantyRegistration\Form\Submit;
use Performant\WarrantyRegistration\Links\Orders;
use Performant\WarrantyRegistration\Registration\Repository;
use Performant\WarrantyRegistration\Registration\Table;
use Performant\WarrantyRegistration\Tests\Registration\RepositoryTest;
use Automattic\WooCommerce\Utilities\OrderUtil;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- tests own their table.
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared

/**
 * Covers Orders. Needs WooCommerce (WOOCOMMERCE=on bin/dev up); skipped without it.
 */
class OrdersTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->drop();
		Table::create();
		delete_option( Settings::OPTION );
	}

	/**
	 * Orders made by a test: tear_down() commits, so they are deleted by hand.
	 *
	 * @var \WC_Order[]
	 */
	private array $orders = array();

	public function tear_down(): void {
		global $wpdb;
		foreach ( $this->orders as $order ) {
			$order->delete( true );
		}
		delete_option( 'woocommerce_custom_orders_table_enabled' );
		$this->drop();
		$wpdb->query( 'COMMIT' );
		parent::tear_down();
	}

	private function drop(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS `' . Table::name() . '`' );
	}

	private function need_woocommerce(): void {
		if ( ! Orders::available() ) {
			$this->markTestSkipped( 'WooCommerce is not active (start the stack with WOOCOMMERCE=on).' );
		}
	}

	private function order(): \WC_Order {
		$order = wc_create_order();
		$order->save();
		$this->orders[] = $order;
		return $order;
	}

	private function detail( int $id ): string {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		ob_start();
		DetailScreen::render( $id );
		return (string) ob_get_clean();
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
	 * An existing order is linked, with or without the hash.
	 *
	 * @dataProvider storage_modes
	 * @param string $hpos 'yes' or 'no'.
	 */
	public function test_detail_links_an_existing_order( string $hpos ): void {
		$this->need_woocommerce();
		// WooCommerce's own switch for tests: other tests' orders may not be synced to both stores.
		add_filter( 'wc_allow_changing_orders_storage_while_sync_is_pending', '__return_true' );
		update_option( 'woocommerce_custom_orders_table_enabled', $hpos );
		// The option alone proves nothing: check WooCommerce really reads from the storage this case names.
		$this->assertSame( 'yes' === $hpos, OrderUtil::custom_orders_table_usage_is_enabled() );
		$order  = $this->order();
		$number = (string) $order->get_id();
		$this->assertStringContainsString( 'yes' === $hpos ? 'page=wc-orders' : 'post.php?post=', $order->get_edit_order_url() );

		$plain = Repository::insert( RepositoryTest::row( array( 'order_ref' => $number ) ) );
		$hash  = Repository::insert( RepositoryTest::row( array( 'order_ref' => '#' . $number ) ) );
		foreach ( array( $plain, $hash ) as $id ) {
			$this->assertStringContainsString( 'href="' . esc_url( $order->get_edit_order_url() ) . '"', $this->detail( $id ) );
		}
	}

	public function test_unmatched_values_are_stored_as_typed_with_no_link(): void {
		$this->need_woocommerce();
		foreach ( array( 'ABC', '99999999', '' ) as $ref ) {
			$id   = Repository::insert( RepositoryTest::row( array( 'order_ref' => $ref ) ) );
			$html = $this->detail( $id );
			// Not bare "post.php": the status form posts to admin-post.php.
			$this->assertStringNotContainsString( 'post.php?post=', $html );
			$this->assertStringNotContainsString( 'page=wc-orders', $html );
			$this->assertNull( Orders::find( $ref ) );
		}
		$this->assertSame( 'ABC', Repository::find( (int) Repository::insert( RepositoryTest::row( array( 'order_ref' => 'ABC' ) ) ) )['order_ref'] );
	}

	/**
	 * The visitor's request never reads an order (F6, Must never 8), even when the number names a real one.
	 */
	public function test_submit_makes_no_order_read(): void {
		$this->need_woocommerce();
		$number = (string) $this->order()->get_id();

		$reads = 0;
		add_filter(
			'woocommerce_order_class',
			static function ( $order_class ) use ( &$reads ) {
				++$reads;
				return $order_class;
			}
		);
		$result = Submit::process(
			array(
				'model'         => 'X1',
				'serial'        => 'SN-100',
				'purchase_date' => '2024-01-02',
				'dealer'        => 'Shop',
				'name'          => 'Ann',
				'email'         => 'ann@example.com',
				'order_ref'     => $number,
				'ack'           => '1',
			)
		);
		$this->assertIsArray( $result );
		$this->assertSame( $number, Repository::find( $result['id'] )['order_ref'] );
		$this->assertSame( 0, $reads, 'Submit::process() read an order.' );

		// Positive control: the counter does see a read of this order, so the 0 above means something.
		$this->assertInstanceOf( \WC_Order::class, Orders::find( $number ) );
		$this->assertGreaterThan( 0, $reads );
	}

	/**
	 * One lookup for a list of numbers returns the ids that match, in the order asked for.
	 *
	 * @dataProvider storage_modes
	 * @param string $hpos 'yes' or 'no'.
	 */
	public function test_existing_returns_the_matching_ids_only( string $hpos ): void {
		$this->need_woocommerce();
		add_filter( 'wc_allow_changing_orders_storage_while_sync_is_pending', '__return_true' );
		update_option( 'woocommerce_custom_orders_table_enabled', $hpos );
		$this->assertSame( 'yes' === $hpos, OrderUtil::custom_orders_table_usage_is_enabled() );
		$first  = (int) $this->order()->get_id();
		$second = (int) $this->order()->get_id();

		$this->assertSame(
			array( $first, $second ),
			Orders::existing( array( (string) $first, '#' . $second, '99999999', 'ABC', '' ) )
		);
		$this->assertSame( array(), Orders::existing( array( 'ABC', '' ) ) );
	}

	public function test_without_woocommerce_existing_is_empty(): void {
		if ( Orders::available() ) {
			$this->markTestSkipped( 'WooCommerce is active.' );
		}
		$this->assertSame( array(), Orders::existing( array( '123', '#456' ) ) );
	}

	public function test_without_woocommerce_find_is_null(): void {
		if ( Orders::available() ) {
			$this->markTestSkipped( 'WooCommerce is active.' );
		}
		$this->assertNull( Orders::find( '123' ) );
		$this->assertSame( '', Orders::edit_url( '123' ) );
	}
}
