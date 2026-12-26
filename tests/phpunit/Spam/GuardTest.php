<?php
/**
 * Spam\Guard (SPEC F2).
 *
 * @package Performant\WarrantyRegistration
 */

namespace Performant\WarrantyRegistration\Tests\Spam;

use Performant\WarrantyRegistration\Core\Settings;
use Performant\WarrantyRegistration\Form\Submit;
use Performant\WarrantyRegistration\Registration\Repository;
use Performant\WarrantyRegistration\Registration\Table;
use Performant\WarrantyRegistration\Spam\Guard;
use WP_Error;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- tests inspect the database.

/**
 * Covers Spam\Guard through Form\Submit::process().
 */
class GuardTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		delete_option( Settings::OPTION );
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		wp_set_current_user( 0 );
		$this->drop();
		Table::create();
		$this->clear_counters();
		$_SERVER['REMOTE_ADDR'] = '203.0.113.9';
		unset( $_SERVER['HTTP_X_FORWARDED_FOR'] );
	}

	private function drop(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS `' . Table::name() . '`' );
	}

	/**
	 * Table changes commit, so counters from an earlier test would otherwise survive the rollback.
	 */
	private function clear_counters(): void {
		global $wpdb;
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_%perfwarranty\\_rl\\_%' OR option_name LIKE '\\_transient\\_%perfwarranty\\_turned\\_away'" );
		$wpdb->query( 'COMMIT' );
		wp_cache_flush();
	}

	public function tear_down(): void {
		global $wpdb;
		$this->drop();
		$wpdb->query( 'COMMIT' );
		$this->clear_counters();
		unset( $_SERVER['HTTP_X_FORWARDED_FOR'] );
		parent::tear_down();
	}

	/**
	 * A valid post.
	 *
	 * @param array<string,mixed> $over Overrides.
	 * @return array<string,mixed>
	 */
	private function input( array $over = array() ): array {
		return array_merge(
			array(
				'model'         => 'X1',
				'serial'        => 'SN-' . wp_generate_password( 6, false ),
				'purchase_date' => '2024-01-02',
				'dealer'        => 'Shop',
				'name'          => 'Ann',
				'email'         => 'ann@example.com',
				'ack'           => '1',
			),
			$over
		);
	}

	private function assert_try_later( $result ): void {
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'perfwarranty_try_later', $result->get_error_code() );
		$this->assertSame( 429, $result->get_error_data()['status'] );
	}

	public function test_honeypot_stores_nothing_and_looks_like_success(): void {
		$fired = 0;
		add_action(
			'perfwarranty_registered',
			static function () use ( &$fired ) {
				++$fired;
			}
		);
		$result = Submit::process( $this->input( array( 'perfwarranty_extra' => 'http://spam' ) ) );
		$this->assertIsArray( $result );
		$this->assertSame( 0, $fired );
		$this->assertSame( 0, Repository::count_all() );
		$this->assertSame( 1, Guard::turned_away()['honeypot'] );
	}

	public function test_sixth_from_one_address_is_refused_but_another_address_is_stored(): void {
		for ( $i = 0; $i < 5; $i++ ) {
			$this->assertIsArray( Submit::process( $this->input() ) );
		}
		$this->assert_try_later( Submit::process( $this->input() ) );
		$this->assertSame( 5, Repository::count_all() );
		$this->assertSame( 1, Guard::turned_away()['visitor'] );
		$_SERVER['REMOTE_ADDR'] = '203.0.113.10';
		$this->assertIsArray( Submit::process( $this->input() ) );
		$this->assertSame( 6, Repository::count_all() );
	}

	public function test_site_limit(): void {
		add_filter(
			'perfwarranty_rate_limit_site',
			static function () {
				return 3;
			}
		);
		foreach ( array( 1, 2, 3 ) as $n ) {
			$_SERVER['REMOTE_ADDR'] = '198.51.100.' . $n;
			$this->assertIsArray( Submit::process( $this->input() ) );
		}
		$_SERVER['REMOTE_ADDR'] = '198.51.100.99';
		$this->assert_try_later( Submit::process( $this->input() ) );
		$this->assertSame( 1, Guard::turned_away()['site'] );
	}

	public function test_row_cap(): void {
		Submit::process( $this->input() );
		add_filter(
			'perfwarranty_row_cap',
			static function () {
				return 1;
			}
		);
		$this->assert_try_later( Submit::process( $this->input() ) );
		$this->assertSame( 1, Guard::turned_away()['cap'] );
		$this->assertSame( 1, Repository::count_all() );
	}

	public function test_invalid_submission_counts_nothing(): void {
		for ( $i = 0; $i < 6; $i++ ) {
			$result = Submit::process( $this->input( array( 'email' => 'nope' ) ) );
			$this->assertSame( 'perfwarranty_invalid', $result->get_error_code() );
		}
		$this->assertIsArray( Submit::process( $this->input() ) );
		$this->assertSame( array_sum( Guard::turned_away() ), 0 );
	}

	public function test_forwarded_header_is_ignored_by_default(): void {
		$base                            = Guard::visitor_key();
		$_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.7';
		$this->assertSame( $base, Guard::visitor_key() );
	}

	public function test_trusted_header_is_used(): void {
		$base = Guard::visitor_key();
		add_filter(
			'perfwarranty_trusted_proxy_header',
			static function () {
				return 'HTTP_X_FORWARDED_FOR';
			}
		);
		$_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.7';
		$key                             = Guard::visitor_key();
		$this->assertNotSame( $base, $key );
		$this->assertSame( hash_hmac( 'sha256', '198.51.100.7', wp_salt( 'nonce' ) ), $key );
		$_SERVER['HTTP_X_FORWARDED_FOR'] = 'junk, 198.51.100.7';
		$this->assertSame( $key, Guard::visitor_key() );
	}

	public function test_no_address_is_stored(): void {
		global $wpdb;
		Submit::process( $this->input() );
		$hits = $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE '%203.0.113.9%' OR option_value LIKE '%203.0.113.9%'" );
		$this->assertSame( 0, (int) $hits );
	}

	public function test_site_limit_default_is_200(): void {
		$this->assertSame( 200, Guard::site_limit() );
	}

	public function test_site_limit_is_clamped_to_at_least_one(): void {
		foreach ( array( 0, -5 ) as $filtered ) {
			add_filter(
				'perfwarranty_rate_limit_site',
				static function () use ( $filtered ) {
					return $filtered;
				}
			);
			$this->assertSame( 1, Guard::site_limit() );
			remove_all_filters( 'perfwarranty_rate_limit_site' );
		}
	}

	public function test_site_limit_uses_the_filtered_value(): void {
		add_filter(
			'perfwarranty_rate_limit_site',
			static function () {
				return 50;
			}
		);
		$this->assertSame( 50, Guard::site_limit() );
	}
}
