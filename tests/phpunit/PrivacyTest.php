<?php
/**
 * Privacy\Exporter, Privacy\Eraser and Privacy\PolicyText (SPEC F7, §12 P2).
 *
 * @package Performant\WarrantyRegistration
 */

namespace Performant\WarrantyRegistration\Tests;

use Performant\WarrantyRegistration\Plugin;
use Performant\WarrantyRegistration\Privacy\Eraser;
use Performant\WarrantyRegistration\Privacy\Exporter;
use Performant\WarrantyRegistration\Privacy\PolicyText;
use Performant\WarrantyRegistration\Registration\Repository;
use Performant\WarrantyRegistration\Registration\Table;
use Performant\WarrantyRegistration\Tests\Registration\RepositoryTest;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- the test sets up its own table.

/**
 * Covers the exporter, the eraser and the policy text.
 */
class PrivacyTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->drop();
		Table::create();
	}

	public function tear_down(): void {
		global $wpdb;
		$this->drop();
		$wpdb->query( 'COMMIT' );
		parent::tear_down();
	}

	private function drop(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS `' . Table::name() . '`' );
	}

	/**
	 * Two rows for a@example.com (one stored in mixed case) and one for someone else.
	 *
	 * @return int[] The ids for a@example.com.
	 */
	private function seed(): array {
		$ids   = array();
		$ids[] = Repository::insert(
			RepositoryTest::row(
				array(
					'email'       => 'a@example.com',
					'phone'       => '+1 555 0100',
					'order_ref'   => 'ORD-9',
					'dealer_name' => 'Shop One',
				)
			)
		);
		$ids[] = Repository::insert(
			RepositoryTest::row(
				array(
					'email'      => 'A@Example.com',
					'serial'     => 'ZZ-1',
					'serial_key' => 'ZZ1',
				)
			)
		);
		Repository::insert( RepositoryTest::row( array( 'email' => 'b@example.com' ) ) );
		return $ids;
	}

	public function test_hooks_are_registered(): void {
		Plugin::boot();
		$exporters = apply_filters( 'wp_privacy_personal_data_exporters', array() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core's filter.
		$erasers   = apply_filters( 'wp_privacy_personal_data_erasers', array() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core's filter.
		$this->assertArrayHasKey( 'performant-warranty-registration', $exporters );
		$this->assertArrayHasKey( 'performant-warranty-registration', $erasers );
		$this->assertNotFalse( has_action( 'admin_init', array( PolicyText::class, 'register' ) ) );
	}

	public function test_export_returns_both_rows_with_every_field(): void {
		$ids    = $this->seed();
		$result = Exporter::export( 'a@example.com', 1 );

		$this->assertTrue( $result['done'] );
		$this->assertCount( 2, $result['data'] );
		$item = $result['data'][0];
		$this->assertSame( 'perfwarranty-registrations', $item['group_id'] );
		$this->assertSame( 'Product registrations', $item['group_label'] );
		$this->assertSame( 'perfwarranty-registration-' . $ids[0], $item['item_id'] );

		$values = array_column( $item['data'], 'value', 'name' );
		$this->assertSame( 'Model X', $values['Model'] );
		$this->assertSame( 'AB-1234', $values['Serial number'] );
		$this->assertSame( '2026-01-02', $values['Purchase date'] );
		$this->assertSame( 'Shop One', $values['Dealer'] );
		$this->assertSame( 'Ann Example', $values['Name'] );
		$this->assertSame( 'a@example.com', $values['Email'] );
		$this->assertSame( '+1 555 0100', $values['Phone'] );
		$this->assertSame( 'ORD-9', $values['Order number'] );
		$this->assertSame( 'Registered', $values['Status'] );
		foreach ( array( 'Status changed', 'Registered', 'Privacy box ticked' ) as $name ) {
			$this->assertNotSame( '', $values[ $name ], $name );
		}

		$second = array_column( $result['data'][1]['data'], 'value', 'name' );
		$this->assertSame( 'A@Example.com', $second['Email'] );
		$this->assertSame( 'ZZ-1', $second['Serial number'] );
	}

	public function test_erase_deletes_both_rows_and_keeps_the_other_address(): void {
		$this->seed();
		$result = Eraser::erase( 'a@example.com', 1 );

		$this->assertTrue( $result['items_removed'] );
		$this->assertFalse( $result['items_retained'] );
		$this->assertSame( array( '2 product registrations removed.' ), $result['messages'] );
		$this->assertTrue( $result['done'] );
		$this->assertSame( 1, Repository::count_all() );
		$this->assertSame( array(), Repository::by_email( 'a@example.com', 1, 50 ) );
		$this->assertCount( 1, Repository::by_email( 'b@example.com', 1, 50 ) );
	}

	public function test_unknown_address_gives_no_data_and_no_error(): void {
		$this->seed();
		$export = Exporter::export( 'nobody@example.com', 1 );
		$this->assertSame(
			array(
				'data' => array(),
				'done' => true,
			),
			$export
		);
		$erase = Eraser::erase( 'nobody@example.com', 1 );
		$this->assertFalse( $erase['items_removed'] );
		$this->assertFalse( $erase['items_retained'] );
		$this->assertSame( array(), $erase['messages'] );
		$this->assertTrue( $erase['done'] );
		$this->assertSame( 3, Repository::count_all() );
	}

	public function test_both_page_by_fifty_and_finish(): void {
		for ( $i = 0; $i < 120; $i++ ) {
			$over = array(
				'email'      => 'many@example.com',
				'serial_key' => 'K' . $i,
			);
			Repository::insert( RepositoryTest::row( $over ) );
		}

		$sizes = array();
		$page  = 1;
		do {
			$result  = Exporter::export( 'many@example.com', $page );
			$sizes[] = count( $result['data'] );
			++$page;
		} while ( ! $result['done'] && $page < 10 );
		$this->assertSame( array( 50, 50, 20 ), $sizes );

		// WordPress calls the eraser again with the next page; the rows before it are already gone.
		$sizes = array();
		$page  = 1;
		do {
			$result  = Eraser::erase( 'many@example.com', $page );
			$sizes[] = $result['messages'];
			++$page;
		} while ( ! $result['done'] && $page < 10 );
		$this->assertSame(
			array(
				array( '50 product registrations removed.' ),
				array( '50 product registrations removed.' ),
				array( '20 product registrations removed.' ),
			),
			$sizes
		);
		$this->assertSame( 0, Repository::count_all() );
	}

	public function test_policy_text_says_where_and_how_long(): void {
		$text = PolicyText::text();
		$this->assertStringContainsString( 'kept on this site only', $text );
		$this->assertStringContainsString( 'until the site owner deletes them', $text );
	}

	public function test_policy_text_is_passed_to_wordpress(): void {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		set_current_screen( 'dashboard' );
		remove_all_actions( 'admin_init' );
		add_action( 'admin_init', array( PolicyText::class, 'register' ) );
		do_action( 'admin_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core's hook, fired as WordPress does.

		$content = new \ReflectionProperty( \WP_Privacy_Policy_Content::class, 'policy_content' );
		$content->setAccessible( true );
		$texts = wp_json_encode( $content->getValue() );
		$this->assertStringContainsString( 'kept on this site only', $texts );
		$this->assertStringContainsString( 'until the site owner deletes them', $texts );
		set_current_screen( 'front' );
	}
}
