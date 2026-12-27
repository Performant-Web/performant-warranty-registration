<?php
/**
 * Admin\Certificate: the printable certificate page (SPEC §8 F10, §12).
 *
 * @package Performant\WarrantyRegistration
 */

namespace Performant\WarrantyRegistration\Tests\Admin;

use Performant\WarrantyRegistration\Admin\Certificate;
use Performant\WarrantyRegistration\Admin\DetailScreen;
use Performant\WarrantyRegistration\Core\Settings;
use Performant\WarrantyRegistration\Registration\Repository;
use Performant\WarrantyRegistration\Registration\Table;
use Performant\WarrantyRegistration\Tests\Registration\RepositoryTest;
use Performant\WarrantyRegistration\Warranty\Terms;
use WP_UnitTestCase;
use WPDieException;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.Security.NonceVerification -- tests drive the handler with crafted requests.

/**
 * Covers Certificate.
 */
class CertificateTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->drop();
		Table::repair();
		delete_option( Settings::OPTION );
		Terms::reset();
	}

	public function tear_down(): void {
		global $wpdb;
		$_GET     = array();
		$_REQUEST = array();
		delete_option( Settings::OPTION );
		Terms::reset();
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

	private function request( int $id, ?string $nonce = null ): void {
		$nonce    = $nonce ?? wp_create_nonce( 'perfwarranty_certificate_' . $id );
		$_GET     = array(
			'id'       => (string) $id,
			'_wpnonce' => $nonce,
		);
		$_REQUEST = $_GET;
	}

	private function page( int $id, ?string $nonce = null ): string {
		$this->request( $id, $nonce );
		return Certificate::build();
	}

	/**
	 * The HTTP status a refused request answers with, and its output.
	 *
	 * @param callable $call Call.
	 * @return array{0:int,1:string}
	 */
	private function refused( callable $call ): array {
		$code = 0;
		add_filter(
			'wp_die_handler',
			static function () use ( &$code ) {
				return static function ( $message, $title, $args ) use ( &$code ) {
					$code = (int) ( $args['response'] ?? 0 );
					throw new WPDieException( esc_html( (string) $message ) );
				};
			}
		);
		$text = '';
		try {
			$call();
		} catch ( WPDieException $e ) {
			$text = $e->getMessage();
		}
		return array( $code, $text );
	}

	private function row( array $over = array() ): int {
		return Repository::insert(
			RepositoryTest::row(
				array_merge(
					array(
						'dealer_name' => 'Shop One',
						'dealer_id'   => 999999,
						'email'       => 'secret@example.com',
						'phone'       => '+1 555 0100',
						'order_ref'   => 'ORD-77',
					),
					$over
				)
			)
		);
	}

	public function test_admin_gets_the_values_and_the_expiry(): void {
		$this->as_role( 'administrator' );
		update_option( 'date_format', 'j F Y' );
		Settings::save(
			array(
				'warranty_terms' => array(
					'default' => 24,
					'rules'   => array(),
				),
			)
		);
		Terms::reset();
		$html = $this->page( $this->row() );
		foreach ( array( 'Model X', 'AB-1234', '2 January 2026', 'Shop One', 'Ann Example', 'Warranty expires', '2 January 2028', 'Warranty certificate' ) as $text ) {
			$this->assertStringContainsString( $text, $html );
		}
		$this->assertStringContainsString( get_bloginfo( 'name' ), $html );
		foreach ( array( 'secret@example.com', '555 0100', 'ORD-77' ) as $private ) {
			$this->assertStringNotContainsString( $private, $html );
		}
	}

	public function test_no_length_means_no_expiry_line(): void {
		$this->as_role( 'administrator' );
		$this->assertStringNotContainsString( 'Warranty expires', $this->page( $this->row() ) );
	}

	public function test_leap_day_is_not_shifted(): void {
		$this->as_role( 'administrator' );
		update_option( 'date_format', 'Y-m-d' );
		update_option( 'timezone_string', 'Pacific/Auckland' );
		$html = $this->page( $this->row( array( 'purchase_date' => '2024-02-29' ) ) );
		$this->assertStringContainsString( '2024-02-29', $html );
	}

	public function test_values_are_text_and_nothing_is_loaded(): void {
		$this->as_role( 'administrator' );
		$html = $this->page( $this->row( array( 'name' => '"><img src=x onerror=alert(1)>' ) ) );
		$this->assertStringContainsString( '&quot;&gt;&lt;img src=x', $html );
		$this->assertStringNotContainsString( '<script', $html );
		$this->assertStringNotContainsString( '<link', $html );
		$this->assertStringNotContainsString( '<img', $html );
		$this->assertSame( 0, preg_match( '#https?://#', $html ) );
	}

	public function test_deleted_dealer_prints_the_stored_name(): void {
		$this->as_role( 'administrator' );
		$this->assertStringContainsString( 'Shop One', $this->page( $this->row() ) );
	}

	public function test_editor_is_refused(): void {
		$id = $this->row();
		$this->as_role( 'editor' );
		$this->request( $id );
		list( $code, $text ) = $this->refused( array( Certificate::class, 'build' ) );
		$this->assertSame( 403, $code );
		$this->assertStringNotContainsString( 'Ann Example', $text );
	}

	public function test_logged_out_is_refused(): void {
		$id = $this->row();
		wp_set_current_user( 0 );
		$this->request( $id );
		list( $code, $text ) = $this->refused( array( Certificate::class, 'deny' ) );
		$this->assertSame( 403, $code );
		$this->assertStringNotContainsString( 'Ann Example', $text );
		$this->assertNotFalse( has_action( 'admin_post_nopriv_perfwarranty_certificate' ) );
	}

	public function test_bad_nonce_is_refused(): void {
		$this->as_role( 'administrator' );
		$id = $this->row();
		$this->request( $id, 'bad' );
		list( $code, $text ) = $this->refused( array( Certificate::class, 'build' ) );
		$this->assertSame( 403, $code );
		$this->assertStringNotContainsString( 'Ann Example', $text );
	}

	public function test_missing_id_is_a_404(): void {
		$this->as_role( 'administrator' );
		$this->request( 424242 );
		list( $code, $text ) = $this->refused( array( Certificate::class, 'build' ) );
		$this->assertSame( 404, $code );
		$this->assertStringContainsString( 'Registration not found', $text );
	}

	public function test_request_runs_at_most_four_queries(): void {
		global $wpdb;
		$this->as_role( 'administrator' );
		$id = $this->row();
		$this->request( $id );
		$before = $wpdb->num_queries;
		Certificate::build();
		$this->assertLessThanOrEqual( 4, $wpdb->num_queries - $before );
	}

	public function test_detail_screen_links_to_the_certificate(): void {
		$this->as_role( 'administrator' );
		$id = $this->row();
		ob_start();
		DetailScreen::render( $id );
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'Print certificate', $html );
		$this->assertStringContainsString( 'action=perfwarranty_certificate&#038;id=' . $id . '&#038;_wpnonce=', $html );
		$this->assertStringContainsString( 'target="_blank"', $html );
	}
}
