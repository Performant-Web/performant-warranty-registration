<?php
/**
 * Status\Header: green, amber or red, Repair and Dismiss (SPEC §12 F8, F2, F4).
 *
 * @package Performant\WarrantyRegistration
 */

namespace Performant\WarrantyRegistration\Tests;

use Performant\WarrantyRegistration\Admin\ListScreen;
use Performant\WarrantyRegistration\Mail\Receipt;
use Performant\WarrantyRegistration\Registration\Repository;
use Performant\WarrantyRegistration\Registration\Table;
use Performant\WarrantyRegistration\Status\Header;
use Performant\WarrantyRegistration\Tests\Registration\RepositoryTest;
use WP_UnitTestCase;
use WPDieException;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.Security.NonceVerification -- tests drive the screen with crafted requests.

/**
 * Covers Status\Header.
 */
class StatusTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->drop();
		$this->clear_posts();
		Table::repair();
		delete_option( Receipt::ERROR_OPTION );
		delete_transient( 'perfwarranty_turned_away' );
		set_current_screen( 'tools_page_' . ListScreen::SLUG );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down(): void {
		global $wpdb;
		$_GET     = array();
		$_POST    = array();
		$_REQUEST = array();
		$this->drop();
		delete_option( Receipt::ERROR_OPTION );
		delete_transient( 'perfwarranty_turned_away' );
		$wpdb->query( 'COMMIT' );
		parent::tear_down();
	}

	private function clear_posts(): void {
		$all = get_posts(
			array(
				'post_type'   => 'any',
				'post_status' => 'any',
				'numberposts' => -1,
				'fields'      => 'ids',
			)
		);
		foreach ( $all as $id ) {
			wp_delete_post( (int) $id, true );
		}
	}

	private function drop(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS `' . Table::name() . '`' );
	}

	/**
	 * A row with another serial.
	 *
	 * @param string $serial Serial and key.
	 * @return array<string,mixed>
	 */
	private function variant( string $serial ): array {
		return RepositoryTest::row(
			array(
				'serial'     => $serial,
				'serial_key' => $serial,
			)
		);
	}

	private function html(): string {
		ob_start();
		Header::render();
		return (string) ob_get_clean();
	}

	private function post( string $action, bool $good_nonce = true ): void {
		$_POST    = array( '_wpnonce' => $good_nonce ? wp_create_nonce( $action ) : 'nope' );
		$_REQUEST = $_POST;
	}

	/**
	 * Run a handler; 'redirect' when it redirected, 'die' on a refusal.
	 *
	 * @param string $handler Method name.
	 */
	private function invoke( string $handler ): string {
		add_filter(
			'wp_redirect',
			static function () {
				throw new \RuntimeException( 'redirected' );
			}
		);
		try {
			Header::$handler();
		} catch ( \RuntimeException $e ) {
			return 'redirect';
		} catch ( WPDieException $e ) {
			return 'die';
		}
		return 'none';
	}

	public function test_dropped_table_is_red_and_repair_recreates_it(): void {
		$this->drop();
		$html = $this->html();
		$this->assertStringContainsString( 'notice-error', $html );
		$this->assertStringContainsString( 'The registrations table is missing.', $html );
		$this->assertStringContainsString( 'perfwarranty_repair', $html );

		$this->post( 'perfwarranty_repair' );
		$this->assertSame( 'redirect', $this->invoke( 'handle_repair' ) );
		$this->assertTrue( Table::exists() );
		$this->assertNull( Table::check() );
	}

	public function test_old_version_is_red(): void {
		update_option( 'perfwarranty_db_version', '0' );
		$this->assertStringContainsString( 'out of date', $this->html() );
		$this->assertStringContainsString( 'notice-error', $this->html() );
	}

	public function test_mail_error_is_amber_and_dismiss_deletes_it(): void {
		Receipt::record_failure( 'receipt', 'SMTP connect failed' );
		$html = $this->html();
		$this->assertStringContainsString( 'notice-warning', $html );
		$this->assertStringContainsString( 'An email failed: receipt', $html );
		$this->assertStringContainsString( 'SMTP connect failed', $html );

		$this->post( 'perfwarranty_dismiss_mail_error' );
		$this->assertSame( 'redirect', $this->invoke( 'handle_dismiss' ) );
		$this->assertFalse( get_option( Receipt::ERROR_OPTION ) );
	}

	public function test_full_table_is_amber(): void {
		Repository::insert( RepositoryTest::row() );
		add_filter(
			'perfwarranty_row_cap',
			static function () {
				return 1;
			}
		);
		$this->assertStringContainsString( 'The registrations list is full (1 rows).', $this->html() );
	}

	public function test_site_limit_turn_away_is_amber(): void {
		set_transient(
			'perfwarranty_turned_away',
			array(
				'hour' => gmdate( 'Y-m-d H' ),
				'site' => 4,
			),
			HOUR_IN_SECONDS
		);
		$html = $this->html();
		$this->assertStringContainsString( 'The site-wide limit of 200 registrations an hour was reached; 4 were turned away.', $html );
		$this->assertStringContainsString( 'Turned away this hour 4', $html );
	}

	public function test_site_limit_cause_names_the_clamped_limit(): void {
		add_filter(
			'perfwarranty_rate_limit_site',
			static function () {
				return 0;
			}
		);
		set_transient(
			'perfwarranty_turned_away',
			array(
				'hour' => gmdate( 'Y-m-d H' ),
				'site' => 2,
			),
			HOUR_IN_SECONDS
		);
		$this->assertStringContainsString( 'The site-wide limit of 1 registrations an hour was reached; 2 were turned away.', $this->html() );
	}

	private function page( string $content, string $status = 'publish', array $extra = array() ): int {
		return self::factory()->post->create(
			array_merge(
				array(
					'post_type'    => 'page',
					'post_status'  => $status,
					'post_content' => $content,
				),
				$extra
			)
		);
	}

	public function test_no_published_content_shows_the_shortcode_line(): void {
		$html = $this->html();
		$this->assertStringContainsString( 'on any published page yet', $html );
		$this->assertStringContainsString( 'value="[performant_warranty_form]"', $html );
		$this->assertStringContainsString( '#add-the-form', $html );
	}

	public function test_published_page_with_block_shows_no_line(): void {
		$this->page( '<!-- wp:performant/warranty-form /-->' );
		$this->assertStringNotContainsString( 'on any published page', $this->html() );
	}

	public function test_published_post_with_shortcode_shows_no_line(): void {
		$this->page( 'Hi [performant_warranty_form]', 'publish', array( 'post_type' => 'post' ) );
		$this->assertStringNotContainsString( 'on any published page', $this->html() );
	}

	public function test_draft_with_block_shows_the_line(): void {
		$this->page( '<!-- wp:performant/warranty-form /-->', 'draft' );
		$this->assertStringContainsString( 'on any published page', $this->html() );
	}

	public function test_block_older_than_200_newer_posts_shows_the_line(): void {
		global $wpdb;
		$old = $this->page( '<!-- wp:performant/warranty-form /-->' );
		$wpdb->update( $wpdb->posts, array( 'post_modified' => '2020-01-01 00:00:00' ), array( 'ID' => $old ) );
		clean_post_cache( $old );
		for ( $i = 0; $i < 200; $i++ ) {
			$this->page( 'plain' );
		}
		$this->assertFalse( Header::form_placed() );
	}

	public function test_the_search_is_one_query(): void {
		global $wpdb;
		$this->page( 'plain' );
		$before = $wpdb->num_queries;
		Header::form_placed();
		$this->assertLessThanOrEqual( 1, $wpdb->num_queries - $before );
	}

	public function test_healthy_is_green_with_counts(): void {
		Repository::insert( RepositoryTest::row() );
		$review = Repository::insert( $this->variant( 'B2' ) );
		Repository::set_status( $review, 'needs_review' );
		$old = Repository::insert( $this->variant( 'C3' ) );
		global $wpdb;
		$wpdb->update( Table::name(), array( 'created_gmt' => gmdate( 'Y-m-d H:i:s', strtotime( '-1 year' ) ) ), array( 'id' => $old ) );
		$html = $this->html();
		$this->assertStringContainsString( 'notice-success', $html );
		$this->assertStringContainsString( 'Today 2 · This month', $html );
		$this->assertStringContainsString( 'Total 3 · Needs review 1', $html );
	}

	public function test_editor_and_bad_nonce_get_403_and_change_nothing(): void {
		Receipt::record_failure( 'receipt', 'x' );
		$this->drop();
		foreach ( array( 'editor', 'administrator' ) as $role ) {
			wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
			$this->post( 'perfwarranty_repair', 'administrator' !== $role );
			$this->assertSame( 'die', $this->invoke( 'handle_repair' ) );
			$this->post( 'perfwarranty_dismiss_mail_error', 'administrator' !== $role );
			$this->assertSame( 'die', $this->invoke( 'handle_dismiss' ) );
		}
		$this->assertFalse( Table::exists() );
		$this->assertIsArray( get_option( Receipt::ERROR_OPTION ) );
	}
}
