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
		$this->assertSame( str_repeat( 's', 80 ), $found['serial'] );
		$this->assertSame( str_repeat( 'S', 80 ), $found['serial_key'] );
		$this->assertSame( str_repeat( 'd', 160 ), $found['dealer_name'] );
		$this->assertSame( str_repeat( 'n', 120 ), $found['name'] );
		$this->assertSame( str_repeat( 'e', 180 ) . '@a.com', $found['email'] );
		$this->assertSame( str_repeat( '1', 40 ), $found['phone'] );
		$this->assertSame( str_repeat( 'o', 40 ), $found['order_ref'] );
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

	public function test_delete_casts_each_id_to_an_integer(): void {
		$this->fill( 7 );
		$this->assertSame( 1, Repository::delete( array( '7', 7.0, 'abc', -1 ) ) );
		$this->assertNull( Repository::find( 7 ) );
		$this->assertSame( 6, Repository::count_all() );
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

	/**
	 * Insert rows with ids 1..n, newest last.
	 *
	 * @param int $count Rows.
	 */
	private function fill( int $count ): void {
		for ( $i = 1; $i <= $count; $i++ ) {
			Repository::insert(
				self::row(
					array(
						'serial'     => 'S-' . $i,
						'serial_key' => 'S' . $i,
						'email'      => 'user' . $i . '@example.com',
					)
				)
			);
		}
	}

	public function test_search_pages_newest_first(): void {
		$this->fill( 30 );
		$one = Repository::search( array( 'page' => 1 ) );
		$two = Repository::search( array( 'page' => 2 ) );
		$this->assertCount( 25, $one );
		$this->assertCount( 5, $two );
		$this->assertSame( 30, $one[0]['id'] );
		$this->assertSame( 6, $one[24]['id'] );
		$asc = Repository::search( array( 'order' => 'asc' ) );
		$this->assertSame( 1, $asc[0]['id'] );
		$this->assertSame( 30, Repository::count_matching( array() ) );
	}

	public function test_search_by_status(): void {
		$this->fill( 3 );
		Repository::insert( self::row( array( 'serial_key' => 'S1' ) ) );
		$rows = Repository::search( array( 'status' => 'needs_review' ) );
		$this->assertCount( 1, $rows );
		$this->assertSame( 1, Repository::count_matching( array( 'status' => 'needs_review' ) ) );
		$counts = Repository::status_counts();
		$this->assertSame( 3, $counts['registered'] );
		$this->assertSame( 1, $counts['needs_review'] );
		$map = Repository::duplicate_map( $rows );
		$this->assertSame( array( $rows[0]['id'] => array( 1 ) ), $map );
	}

	public function test_search_by_name_and_model_begins_with(): void {
		Repository::insert( self::row( array( 'name' => 'Anna Lee' ) ) );
		Repository::insert(
			self::row(
				array(
					'name'       => 'Joann Roe',
					'email'      => 'jo@example.com',
					'serial_key' => 'Q2',
					'model'      => 'AX1',
				)
			)
		);
		Repository::insert(
			self::row(
				array(
					'serial_key' => 'Q3',
					'name'       => 'Bob Roe',
					'email'      => 'x1@example.org',
					'model'      => 'X100',
				)
			)
		);
		Repository::insert(
			self::row(
				array(
					'serial_key' => 'Q4',
					'name'       => 'Cy Roe',
					'email'      => 'q4@example.org',
					'model'      => 'X1',
				)
			)
		);
		$found = Repository::search( array( 'search' => 'Ann' ) );
		$this->assertCount( 1, $found );
		$this->assertSame( 'Anna Lee', $found[0]['name'] );
		$this->assertSame( 1, Repository::count_matching( array( 'search' => 'Ann' ) ) );
		$models = wp_list_pluck( Repository::search( array( 'search' => 'X1' ) ), 'model' );
		sort( $models );
		$this->assertSame( array( 'X1', 'X100' ), $models );
		$this->assertSame( 2, Repository::count_matching( array( 'search' => 'X1' ) ) );
		$this->assertCount( 2, Repository::export_batch( array( 'search' => 'X1' ), 0, 50 ) );
	}

	public function test_search_by_serial_and_email_prefix(): void {
		Repository::insert( self::row( array( 'serial_key' => 'AB1234' ) ) );
		Repository::insert(
			self::row(
				array(
					'serial_key' => 'ZZ9',
					'email'      => 'joann@example.com',
				)
			)
		);
		$this->assertCount( 1, Repository::search( array( 'search' => 'ab-123 4' ) ) );
		$found = Repository::search( array( 'search' => 'ann@' ) );
		$this->assertCount( 1, $found );
		$this->assertSame( 'ann@example.com', $found[0]['email'] );
		$this->assertSame( 1, Repository::count_matching( array( 'search' => 'ann@' ) ) );
		$this->assertSame( array(), Repository::search( array( 'search' => "x' OR 1=1 -- %" ) ) );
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
