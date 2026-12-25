<?php
/**
 * Registration\Repository: insert, find, status, delete, count (SPEC §9, §12 F3, F5).
 *
 * @package Performant\WarrantyRegistration
 */

namespace Performant\WarrantyRegistration\Tests\Registration;

use Performant\WarrantyRegistration\Registration\Repository;
use Performant\WarrantyRegistration\Registration\Table;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- tests inspect the table.

/**
 * Covers Repository.
 */
class RepositoryTest extends WP_UnitTestCase {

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
	 * A valid row.
	 *
	 * @param array<string,mixed> $over Overrides.
	 * @return array<string,mixed>
	 */
	public static function row( array $over = array() ): array {
		return array_merge(
			array(
				'model'         => 'Model X',
				'serial'        => 'AB-1234',
				'serial_key'    => 'AB1234',
				'purchase_date' => '2026-01-02',
				'name'          => 'Ann Example',
				'email'         => 'ann@example.com',
				'ack_gmt'       => '2026-01-03 00:00:00',
			),
			$over
		);
	}

	public function test_insert_and_find_round_trip_awkward_values(): void {
		$name = "\u{05D3}\u{05E0}\u{05D9}\u{05D0}\u{05DC} \u{1F600}";
		$row  = self::row(
			array(
				'name'        => $name,
				'serial'      => "' OR 1=1 --",
				'phone'       => '+1 555',
				'order_ref'   => 'A1',
				'dealer_id'   => 7,
				'dealer_name' => 'Shop',
			)
		);
		$id   = Repository::insert( $row );
		$this->assertGreaterThan( 0, $id );
		$found = Repository::find( $id );
		$this->assertSame( $name, $found['name'] );
		$this->assertSame( "' OR 1=1 --", $found['serial'] );
		$this->assertSame( 7, $found['dealer_id'] );
		$this->assertSame( 1, Repository::count_all() );
	}

	public function test_every_field_at_its_limit(): void {
		$row   = self::row(
			array(
				'model'       => str_repeat( 'm', 120 ),
				'serial'      => str_repeat( 's', 80 ),
				'serial_key'  => str_repeat( 'S', 80 ),
				'dealer_name' => str_repeat( 'd', 160 ),
				'order_ref'   => str_repeat( 'o', 40 ),
				'name'        => str_repeat( 'n', 120 ),
				'email'       => str_repeat( 'e', 180 ) . '@a.com',
				'phone'       => str_repeat( '1', 40 ),
			)
		);
		$id    = Repository::insert( $row );
		$found = Repository::find( $id );
		$this->assertSame( str_repeat( 'm', 120 ), $found['model'] );
		$this->assertSame( str_repeat( 'd', 160 ), $found['dealer_name'] );
		$this->assertSame( str_repeat( '1', 40 ), $found['phone'] );
	}

	public function test_missing_optionals_and_no_ip(): void {
		$id    = Repository::insert( self::row( array( 'ip' => '1.2.3.4' ) ) );
		$found = Repository::find( $id );
		$this->assertNull( $found['phone'] );
		$this->assertNull( $found['order_ref'] );
		$this->assertNull( $found['dealer_id'] );
		$this->assertSame( '', $found['dealer_name'] );
		$this->assertArrayNotHasKey( 'ip', $found );
		$this->assertNull( Repository::find( $id + 99 ) );
	}

	public function test_set_status_unknown_and_filtered(): void {
		$id = Repository::insert( self::row() );
		$this->assertFalse( Repository::set_status( $id, 'shipped' ) );
		$this->assertSame( 'registered', Repository::find( $id )['status'] );
		add_filter(
			'perfwarranty_statuses',
			static function ( array $s ): array {
				$s[] = 'shipped';
				$s[] = 'Bad Status';
				return $s;
			}
		);
		$this->assertTrue( Repository::set_status( $id, 'shipped' ) );
		$this->assertFalse( Repository::set_status( $id, 'Bad Status' ) );
		$this->assertFalse( Repository::set_status( $id + 99, 'void' ) );
	}

	public function test_delete(): void {
		$a = Repository::insert( self::row() );
		$b = Repository::insert( self::row( array( 'serial_key' => 'B' ) ) );
		$c = Repository::insert( self::row( array( 'serial_key' => 'C' ) ) );
		$this->assertSame( 0, Repository::delete( array() ) );
		$this->assertSame( 2, Repository::delete( array( $a, $b, $a, 0, -3 ) ) );
		$this->assertNotNull( Repository::find( $c ) );
		$this->assertSame( 1, Repository::count_all() );
	}

	public function test_delete_of_1200_ids_runs_three_statements(): void {
		$deletes = 0;
		$count   = static function ( string $query ) use ( &$deletes ): string {
			if ( 0 === strpos( $query, 'DELETE' ) ) {
				++$deletes;
			}
			return $query;
		};
		add_filter( 'query', $count );
		Repository::delete( range( 1, 1200 ) );
		remove_filter( 'query', $count );
		$this->assertSame( 3, $deletes );
	}

	public function test_is_full(): void {
		add_filter( 'perfwarranty_row_cap', static fn() => 3 );
		Repository::insert( self::row( array( 'serial_key' => '1' ) ) );
		Repository::insert( self::row( array( 'serial_key' => '2' ) ) );
		$this->assertFalse( Repository::is_full() );
		Repository::insert( self::row( array( 'serial_key' => '3' ) ) );
		$this->assertTrue( Repository::is_full() );
	}

	public function test_missing_table_is_quiet(): void {
		$this->drop();
		ob_start();
		$this->assertSame( 0, Repository::insert( self::row() ) );
		$this->assertNull( Repository::find( 1 ) );
		$this->assertSame( 0, Repository::count_all() );
		$this->assertSame( array(), Repository::duplicates_of( 1 ) );
		$this->assertFalse( Repository::set_status( 1, 'void' ) );
		$this->assertSame( 0, Repository::delete( array( 1 ) ) );
		$this->assertFalse( Repository::has_duplicate( 'A', 'B' ) );
		$this->assertSame( '', ob_get_clean() );
	}
}
