<?php
/**
 * Export\Csv (SPEC §12 F5, §10).
 *
 * @package Performant\WarrantyRegistration
 */

namespace Performant\WarrantyRegistration\Tests\Export;

use Performant\WarrantyRegistration\Export\Csv;
use Performant\WarrantyRegistration\Registration\Repository;
use Performant\WarrantyRegistration\Registration\Table;
use WP_UnitTestCase;
use WPDieException;

require_once dirname( __DIR__, 2 ) . '/fixtures/registrations/registrations.php';

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.Security.NonceVerification, WordPress.WP.AlternativeFunctions -- tests drive the export with crafted requests.

/**
 * Covers Csv.
 */
class CsvTest extends WP_UnitTestCase {

	/**
	 * Captured output.
	 *
	 * @var string
	 */
	private string $out = '';

	public function set_up(): void {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->drop();
		Table::create();
	}

	public function tear_down(): void {
		global $wpdb;
		$_GET = array();
		$this->drop();
		$wpdb->query( 'COMMIT' );
		parent::tear_down();
	}

	private function drop(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS `' . Table::name() . '`' );
	}

	/**
	 * Run a callback with output captured (in chunks, as the export flushes).
	 *
	 * @param callable $run Callback.
	 */
	private function capture( callable $run ): string {
		$this->out = '';
		ob_start(
			function ( $chunk ) {
				$this->out .= $chunk;
				return '';
			},
			1
		);
		try {
			$run();
		} finally {
			ob_end_clean();
		}
		return $this->out;
	}

	/**
	 * Export with a filter and parse the file.
	 *
	 * @param array<string,mixed> $args Filter.
	 * @return array<int,array<int,string>>
	 */
	private function export( array $args = array() ): array {
		$raw = $this->capture( fn() => Csv::stream( $args ) );
		$this->assertSame( "\xEF\xBB\xBF", substr( $raw, 0, 3 ) );
		$fh = fopen( 'php://memory', 'w+' );
		fwrite( $fh, substr( $raw, 3 ) );
		rewind( $fh );
		$rows = array();
		$r    = fgetcsv( $fh, 0, ',', '"', '' );
		while ( false !== $r ) {
			$rows[] = $r;
			$r      = fgetcsv( $fh, 0, ',', '"', '' );
		}
		return $rows;
	}

	public function test_header_and_every_matching_row_in_id_order(): void {
		wrlab_registrations_small();
		$rows = $this->export( array( 'status' => 'needs_review' ) );
		$this->assertSame( 'ID', $rows[0][0] );
		$this->assertSame( 'Status changed', $rows[0][12] );
		$this->assertCount( 13, $rows[0] );
		$this->assertCount( 2, $rows );
		$all = $this->export();
		$this->assertCount( 31, $all );
		$ids    = array_map( 'intval', array_column( array_slice( $all, 1 ), 0 ) );
		$sorted = $ids;
		sort( $sorted );
		$this->assertSame( $sorted, $ids );
	}

	public function test_search_narrows_like_the_list(): void {
		wrlab_registrations_small();
		$rows = $this->export( array( 'search' => 'ab-123 4' ) );
		$this->assertGreaterThanOrEqual( 2, count( $rows ) );
		$this->assertCount( 1 + Repository::count_matching( array( 'search' => 'ab-123 4' ) ), $rows );
	}

	public function test_times_are_iso_with_offset_and_cells_are_escaped(): void {
		update_option( 'timezone_string', 'America/New_York' );
		global $wpdb;
		$wpdb->insert(
			Table::name(),
			array(
				'created_gmt'   => '2026-12-25 19:03:00',
				'status'        => 'registered',
				'status_gmt'    => '2026-12-25 19:03:00',
				'model'         => 'M',
				'serial'        => 'S1',
				'serial_key'    => 'S1',
				'purchase_date' => '2026-01-02',
				'name'          => '=cmd',
				'email'         => 'a@example.com',
				'phone'         => '+1 555',
				'ack_gmt'       => '2026-12-25 19:03:00',
			)
		);
		$rows = $this->export();
		$this->assertSame( '2026-12-25T14:03:00-05:00', $rows[1][1] );
		$this->assertSame( '2026-01-02', $rows[1][8] );
		$this->assertSame( "'=cmd", $rows[1][5] );
		$this->assertSame( "'+1 555", $rows[1][9] );
	}

	public function test_empty_result_is_the_header_only(): void {
		$this->assertCount( 1, $this->export() );
	}

	public function test_filter_can_drop_a_column(): void {
		wrlab_registrations_small();
		add_filter(
			'perfwarranty_export_columns',
			static function ( $columns ) {
				unset( $columns['phone'] );
				$columns['bogus'] = 'Bogus';
				return $columns;
			}
		);
		$rows = $this->export();
		$this->assertCount( 12, $rows[0] );
		$this->assertNotContains( 'Phone', $rows[0] );
		$this->assertNotContains( 'Bogus', $rows[0] );
	}

	public function test_editor_and_bad_nonce_get_403_and_no_output(): void {
		wrlab_registrations_small();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$_REQUEST['_wpnonce'] = wp_create_nonce( Csv::ACTION );
		$this->assert_refused();

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$_REQUEST['_wpnonce'] = 'bad';
		$this->assert_refused();
		unset( $_REQUEST['_wpnonce'] );
	}

	private function assert_refused(): void {
		$died = false;
		$out  = $this->capture(
			function () use ( &$died ) {
				try {
					Csv::handle();
				} catch ( WPDieException $e ) {
					$died = true;
				}
			}
		);
		$this->assertTrue( $died );
		$this->assertStringNotContainsString( 'Lab', $out );
		$this->assertStringNotContainsString( 'ID,', $out );
	}

	public function test_large_export_streams_in_batches_without_files_and_flat_memory(): void {
		global $wpdb;
		wrlab_registrations_large( 100000 );
		$tmp_before = scandir( sys_get_temp_dir() );
		$reads      = 0;
		$baseline   = null;
		add_filter(
			'query',
			static function ( $sql ) use ( &$reads, &$baseline ) {
				if ( 0 === strpos( ltrim( $sql ), 'SELECT * FROM' ) ) {
					++$reads;
					// Read 2 starts once batch 1 is written, so this is the baseline SPEC §10 asks for.
					if ( 2 === $reads ) {
						$baseline = memory_get_usage();
					}
				}
				return $sql;
			}
		);
		$memory = array();
		$bytes  = 0;
		ob_start(
			static function ( $chunk ) use ( &$memory, &$bytes ) {
				$bytes   += strlen( $chunk );
				$memory[] = memory_get_usage();
				return '';
			},
			1
		);
		$wpdb->queries = array();
		Csv::stream( array() );
		ob_end_clean();
		$this->assertSame( 201, $reads ); // 200 full batches, then one empty read.
		$this->assertSame( $tmp_before, scandir( sys_get_temp_dir() ) );
		$this->assertNotNull( $baseline, 'The second batch was never read.' );
		$this->assertGreaterThan( 2, count( $memory ) );
		$this->assertLessThan( 10 * 1024 * 1024, end( $memory ) - $baseline );
	}
}
