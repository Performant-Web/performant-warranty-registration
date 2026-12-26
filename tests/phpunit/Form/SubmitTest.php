<?php
/**
 * The submit path (SPEC F1, §9, §13).
 *
 * @package Performant\WarrantyRegistration
 */

namespace Performant\WarrantyRegistration\Tests\Form;

use Performant\WarrantyRegistration\Core\Settings;
use Performant\WarrantyRegistration\Form\Submit;
use Performant\WarrantyRegistration\Lifecycle;
use Performant\WarrantyRegistration\Registration\Table;
use WP_REST_Request;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- tests inspect the table.

/**
 * Covers Form\Submit.
 */
class SubmitTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		delete_option( Settings::OPTION );
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		wp_set_current_user( 0 );
		$this->drop();
		Table::create();
	}

	private function drop(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS `' . Table::name() . '`' );
	}

	public function tear_down(): void {
		global $wpdb;
		$this->drop();
		$wpdb->query( 'COMMIT' );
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
				'serial'        => 'SN-100',
				'purchase_date' => '2024-01-02',
				'dealer'        => 'Shop',
				'name'          => 'Ann',
				'email'         => 'ann@example.com',
				'ack'           => '1',
			),
			$over
		);
	}

	/**
	 * Post to the route.
	 *
	 * @param array<string,mixed> $body Body.
	 */
	private function rest( array $body ) {
		$request = new WP_REST_Request( 'POST', '/performant-warranty/v1/registrations' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( (string) wp_json_encode( $body ) );
		return rest_do_request( $request );
	}

	private function rows(): array {
		global $wpdb;
		return (array) $wpdb->get_results( 'SELECT * FROM ' . Table::name(), ARRAY_A );
	}

	public function test_valid_input_is_stored_once_with_few_queries(): void {
		$fired = 0;
		add_action(
			'perfwarranty_registered',
			static function () use ( &$fired ) {
				++$fired;
			}
		);
		// SPEC §10: the budget does not count wp_mail(), so no mail filter of the dev stack runs; and
		// on a real request the autoloaded options are already in memory.
		remove_all_filters( 'pre_wp_mail' );
		add_filter( 'pre_wp_mail', '__return_true' );
		wp_load_alloptions();
		// The schema version is stored once the plugin is active; a submit then only reads it.
		Lifecycle::activate( false );
		$http = 0;
		add_filter(
			'pre_http_request',
			static function ( $pre ) use ( &$http ) {
				++$http;
				return $pre;
			}
		);
		global $wpdb;
		$before = $wpdb->num_queries;
		$result = Submit::process( $this->input() );
		$this->assertSame( 0, $http, 'no HTTP request (Must never 1)' );
		$this->assertLessThanOrEqual( 12, $wpdb->num_queries - $before, 'queries used' );
		$this->assertIsArray( $result );
		$this->assertSame( 1, $fired );
		$rows = $this->rows();
		$this->assertCount( 1, $rows );
		$this->assertSame( 'registered', $rows[0]['status'] );
		$this->assertSame( 'SN-100', $rows[0]['serial'] );
	}

	public function test_duplicate_is_flagged_but_answers_the_same(): void {
		$first  = $this->rest( $this->input() );
		$second = $this->rest( $this->input() );
		$this->assertSame( 201, $second->get_status() );
		$this->assertSame( $first->get_data(), $second->get_data() );
		$this->assertSame( array( 'registered', 'needs_review' ), array_column( $this->rows(), 'status' ) );
	}

	public function test_rest_success_body(): void {
		$response = $this->rest( $this->input() );
		$this->assertSame( 201, $response->get_status() );
		$this->assertSame( array( 'message' => 'Thank you. Your registration has been received.' ), $response->get_data() );
	}

	public function test_rest_errors_store_nothing(): void {
		$response = $this->rest( $this->input( array( 'email' => 'nope' ) ) );
		$data     = $response->get_data();
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'perfwarranty_invalid', $data['code'] );
		$this->assertSame( 'email', $data['data']['field'] );
		$this->assertSame( 'Enter a valid email address.', $data['data']['errors']['email'] );

		$long = $this->rest( $this->input( array( 'serial' => str_repeat( 'a', 81 ) ) ) );
		$this->assertStringContainsString( 'Serial number', $long->get_data()['message'] );
		$this->assertSame( 400, $this->rest( $this->input( array( 'purchase_date' => '2999-01-01' ) ) )->get_status() );
		$noack = $this->input();
		unset( $noack['ack'] );
		$this->assertSame( 400, $this->rest( $noack )->get_status() );
		$this->assertSame( 400, $this->rest( array() )->get_status() );
		$this->assertCount( 0, $this->rows() );
	}

	public function test_hidden_and_foreign_fields_are_ignored(): void {
		update_option( Settings::OPTION, array( 'hidden_fields' => array( 'phone', 'order_ref' ) ) );
		Submit::process(
			$this->input(
				array(
					'phone'       => '555',
					'order_ref'   => 'A1',
					'status'      => 'void',
					'id'          => 99,
					'created_gmt' => '2000-01-01 00:00:00',
				)
			)
		);
		$row = $this->rows()[0];
		$this->assertNull( $row['phone'] );
		$this->assertNull( $row['order_ref'] );
		$this->assertSame( 'registered', $row['status'] );
		$this->assertNotSame( '99', $row['id'] );
		$this->assertNotSame( '2000-01-01 00:00:00', $row['created_gmt'] );
	}

	public function test_text_and_many_per_email(): void {
		add_filter(
			'perfwarranty_rate_limit_visitor',
			static function () {
				return 100;
			}
		);
		Submit::process( $this->input( array( 'serial' => "' OR 1=1 --" ) ) );
		$this->assertSame( "' OR 1=1 --", $this->rows()[0]['serial'] );
		for ( $i = 0; $i < 20; $i++ ) {
			Submit::process( $this->input( array( 'serial' => 'S' . $i ) ) );
		}
		$this->assertCount( 21, $this->rows() );
	}

	public function test_no_ip_user_agent_or_user_is_stored(): void {
		$_SERVER['REMOTE_ADDR']     = '203.0.113.9';
		$_SERVER['HTTP_USER_AGENT'] = 'LabAgent/1.0';
		$admin                      = self::factory()->user->create( $this->boss() );
		wp_set_current_user( $admin );
		$this->rest( $this->input() );
		$joined = implode( '|', $this->rows()[0] );
		foreach ( array( '203.0.113.9', 'LabAgent', 'bossuser', 'boss@example.org' ) as $needle ) {
			$this->assertStringNotContainsString( $needle, $joined );
		}
	}

	public function test_admin_post_stores_only_typed_values(): void {
		$_SERVER['REMOTE_ADDR']     = '203.0.113.9';
		$_SERVER['HTTP_USER_AGENT'] = 'LabAgent/1.0';
		// The COMMIT in tear_down() keeps users, so this test uses its own login.
		wp_set_current_user(
			self::factory()->user->create(
				array(
					'role'       => 'administrator',
					'user_login' => 'postboss',
					'user_email' => 'postboss@example.org',
				)
			)
		);
		$return    = home_url( '/register/' );
		$_POST     = $this->input( array( 'perfwarranty_return' => $return ) );
		$location  = '';
		$intercept = static function ( $to ) use ( &$location ) {
			$location = $to;
			throw new \RuntimeException( 'redirected' );
		};
		add_filter( 'wp_redirect', $intercept );
		try {
			Submit::handle_post();
			$this->fail( 'handle_post() should redirect' );
		} catch ( \RuntimeException $e ) {
			$this->assertSame( 'redirected', $e->getMessage() );
		} finally {
			$_POST = array();
		}
		$this->assertSame( $return . '#perfwarranty-done', $location );
		$rows = $this->rows();
		$this->assertCount( 1, $rows );
		$joined = implode( '|', $rows[0] );
		foreach ( array( '203.0.113.9', 'LabAgent', 'postboss', 'postboss@example.org' ) as $needle ) {
			$this->assertStringNotContainsString( $needle, $joined );
		}
	}

	public function test_rest_honeypot_answers_success_and_stores_nothing(): void {
		$fired = 0;
		add_action(
			'perfwarranty_registered',
			static function () use ( &$fired ) {
				++$fired;
			}
		);
		$response = $this->rest( $this->input( array( 'perfwarranty_extra' => 'bot' ) ) );
		$this->assertSame( 201, $response->get_status() );
		$this->assertSame( array( 'message' => 'Thank you. Your registration has been received.' ), $response->get_data() );
		$this->assertCount( 0, $this->rows() );
		$this->assertSame( 0, $fired );
	}

	/**
	 * An administrator's details.
	 *
	 * @return array<string,string>
	 */
	private function boss(): array {
		return array(
			'role'       => 'administrator',
			'user_login' => 'bossuser',
			'user_email' => 'boss@example.org',
		);
	}

	public function test_redirect_target(): void {
		$return = home_url( '/register/' );
		$ok     = array( 'id' => 1 );
		$this->assertSame( $return . '#perfwarranty-done', Submit::redirect_target( array( 'perfwarranty_return' => $return . '#x' ), $ok ) );
		$second = array(
			'perfwarranty_return'   => $return,
			'perfwarranty_instance' => '2',
		);
		$this->assertSame( $return . '#perfwarranty-done-2', Submit::redirect_target( $second, $ok ) );
		$bad = Submit::process( $this->input( array( 'email' => 'x' ) ) );
		$this->assertSame( $return . '#perfwarranty-error-email', Submit::redirect_target( array( 'perfwarranty_return' => $return ), $bad ) );
		$this->assertSame( home_url( '/' ) . '#perfwarranty-done', Submit::redirect_target( array( 'perfwarranty_return' => 'https://evil.example/x' ), $ok ) );
	}
}
