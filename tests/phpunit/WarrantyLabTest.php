<?php
/**
 * The lab (SPEC §12): mail capture and the page-cache stand-in.
 *
 * @package Performant\WarrantyRegistration
 */

namespace Performant\WarrantyRegistration\Tests;

use WP_UnitTestCase;

require_once dirname( __DIR__ ) . '/fixtures/warranty-lab/warranty-lab.php';

/**
 * Covers tests/fixtures/warranty-lab/warranty-lab.php.
 */
class WarrantyLabTest extends WP_UnitTestCase {

	/**
	 * HTTP requests seen.
	 *
	 * @var int
	 */
	private $http_calls = 0;

	public function set_up() {
		parent::set_up();
		wrlab_register(); // The hooks are restored between tests; the file loads once.
		wrlab_mail_reset();
		wrlab_mail_mode( 'capture' );
		$this->http_calls = 0;
		add_filter(
			'pre_http_request',
			function ( $pre ) {
				++$this->http_calls;
				return $pre;
			}
		);
		$_SERVER['REQUEST_METHOD'] = 'GET';
		$_SERVER['REQUEST_URI']    = '/';
	}

	public function tear_down() {
		wrlab_cache_clear();
		$_COOKIE = array();
		unset( $_SERVER['REQUEST_METHOD'], $_SERVER['REQUEST_URI'] );
		$this->assertSame( 0, $this->http_calls, 'The lab makes no HTTP request.' );
		parent::tear_down();
	}

	public function test_mail_is_captured_and_not_sent() {
		$this->assertTrue( wp_mail( 'a@example.com', 'S', 'M' ) );
		$sent = wrlab_mail_sent();
		$this->assertCount( 1, $sent );
		$this->assertSame( 'a@example.com', $sent[0]['to'] );
		$this->assertSame( 'S', $sent[0]['subject'] );
		$this->assertSame( 'M', $sent[0]['message'] );
	}

	public function test_failing_mail_is_recorded_and_signals_failure() {
		wrlab_mail_mode( 'fail' );
		$error = null;
		add_action(
			'wp_mail_failed',
			function ( $e ) use ( &$error ) {
				$error = $e;
			}
		);
		$this->assertFalse( wp_mail( 'a@example.com', 'S', 'M' ) );
		$this->assertInstanceOf( \WP_Error::class, $error );
		$this->assertSame( 'Lab: the mail server refused the message.', $error->get_error_message() );
		$this->assertCount( 1, wrlab_mail_sent() );
	}

	public function test_mail_reset_empties_the_list() {
		wp_mail( 'a@example.com', 'S', 'M' );
		wrlab_mail_reset();
		$this->assertSame( array(), wrlab_mail_sent() );
	}

	public function test_cache_applies_to_an_anonymous_get() {
		$_SERVER['REQUEST_URI'] = '/some-page/';
		$this->assertTrue( wrlab_cache_applies() );
	}

	public function test_cache_does_not_apply_to_a_logged_in_visitor() {
		$_COOKIE['wordpress_logged_in_abc'] = 'x';
		$this->assertFalse( wrlab_cache_applies() );
		$_COOKIE = array();
		wp_set_current_user( self::factory()->user->create() );
		$this->assertFalse( wrlab_cache_applies() );
	}

	public function test_cache_does_not_apply_to_a_post() {
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$this->assertFalse( wrlab_cache_applies() );
	}

	/**
	 * System paths a cache leaves alone.
	 *
	 * @dataProvider uncached_paths
	 * @param string $uri Request URI.
	 */
	public function test_cache_does_not_apply_to_system_paths( string $uri ) {
		$_SERVER['REQUEST_URI'] = $uri;
		$this->assertFalse( wrlab_cache_applies() );
	}

	/**
	 * Paths and query strings that must not be cached.
	 *
	 * @return array<string, array<int, string>>
	 */
	public function uncached_paths(): array {
		return array(
			'admin'      => array( '/wp-admin/' ),
			'rest'       => array( '/wp-json/wp/v2/posts' ),
			'rest route' => array( '/?rest_route=/wp/v2/posts' ),
			'admin-post' => array( '/wp-admin/admin-post.php' ),
			'ajax'       => array( '/wp-admin/admin-ajax.php' ),
			'cron'       => array( '/wp-cron.php' ),
			'feed'       => array( '/feed/' ),
			'preview'    => array( '/?p=1&preview=true' ),
		);
	}

	public function test_cache_returns_the_stored_bytes() {
		$html = "<html>\r\n  <body>caf\u{e9} </body></html>\n";
		$this->assertNull( wrlab_cache_get( '/x/' ) );
		wrlab_cache_store( '/x/', $html );
		$this->assertSame( $html, wrlab_cache_get( '/x/' ) );
	}

	public function test_clear_removes_every_copy() {
		global $wpdb;
		wrlab_cache_store( '/a/', 'A' );
		wrlab_cache_store( '/b/', 'B' );
		wrlab_cache_clear();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Counting the lab's own options.
		$left = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'wrlab_cache_' ) . '%' ) );
		$this->assertSame( '0', (string) $left );
		$this->assertNull( wrlab_cache_get( '/a/' ) );
	}
}
