<?php
/**
 * The lab (SPEC §12): the registrations fixture.
 *
 * @package Performant\WarrantyRegistration
 */

namespace Performant\WarrantyRegistration\Tests;

use Performant\WarrantyRegistration\Registration\Table;
use RuntimeException;
use WP_UnitTestCase;

require_once dirname( __DIR__ ) . '/fixtures/registrations/registrations.php';

// phpcs:disable WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- tests inspect the table.

/**
 * Covers tests/fixtures/registrations/registrations.php.
 */
class RegistrationsFixtureTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		// Real tables: the fixture deletes with LIMIT, which temporary-table rewriting would not change, but the table must be ours.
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
	 * All rows, oldest first.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function rows(): array {
		global $wpdb;
		return $wpdb->get_results( 'SELECT * FROM `' . Table::name() . '` ORDER BY created_gmt, id', ARRAY_A );
	}

	public function test_small_writes_the_thirty_rows_of_the_json_file(): void {
		$this->assertSame( 30, wrlab_registrations_small() );
		$expected = json_decode( (string) file_get_contents( dirname( __DIR__ ) . '/fixtures/registrations/small.json' ), true );
		$rows     = $this->rows();
		$this->assertCount( 30, $rows );
		foreach ( $expected as $i => $want ) {
			$got = $rows[ $i ];
			unset( $want['n'], $got['id'], $got['serial_key'] );
			$this->assertEquals( $want, $got, 'Row ' . ( $i + 1 ) );
		}
		$this->assertSame( 'AB1234', $rows[0]['serial_key'] );
		$this->assertSame( 'AB1234', $rows[1]['serial_key'] );
		$this->assertSame( 'needs_review', $rows[1]['status'] );
		$this->assertSame( 'void', $rows[3]['status'] );
		$this->assertSame( 'سارة أحمد', $rows[4]['name'] );
		$this->assertSame( 'Ana 🔧 Silva', $rows[5]['name'] );
		$this->assertSame( '2026-11-01 09:00:00', gmdate( 'Y-m-d H:i:s', strtotime( $rows[0]['created_gmt'] ) - 3600 ) );
	}

	public function test_row_seven_is_at_every_limit_in_characters(): void {
		wrlab_registrations_small();
		$row    = $this->rows()[6];
		$limits = array(
			'model'       => 120,
			'serial'      => 80,
			'dealer_name' => 160,
			'name'        => 120,
			'email'       => 190,
			'phone'       => 40,
			'order_ref'   => 40,
		);
		foreach ( $limits as $field => $length ) {
			$this->assertSame( $length, mb_strlen( $row[ $field ], 'UTF-8' ), $field );
		}
		$this->assertStringEndsWith( '@lab.example', $row['email'] );
	}

	public function test_newest_first_puts_row_thirty_first_and_a_rerun_keeps_thirty(): void {
		global $wpdb;
		wrlab_registrations_small();
		$this->assertSame( 30, wrlab_registrations_small() );
		$this->assertSame( '30', $wpdb->get_var( 'SELECT COUNT(*) FROM `' . Table::name() . '`' ) );
		$this->assertSame( 'customer30@lab.example', $wpdb->get_var( 'SELECT email FROM `' . Table::name() . '` ORDER BY created_gmt DESC LIMIT 1' ) );
	}

	public function test_large_follows_the_rule_and_is_deterministic(): void {
		global $wpdb;
		$this->assertSame( 2000, wrlab_registrations_large( 2000 ) );
		$table  = Table::name();
		$review = $wpdb->get_col( "SELECT serial FROM `{$table}` WHERE status = 'needs_review' ORDER BY created_gmt" );
		$this->assertSame( array( 'L-000999', 'L-001999' ), $review );
		$void = 0;
		for ( $n = 1; $n <= 2000; $n++ ) {
			if ( 0 === $n % 97 && 0 !== $n % 1000 ) {
				++$void;
			}
		}
		$this->assertSame( (string) $void, $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}` WHERE status = 'void'" ) );
		$hash  = function () use ( $wpdb, $table ) {
			return md5( (string) wp_json_encode( $wpdb->get_results( "SELECT created_gmt,status,status_gmt,model,serial,serial_key,purchase_date,dealer_name,dealer_id,order_ref,name,email,phone,ack_gmt FROM `{$table}` ORDER BY created_gmt", ARRAY_N ) ) );
		};
		$first = $hash();
		wrlab_registrations_large( 2000 );
		$this->assertSame( $first, $hash() );
	}

	public function test_remove_keeps_other_rows(): void {
		global $wpdb;
		wrlab_registrations_small();
		$wpdb->insert(
			Table::name(),
			array(
				'created_gmt'   => '2026-01-01 00:00:00',
				'status'        => 'registered',
				'status_gmt'    => '2026-01-01 00:00:00',
				'model'         => 'M',
				'serial'        => 'S',
				'serial_key'    => 'S',
				'purchase_date' => '2026-01-01',
				'name'          => 'Someone',
				'email'         => 'someone@example.com',
				'ack_gmt'       => '2026-01-01 00:00:00',
			)
		);
		$this->assertSame( 30, wrlab_registrations_remove() );
		$this->assertSame( array( 'someone@example.com' ), $wpdb->get_col( 'SELECT email FROM `' . Table::name() . '`' ) );
	}

	public function test_a_missing_table_throws(): void {
		$this->drop();
		foreach ( array( 'wrlab_registrations_small', 'wrlab_registrations_remove' ) as $function ) {
			try {
				$function();
				$this->fail( $function . ' did not throw.' );
			} catch ( RuntimeException $e ) {
				$this->assertSame( 'The registrations table is missing; activate the plugin first.', $e->getMessage() );
			}
		}
		$this->expectException( RuntimeException::class );
		wrlab_registrations_large( 10 );
	}
}
