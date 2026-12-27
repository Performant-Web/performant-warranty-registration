<?php
/**
 * Status\Insights: counts per month, status and model, cached an hour (SPEC §8 F11).
 *
 * @package Performant\WarrantyRegistration
 */

namespace Performant\WarrantyRegistration\Tests\Status;

use Performant\WarrantyRegistration\Admin\ListScreen;
use Performant\WarrantyRegistration\Registration\Repository;
use Performant\WarrantyRegistration\Registration\Table;
use Performant\WarrantyRegistration\Status\Insights;
use Performant\WarrantyRegistration\Tests\Registration\RepositoryTest;
use WP_UnitTestCase;
use WPDieException;

require_once dirname( __DIR__, 2 ) . '/fixtures/registrations/registrations.php';

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.Security.NonceVerification -- tests drive the section with crafted requests.

/**
 * Covers Status\Insights.
 */
class InsightsTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->drop();
		Table::repair();
		delete_transient( Insights::TRANSIENT );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down(): void {
		global $wpdb;
		$_POST    = array();
		$_REQUEST = array();
		delete_transient( Insights::TRANSIENT );
		$this->drop();
		$wpdb->query( 'COMMIT' );
		parent::tear_down();
	}

	private function drop(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS `' . Table::name() . '`' );
	}

	private function html(): string {
		ob_start();
		Insights::render();
		return (string) ob_get_clean();
	}

	/**
	 * Insert a row, then set its created time.
	 *
	 * @param string $created_gmt Created time.
	 * @param string $model       Model.
	 * @param int    $n           Serial number.
	 */
	private function add( string $created_gmt, string $model = 'Model X', int $n = 0 ): int {
		global $wpdb;
		static $serial = 0;
		++$serial;
		$id = Repository::insert(
			RepositoryTest::row(
				array(
					'model'      => $model,
					'serial'     => 'S' . $serial . '-' . $n,
					'serial_key' => 'S' . $serial . 'N' . $n,
				)
			)
		);
		$wpdb->update( Table::name(), array( 'created_gmt' => $created_gmt ), array( 'id' => $id ) );
		return $id;
	}

	private function count_for( string $html, string $label ): ?int {
		return 1 === preg_match( '#<td>' . preg_quote( $label, '#' ) . '</td><td>(\d+)</td>#', $html, $m ) ? (int) $m[1] : null;
	}

	public function test_twelve_months_in_the_site_timezone_exclude_the_oldest_two(): void {
		update_option( 'timezone_string', 'America/Toronto' );
		$first = ( new \DateTimeImmutable( 'now', wp_timezone() ) )->modify( 'first day of this month midnight' );
		// 00:30 local on the first of this month is still the previous month in GMT.
		$edge = $first->modify( '+30 minutes' )->setTimezone( new \DateTimeZone( 'UTC' ) );
		$this->add( $edge->format( 'Y-m-d H:i:s' ) );
		for ( $i = 1; $i <= 13; $i++ ) {
			$this->add( $first->modify( "-{$i} months +10 days" )->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ) );
		}
		$html = $this->html();
		$this->assertSame( 1, $this->count_for( $html, wp_date( 'F Y', $first->getTimestamp() ) ) );
		$this->assertSame( 1, $this->count_for( $html, wp_date( 'F Y', $first->modify( '-11 months' )->getTimestamp() ) ) );
		$this->assertNull( $this->count_for( $html, wp_date( 'F Y', $first->modify( '-12 months' )->getTimestamp() ) ) );
		$this->assertSame( 1, $this->count_for( $html, wp_date( 'F Y', $first->modify( '-1 months' )->getTimestamp() ) ) );
		update_option( 'timezone_string', '' );
	}

	public function test_status_counts_add_up_to_the_total(): void {
		$a = $this->add( gmdate( 'Y-m-d H:i:s' ) );
		$this->add( gmdate( 'Y-m-d H:i:s' ) );
		Repository::set_status( $a, 'void' );
		$html = $this->html();
		$this->assertSame( 1, $this->count_for( $html, 'Void' ) );
		$this->assertSame( 1, $this->count_for( $html, 'Registered' ) );
		$this->assertSame( 0, $this->count_for( $html, 'Needs review' ) );
		$this->assertSame( 2, Repository::count_all() );
	}

	public function test_top_models_are_ten_by_count_then_name(): void {
		$now = gmdate( 'Y-m-d H:i:s' );
		for ( $m = 12; $m >= 1; $m-- ) {
			$this->add( $now, sprintf( 'Model %02d', $m ), $m );
		}
		$this->add( $now, 'Model 12', 99 );
		$html = $this->html();
		$this->assertSame( 2, $this->count_for( $html, 'Model 12' ) );
		$this->assertSame( 1, $this->count_for( $html, 'Model 01' ) );
		$this->assertSame( 1, $this->count_for( $html, 'Model 09' ) );
		$this->assertNull( $this->count_for( $html, 'Model 10' ) );
		$this->assertLessThan( strpos( $html, '<td>Model 01</td>' ), strpos( $html, '<td>Model 12</td>' ) );
	}

	public function test_model_is_text_and_no_personal_data_appears(): void {
		$this->add( gmdate( 'Y-m-d H:i:s' ), '<script>alert(1)</script>' );
		$html = $this->html();
		$this->assertStringNotContainsString( '<script>alert', $html );
		$this->assertStringContainsString( '&lt;script&gt;alert(1)&lt;/script&gt;', $html );
		$this->assertStringNotContainsString( 'Ann Example', $html );
		$this->assertStringNotContainsString( 'ann@example.com', $html );
		$this->assertStringNotContainsString( 'AB-1234', $html );
	}

	public function test_empty_table_says_so(): void {
		$html = $this->html();
		$this->assertStringContainsString( 'Nothing to count yet.', $html );
		$this->assertStringNotContainsString( '<table', $html );
	}

	public function test_warm_render_runs_no_queries_and_cold_at_most_five(): void {
		$this->add( gmdate( 'Y-m-d H:i:s' ) );
		$queries = array();
		$capture = static function ( $sql ) use ( &$queries ) {
			if ( false !== strpos( $sql, Table::name() ) ) {
				$queries[] = $sql;
			}
			return $sql;
		};
		add_filter( 'query', $capture );
		$this->html();
		$this->assertLessThanOrEqual( 5, count( $queries ) );
		$this->assertGreaterThan( 0, count( $queries ) );
		$queries = array();
		$this->html();
		remove_filter( 'query', $capture );
		$this->assertSame( array(), $queries );
	}

	public function test_refresh_deletes_the_transient_and_the_next_render_counts_again(): void {
		$this->add( gmdate( 'Y-m-d H:i:s' ) );
		$this->html();
		$this->assertNotFalse( get_transient( Insights::TRANSIENT ) );
		$this->add( gmdate( 'Y-m-d H:i:s' ) );
		$this->assertSame( 'redirect', $this->refresh( 'perfwarranty_refresh_insights' ) );
		$this->assertFalse( get_transient( Insights::TRANSIENT ) );
		$this->assertSame( 2, $this->count_for( $this->html(), 'Registered' ) );
	}

	public function test_refresh_refuses_an_editor_and_a_bad_nonce(): void {
		$this->html();
		$this->assertSame( 'die', $this->refresh( 'nope' ) );
		$this->assertNotFalse( get_transient( Insights::TRANSIENT ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( 'die', $this->refresh( 'perfwarranty_refresh_insights' ) );
		$this->assertNotFalse( get_transient( Insights::TRANSIENT ) );
	}

	private function refresh( string $nonce_action ): string {
		$_POST    = array( '_wpnonce' => wp_create_nonce( $nonce_action ) );
		$_REQUEST = $_POST;
		$redirect = static function () {
			throw new \RuntimeException( 'redirected' );
		};
		add_filter( 'wp_redirect', $redirect );
		try {
			Insights::handle_refresh();
		} catch ( \RuntimeException $e ) {
			return 'redirect';
		} catch ( WPDieException $e ) {
			return 'die';
		} finally {
			remove_filter( 'wp_redirect', $redirect );
		}
		return 'none';
	}

	public function test_a_query_error_is_shown_and_nothing_is_cached(): void {
		$this->add( gmdate( 'Y-m-d H:i:s' ) );
		$break = static function ( $sql ) {
			return false !== strpos( $sql, 'GROUP BY model' ) ? 'SELECT nope FROM nowhere_perfwarranty' : $sql;
		};
		add_filter( 'query', $break );
		$suppress = $GLOBALS['wpdb']->suppress_errors( true );
		$html     = $this->html();
		$GLOBALS['wpdb']->suppress_errors( $suppress );
		remove_filter( 'query', $break );
		$this->assertStringContainsString( "The insights couldn't be counted:", html_entity_decode( $html, ENT_QUOTES ) );
		$this->assertFalse( get_transient( Insights::TRANSIENT ) );
	}

	public function test_ttl_filter_sets_the_expiry(): void {
		$this->add( gmdate( 'Y-m-d H:i:s' ) );
		add_filter(
			'perfwarranty_insights_ttl',
			static function () {
				return 600;
			}
		);
		$this->html();
		$timeout = (int) get_option( '_transient_timeout_' . Insights::TRANSIENT );
		$this->assertEqualsWithDelta( time() + 600, $timeout, 5 );
		remove_all_filters( 'perfwarranty_insights_ttl' );
	}

	/**
	 * The 100,000-row fixture: the time goes in the PR.
	 *
	 * @group large
	 */
	public function test_cold_render_on_the_large_fixture_stays_within_five_queries(): void {
		wrlab_registrations_large( 100000 );
		$queries = 0;
		$capture = static function ( $sql ) use ( &$queries ) {
			if ( false !== strpos( $sql, Table::name() ) ) {
				++$queries;
			}
			return $sql;
		};
		add_filter( 'query', $capture );
		$start = microtime( true );
		$this->html();
		remove_filter( 'query', $capture );
		$ms = ( microtime( true ) - $start ) * 1000;
		fwrite( STDERR, sprintf( "\nInsights cold render on 100,000 rows: %d ms\n", $ms ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- reports the time for the PR.
		$this->assertLessThanOrEqual( 5, $queries );
	}
}
