<?php
/**
 * Registration\Table: schema, check, repair and row cap (SPEC §9, §12 F8).
 *
 * @package Performant\WarrantyRegistration
 */

namespace Performant\WarrantyRegistration\Tests\Registration;

use Performant\WarrantyRegistration\Lifecycle;
use Performant\WarrantyRegistration\Registration\Table;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- tests inspect the table.

/**
 * Covers Table.
 */
class TableTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		// Real tables: the suite's temporary-table filters hide SHOW COLUMNS and SHOW INDEX.
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->drop();
		delete_option( 'perfwarranty_db_version' );
	}

	public function tear_down(): void {
		global $wpdb;
		$this->drop();
		delete_option( 'perfwarranty_db_version' );
		$wpdb->query( 'COMMIT' );
		parent::tear_down();
	}

	private function drop(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS `' . Table::name() . '`' );
	}

	public function test_activate_creates_the_table_with_exactly_the_columns(): void {
		global $wpdb;
		Lifecycle::activate( false );
		$columns = array();
		foreach ( $wpdb->get_results( 'SHOW COLUMNS FROM `' . Table::name() . '`', ARRAY_A ) as $row ) {
			$columns[ $row['Field'] ] = $row['Type'] . ' ' . $row['Null'];
		}
		$this->assertSame(
			array(
				'id'            => 'bigint(20) unsigned NO',
				'created_gmt'   => 'datetime NO',
				'status'        => 'varchar(20) NO',
				'status_gmt'    => 'datetime NO',
				'model'         => 'varchar(120) NO',
				'serial'        => 'varchar(80) NO',
				'serial_key'    => 'varchar(80) NO',
				'purchase_date' => 'date NO',
				'dealer_name'   => 'varchar(160) NO',
				'dealer_id'     => 'bigint(20) unsigned YES',
				'order_ref'     => 'varchar(40) YES',
				'name'          => 'varchar(120) NO',
				'email'         => 'varchar(190) NO',
				'phone'         => 'varchar(40) YES',
				'ack_gmt'       => 'datetime NO',
			),
			$this->normalise( $columns )
		);
		$this->assertSame( '1', get_option( 'perfwarranty_db_version' ) );
		wp_cache_delete( 'alloptions', 'options' );
		$this->assertArrayNotHasKey( 'perfwarranty_db_version', wp_load_alloptions() );
	}

	/**
	 * Newer MySQL omits display widths of integers.
	 *
	 * @param array<string, string> $columns Type and nullability by column.
	 * @return array<string, string>
	 */
	private function normalise( array $columns ): array {
		return array_map(
			static fn( $type ) => preg_replace( '/^(bigint)(?!\()/', 'bigint(20)', $type ),
			$columns
		);
	}

	public function test_the_indexes_are_the_five_and_the_primary_key(): void {
		global $wpdb;
		Lifecycle::activate( false );
		$indexes = array();
		foreach ( $wpdb->get_results( 'SHOW INDEX FROM `' . Table::name() . '`', ARRAY_A ) as $row ) {
			$indexes[ $row['Key_name'] ][ (int) $row['Seq_in_index'] ] = $row['Column_name'];
		}
		$this->assertSame(
			array(
				'PRIMARY'        => array( 1 => 'id' ),
				'serial_model'   => array(
					1 => 'serial_key',
					2 => 'model',
				),
				'email'          => array( 1 => 'email' ),
				'name'           => array( 1 => 'name' ),
				'model'          => array( 1 => 'model' ),
				'status_created' => array(
					1 => 'status',
					2 => 'created_gmt',
				),
			),
			$indexes
		);
	}

	public function test_running_again_changes_nothing_and_keeps_rows(): void {
		global $wpdb;
		Lifecycle::activate( false );
		$wpdb->insert(
			Table::name(),
			array(
				'created_gmt'   => '2026-01-01 00:00:00',
				'status'        => 'new',
				'status_gmt'    => '2026-01-01 00:00:00',
				'model'         => 'M1',
				'serial'        => 'S1',
				'serial_key'    => 's1',
				'purchase_date' => '2026-01-01',
				'name'          => 'A',
				'email'         => 'a@example.com',
				'ack_gmt'       => '2026-01-01 00:00:00',
			)
		);
		$before = $wpdb->get_row( 'SHOW CREATE TABLE `' . Table::name() . '`', ARRAY_N )[1];
		Lifecycle::activate( false );
		Lifecycle::maybe_upgrade();
		$this->assertSame( $before, $wpdb->get_row( 'SHOW CREATE TABLE `' . Table::name() . '`', ARRAY_N )[1] );
		$this->assertSame( '1', (string) $wpdb->get_var( 'SELECT COUNT(*) FROM `' . Table::name() . '`' ) );
	}

	public function test_check_and_repair_a_missing_table(): void {
		Lifecycle::activate( false );
		$this->drop();
		$this->assertSame( 'The registrations table is missing.', Table::check() );
		$this->assertTrue( Table::repair() );
		$this->assertNull( Table::check() );
	}

	public function test_check_reports_a_missing_column(): void {
		global $wpdb;
		Lifecycle::activate( false );
		$wpdb->query( 'ALTER TABLE `' . Table::name() . '` DROP COLUMN phone' );
		$this->assertSame( 'The registrations table is missing columns: phone.', Table::check() );
	}

	public function test_check_reports_an_out_of_date_version(): void {
		Lifecycle::activate( false );
		update_option( 'perfwarranty_db_version', '0', false );
		$this->assertSame( 'The registrations table is out of date (version 0, expected 1).', Table::check() );
	}

	public function test_a_failing_create_returns_false_and_repair_returns_the_error(): void {
		$reject = static function ( $query ) {
			return 0 === stripos( ltrim( $query ), 'CREATE TABLE' ) ? 'CREATE TABLE broken (' : $query;
		};
		add_filter( 'query', $reject );
		$this->assertFalse( Table::create() );
		$error = Table::repair();
		remove_filter( 'query', $reject );

		$this->assertInstanceOf( \WP_Error::class, $error );
		$this->assertSame( 'perfwarranty_table_failed', $error->get_error_code() );
		$this->assertStringStartsWith( 'The registrations table could not be created: ', $error->get_error_message() );
		$this->assertStringNotContainsString( 'unknown database error', $error->get_error_message() );
		$this->assertFalse( get_option( 'perfwarranty_db_version' ) );
	}

	public function test_cap(): void {
		$this->assertSame( 100000, Table::cap() );
		foreach ( array(
			5     => 5,
			0     => 1,
			'abc' => 1,
		) as $value => $expected ) {
			$filter = static fn() => $value;
			add_filter( 'perfwarranty_row_cap', $filter );
			$this->assertSame( $expected, Table::cap() );
			remove_filter( 'perfwarranty_row_cap', $filter );
		}
	}
}
