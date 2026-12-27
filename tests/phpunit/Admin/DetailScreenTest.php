<?php
/**
 * Admin\DetailScreen: one registration, its status change and delete (SPEC §9, §12 F3, F5).
 *
 * @package Performant\WarrantyRegistration
 */

namespace Performant\WarrantyRegistration\Tests\Admin;

use Performant\WarrantyRegistration\Admin\DetailScreen;
use Performant\WarrantyRegistration\Admin\ListScreen;
use Performant\WarrantyRegistration\Core\Settings;
use Performant\WarrantyRegistration\Registration\Repository;
use Performant\WarrantyRegistration\Registration\Table;
use Performant\WarrantyRegistration\Tests\Registration\RepositoryTest;
use Performant\WarrantyRegistration\Warranty\Terms;
use WP_UnitTestCase;
use WPDieException;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.Security.NonceVerification -- tests drive the screen with crafted requests.

/**
 * Covers DetailScreen.
 */
class DetailScreenTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->drop();
		Table::repair();
		add_filter( 'wp_redirect', '__return_false' );
	}

	public function tear_down(): void {
		global $wpdb;
		$_GET  = array();
		$_POST = array();
		$this->drop();
		$wpdb->query( 'COMMIT' );
		parent::tear_down();
	}

	private function drop(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS `' . Table::name() . '`' );
	}

	private function as_role( string $role ): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
	}

	private function html( int $id, bool $confirm = false ): string {
		ob_start();
		DetailScreen::render( $id, $confirm );
		return (string) ob_get_clean();
	}

	/**
	 * Run an admin-post handler; true when it got as far as redirecting.
	 *
	 * @param callable $handler Handler.
	 */
	private function redirects( callable $handler ): bool {
		add_filter(
			'wp_redirect',
			static function () {
				throw new \RuntimeException( 'redirected' );
			}
		);
		try {
			$handler();
		} catch ( \RuntimeException $e ) {
			return true;
		}
		return false;
	}

	public function test_detail_holds_every_field(): void {
		$this->as_role( 'administrator' );
		$id   = Repository::insert(
			RepositoryTest::row(
				array(
					'dealer_name' => 'Acme Dealer',
					'phone'       => '555-0100',
					'order_ref'   => 'ORD-9',
				)
			)
		);
		$html = $this->html( $id );
		$row  = Repository::find( $id );
		foreach ( array( 'model', 'serial', 'purchase_date', 'name', 'email' ) as $key ) {
			$this->assertStringContainsString( esc_html( $row[ $key ] ), $html );
		}
		foreach ( array( 'Acme Dealer', '555-0100', 'ORD-9', 'Status changed', 'Registered', 'Privacy box ticked' ) as $text ) {
			$this->assertStringContainsString( $text, $html );
		}
	}

	private function rule( string $model, int $months ): array {
		return array(
			'model'  => $model,
			'months' => $months,
		);
	}

	private function reg( string $model, string $date, string $serial = 'AB-1234' ): array {
		return RepositoryTest::row(
			array(
				'model'         => $model,
				'purchase_date' => $date,
				'serial'        => $serial,
				'serial_key'    => str_replace( '-', '', $serial ),
			)
		);
	}

	private function terms( int $fallback, array $rules = array() ): void {
		delete_option( 'perfwarranty_settings' );
		Settings::save(
			array(
				'warranty_terms' => array(
					'default' => $fallback,
					'rules'   => $rules,
				),
			)
		);
		Terms::reset();
	}

	public function test_expiry_row_shows_date_and_state(): void {
		$this->as_role( 'administrator' );
		update_option( 'timezone_string', 'UTC' );
		$this->terms( 0, array( $this->rule( 'X100', 24 ) ) );
		$id = Repository::insert( $this->reg( 'x100 ', '2025-03-31' ) );
		$this->assertStringContainsString( 'Warranty expires', $this->html( $id ) );
		$this->assertStringContainsString( '2027-03-31 ' . ( gmdate( 'Y-m-d' ) > '2027-03-31' ? 'Expired' : 'Active' ), $this->html( $id ) );

		// A far-past purchase is expired, a far-future one active.
		$old = Repository::insert( $this->reg( 'X100', '2001-01-01', 'S-1' ) );
		$this->assertStringContainsString( '2003-01-01 Expired', $this->html( $old ) );
		$new = Repository::insert( $this->reg( 'X100', '2099-01-01', 'S-2' ) );
		$this->assertStringContainsString( '2101-01-01 Active', $this->html( $new ) );
		delete_option( 'timezone_string' );
	}

	public function test_expiry_row_uses_the_default_and_says_when_none_applies(): void {
		$this->as_role( 'administrator' );
		$this->terms( 12, array( $this->rule( 'Other', 6 ) ) );
		$id   = Repository::insert( RepositoryTest::row( array( 'purchase_date' => '2001-01-01' ) ) );
		$html = $this->html( $id );
		$this->assertStringContainsString( '2002-01-01 Expired', $html );
		$this->assertStringNotContainsString( 'No warranty length set', $html );

		$this->terms( 0, array( $this->rule( 'Other', 6 ) ) );
		$this->assertStringContainsString( 'No warranty length set', $this->html( $id ) );
	}

	public function test_no_rules_means_no_expiry_row(): void {
		$this->as_role( 'administrator' );
		$this->terms( 0 );
		$id = Repository::insert( RepositoryTest::row() );
		$this->assertStringNotContainsString( 'Warranty expires', $this->html( $id ) );
	}

	public function test_detail_has_no_style_attribute(): void {
		$this->as_role( 'administrator' );
		$id = Repository::insert( RepositoryTest::row() );
		$this->assertStringNotContainsString( ' style=', $this->html( $id ) );
	}

	public function test_empty_optional_fields_show_a_dash(): void {
		$this->as_role( 'administrator' );
		$id = Repository::insert( RepositoryTest::row() );
		$this->assertStringContainsString( '<td>—</td>', $this->html( $id ) );
	}

	public function test_values_are_escaped(): void {
		$this->as_role( 'administrator' );
		$id   = Repository::insert( RepositoryTest::row( array( 'name' => '"><img src=x onerror=alert(1)>' ) ) );
		$html = $this->html( $id );
		$this->assertStringNotContainsString( '<img src=x', $html );
	}

	public function test_dealer_name_shows_when_the_dealer_post_is_gone(): void {
		$this->as_role( 'administrator' );
		$row = RepositoryTest::row(
			array(
				'dealer_name' => 'Gone Dealer',
				'dealer_id'   => 999999,
			)
		);
		$id  = Repository::insert( $row );
		$this->assertStringContainsString( 'Gone Dealer', $this->html( $id ) );
	}

	public function test_needs_review_row_links_its_duplicate(): void {
		$this->as_role( 'administrator' );
		$first  = Repository::insert( RepositoryTest::row() );
		$second = Repository::insert( RepositoryTest::row() );
		$html   = $this->html( $second );
		$this->assertStringContainsString( 'Same serial as', $html );
		$this->assertStringContainsString( 'registration=' . $first, $html );
		$this->assertStringNotContainsString( 'Same serial as', $this->html( $first ) );
	}

	public function test_missing_id_shows_not_found(): void {
		$this->as_role( 'administrator' );
		$this->assertStringContainsString( 'This registration doesn&#039;t exist or was deleted.', $this->html( 4242 ) );
	}

	public function test_list_screen_hands_over(): void {
		$this->as_role( 'administrator' );
		$id                   = Repository::insert( RepositoryTest::row() );
		$_GET['registration'] = (string) $id;
		ob_start();
		ListScreen::render();
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'Privacy box ticked', $html );
	}

	public function test_set_status_with_nonce_changes_it_and_clears_the_flag(): void {
		$this->as_role( 'administrator' );
		Repository::insert( RepositoryTest::row() );
		$id = Repository::insert( RepositoryTest::row() );
		$this->assertSame( 'needs_review', Repository::find( $id )['status'] );

		$_POST    = array(
			'id'       => (string) $id,
			'status'   => 'registered',
			'_wpnonce' => wp_create_nonce( 'perfwarranty_status_' . $id ),
		);
		$_REQUEST = $_POST;
		$this->assertTrue( $this->redirects( array( DetailScreen::class, 'handle_set_status' ) ) );
		$this->assertSame( 'registered', Repository::find( $id )['status'] );
	}

	public function test_unknown_status_changes_nothing(): void {
		$this->as_role( 'administrator' );
		$id       = Repository::insert( RepositoryTest::row() );
		$_POST    = array(
			'id'       => (string) $id,
			'status'   => 'bogus',
			'_wpnonce' => wp_create_nonce( 'perfwarranty_status_' . $id ),
		);
		$_REQUEST = $_POST;
		$this->assertTrue( $this->redirects( array( DetailScreen::class, 'handle_set_status' ) ) );
		$this->assertSame( 'registered', Repository::find( $id )['status'] );
	}

	public function test_an_editor_is_refused(): void {
		$this->as_role( 'editor' );
		$id       = Repository::insert( RepositoryTest::row() );
		$_POST    = array(
			'id'       => (string) $id,
			'status'   => 'void',
			'_wpnonce' => wp_create_nonce( 'perfwarranty_status_' . $id ),
		);
		$_REQUEST = $_POST;
		$this->expectException( WPDieException::class );
		try {
			DetailScreen::handle_set_status();
		} finally {
			$this->assertSame( 'registered', Repository::find( $id )['status'] );
		}
	}

	public function test_a_bad_nonce_changes_nothing(): void {
		$this->as_role( 'administrator' );
		$id       = Repository::insert( RepositoryTest::row() );
		$_POST    = array(
			'id'       => (string) $id,
			'status'   => 'void',
			'_wpnonce' => 'nope',
		);
		$_REQUEST = $_POST;
		try {
			DetailScreen::handle_set_status();
			$this->fail( 'A bad nonce must stop the request.' );
		} catch ( WPDieException $e ) {
			$this->assertSame( 403, $e->getCode() );
		}
		$this->assertSame( 'registered', Repository::find( $id )['status'] );
	}

	public function test_delete_removes_the_row(): void {
		$this->as_role( 'administrator' );
		$id = Repository::insert( RepositoryTest::row() );
		$this->assertStringContainsString( 'Delete this registration? This can&#039;t be undone.', $this->html( $id, true ) );
		$_POST    = array(
			'id'       => (string) $id,
			'_wpnonce' => wp_create_nonce( 'perfwarranty_delete_' . $id ),
		);
		$_REQUEST = $_POST;
		$this->assertTrue( $this->redirects( array( DetailScreen::class, 'handle_delete' ) ) );
		$this->assertNull( Repository::find( $id ) );
	}

	public function test_delete_with_a_bad_nonce_keeps_the_row(): void {
		$this->as_role( 'administrator' );
		$id       = Repository::insert( RepositoryTest::row() );
		$_POST    = array(
			'id'       => (string) $id,
			'_wpnonce' => 'nope',
		);
		$_REQUEST = $_POST;
		try {
			DetailScreen::handle_delete();
		} catch ( WPDieException $e ) {
			unset( $e );
		}
		$this->assertNotNull( Repository::find( $id ) );
	}
}
