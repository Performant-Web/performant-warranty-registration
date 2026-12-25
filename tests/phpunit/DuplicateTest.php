<?php
/**
 * Duplicate serials are flagged, never refused (SPEC §12 F3).
 *
 * @package Performant\WarrantyRegistration
 */

namespace Performant\WarrantyRegistration\Tests;

use Performant\WarrantyRegistration\Registration\Repository;
use Performant\WarrantyRegistration\Registration\Table;
use Performant\WarrantyRegistration\Tests\Registration\RepositoryTest;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- tests inspect the table.

/**
 * Covers the duplicate flag.
 */
class DuplicateTest extends WP_UnitTestCase {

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

	public function test_same_key_and_model_is_flagged_other_model_is_not(): void {
		$first = Repository::insert( RepositoryTest::row() );
		$this->assertSame( 'registered', Repository::find( $first )['status'] );

		$same = Repository::insert( RepositoryTest::row() );
		$this->assertSame( 'needs_review', Repository::find( $same )['status'] );
		$case = Repository::insert( RepositoryTest::row( array( 'model' => 'model x' ) ) );
		$this->assertSame( 'needs_review', Repository::find( $case )['status'] );
		$other = Repository::insert( RepositoryTest::row( array( 'model' => 'Model Y' ) ) );
		$this->assertSame( 'registered', Repository::find( $other )['status'] );
	}

	public function test_a_void_row_still_flags(): void {
		$first = Repository::insert( RepositoryTest::row() );
		Repository::set_status( $first, 'void' );
		$second = Repository::insert( RepositoryTest::row() );
		$this->assertSame( 'needs_review', Repository::find( $second )['status'] );
	}

	public function test_duplicates_of_and_status_change_stamp_the_time(): void {
		global $wpdb;
		$first  = Repository::insert( RepositoryTest::row() );
		$second = Repository::insert( RepositoryTest::row() );
		$ids    = wp_list_pluck( Repository::duplicates_of( $second ), 'id' );
		$this->assertSame( array( $first ), $ids );

		$wpdb->update( Table::name(), array( 'status_gmt' => '2020-01-01 00:00:00' ), array( 'id' => $second ) );
		$start = current_time( 'mysql', true );
		$this->assertTrue( Repository::set_status( $second, 'registered' ) );
		$row = Repository::find( $second );
		$this->assertSame( 'registered', $row['status'] );
		$this->assertGreaterThanOrEqual( $start, $row['status_gmt'] );
	}

	public function test_changing_a_flagged_row_to_registered_clears_the_flag(): void {
		Repository::insert( RepositoryTest::row() );
		$second = Repository::insert( RepositoryTest::row() );
		$this->assertSame( 'needs_review', Repository::find( $second )['status'] );
		$this->assertTrue( Repository::set_status( $second, 'registered' ) );
		$this->assertSame( 'registered', Repository::find( $second )['status'] );
		$this->assertSame( 0, Repository::status_counts()['needs_review'] ?? 0 );
	}
}
