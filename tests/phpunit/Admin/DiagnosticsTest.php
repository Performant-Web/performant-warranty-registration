<?php
/**
 * Admin\Diagnostics: the support text and the Site Health section (CORE C8).
 *
 * @package Performant\WarrantyRegistration
 */

namespace Performant\WarrantyRegistration\Tests\Admin;

use Performant\WarrantyRegistration\Admin\Diagnostics;
use Performant\WarrantyRegistration\Core\Settings;
use Performant\WarrantyRegistration\Registration\Repository;
use Performant\WarrantyRegistration\Registration\Table;
use Performant\WarrantyRegistration\Tests\Registration\RepositoryTest;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL -- tests drop and make the table.

/**
 * Covers Diagnostics.
 */
class DiagnosticsTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->drop();
		Table::repair();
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

	public function test_text_has_each_heading(): void {
		$text = Diagnostics::text();
		foreach ( array( 'WordPress:', 'PHP:', 'Database server:', 'Web server:', 'Plugin version:', 'Database version:', 'Multisite:', 'Home:', 'WooCommerce:', 'Dealer Locator:', 'Receipt email:', 'Owner notice:', 'Hidden fields:', 'Keep data:', 'Row cap:', 'Visitor limit:', 'Site limit:', 'Trusted proxy header:', 'Table:', 'Rows:', 'Rows by status:', 'Turned away this hour:', 'Last mail error:', 'Scheduled events:', 'Active plugins:', 'Theme:', 'Problems detected:' ) as $heading ) {
			$this->assertStringContainsString( $heading, $text );
		}
		$this->assertStringContainsString( 'Table: OK', $text );
	}

	public function test_nothing_personal(): void {
		Repository::insert( RepositoryTest::row() );
		Settings::save(
			array(
				'owner_notice' => true,
				'owner_email'  => 'owner@example.com',
			)
		);
		$error = array(
			'time_gmt' => '2026-01-01 00:00:00',
			'which'    => 'receipt',
			'error'    => "bad\nrecipient",
		);
		update_option( 'perfwarranty_last_mail_error', $error );
		$text = Diagnostics::text();
		$this->assertStringContainsString( 'Rows: 1', $text );
		$this->assertStringContainsString( 'Owner notice: on', $text );
		$this->assertStringNotContainsString( 'ann@example.com', $text );
		$this->assertStringNotContainsString( 'Ann Example', $text );
		$this->assertStringNotContainsString( 'owner@example.com', $text );
		$this->assertStringContainsString( 'receipt at 2026-01-01 00:00:00 GMT: bad recipient', $text );
	}

	public function test_missing_table_names_it_and_repair(): void {
		$this->drop();
		$text = Diagnostics::text();
		$this->assertStringContainsString( 'Problems detected: ', $text );
		$this->assertStringContainsString( 'registrations table is missing', $text );
		$this->assertStringContainsString( 'Repair', $text );
	}

	public function test_network_active_plugin_is_listed_once_on_multisite(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only: the network option is read only on multisite.' );
		}
		$ours = plugin_basename( PERFWARRANTY_FILE );
		update_site_option( 'active_sitewide_plugins', array( $ours => time() ) );
		$this->assertSame( 1, substr_count( Diagnostics::text(), '(network)' ) );
		$this->assertStringContainsString( 'Performant Warranty Registration ', Diagnostics::text() );

		update_option( 'active_plugins', array( $ours ) );
		$this->assertSame( 0, substr_count( Diagnostics::text(), '(network)' ), 'A plugin already active on this site is not listed twice.' );
	}

	public function test_network_option_not_read_on_single_site(): void {
		if ( is_multisite() ) {
			$this->markTestSkipped( 'Single site only: on multisite the network option is read.' );
		}
		$called = 0;
		add_filter(
			'pre_site_option_active_sitewide_plugins',
			static function ( $value ) use ( &$called ) {
				++$called;
				return $value;
			}
		);
		Diagnostics::text();
		$this->assertSame( 0, $called );
	}

	public function test_site_health_has_one_field_per_label(): void {
		$facts  = perfwarranty_accessible( new \ReflectionMethod( Diagnostics::class, 'facts' ) )->invoke( null );
		$fields = Diagnostics::debug_information( array() )['performant-warranty-registration']['fields'];
		$this->assertCount( count( $facts ), $fields, 'Two labels share one sanitize_key() key, so one is lost.' );
	}

	public function test_site_health_section_and_no_http(): void {
		$calls = 0;
		add_filter(
			'pre_http_request',
			static function () use ( &$calls ) {
				++$calls;
				return new \WP_Error( 'blocked', 'no requests' );
			}
		);
		$info = Diagnostics::debug_information( array() );
		Diagnostics::text();
		$this->assertSame( 0, $calls );
		$this->assertArrayHasKey( 'performant-warranty-registration', $info );
		$this->assertSame( 'Performant Warranty Registration', $info['performant-warranty-registration']['label'] );
		$this->assertNotEmpty( $info['performant-warranty-registration']['fields'] );
	}
}
