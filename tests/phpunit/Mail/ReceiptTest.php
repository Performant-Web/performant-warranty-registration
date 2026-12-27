<?php
/**
 * The registrant's receipt (SPEC F4, §12 P6 MailTest).
 *
 * @package Performant\WarrantyRegistration
 */

namespace Performant\WarrantyRegistration\Tests\Mail;

use Performant\WarrantyRegistration\Core\Settings;
use Performant\WarrantyRegistration\Mail\Receipt;
use Performant\WarrantyRegistration\Registration\Repository;
use Performant\WarrantyRegistration\Registration\Table;
use WP_Error;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- tests drop and recreate the table.

/**
 * Covers Mail\Receipt.
 */
class ReceiptTest extends WP_UnitTestCase {

	/**
	 * Every wp_mail() call, by its arguments, captured before sending.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	private array $mails = array();

	public function set_up(): void {
		parent::set_up();
		delete_option( Settings::OPTION );
		delete_option( Receipt::ERROR_OPTION );
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->drop();
		Table::create();
		$this->mails = array();
		add_filter( 'pre_wp_mail', array( $this, 'catch_mail' ), 10, 2 );
	}

	public function tear_down(): void {
		global $wpdb;
		$this->drop();
		$wpdb->query( 'COMMIT' );
		parent::tear_down();
	}

	private function drop(): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', Table::name() ) );
	}

	/**
	 * Record the mail and report it sent.
	 *
	 * @param mixed               $pre  Short-circuit value.
	 * @param array<string,mixed> $atts wp_mail() arguments.
	 */
	public function catch_mail( $pre, array $atts ): bool {
		$this->mails[] = $atts;
		return true;
	}

	/**
	 * Store a row (directly, so values the validator would clean reach Receipt) and fire the action.
	 *
	 * @param array<string,mixed> $over Overrides.
	 */
	private function register( array $over = array() ): int {
		$id = Repository::insert(
			array_merge(
				array(
					'model'         => 'X1',
					'serial'        => 'SN-100',
					'serial_key'    => 'SN100',
					'purchase_date' => '2024-01-02',
					'dealer_name'   => 'Corner Shop',
					'name'          => 'Ann',
					'email'         => 'ann@example.com',
					'phone'         => '555 0101',
					'ack_gmt'       => current_time( 'mysql', true ),
				),
				$over
			)
		);
		$this->assertGreaterThan( 0, $id );
		do_action( 'perfwarranty_registered', $id );
		return $id;
	}

	public function test_a_registration_sends_one_receipt_with_what_was_entered(): void {
		$id = $this->register();
		$this->assertCount( 1, $this->mails );
		$mail = $this->mails[0];
		$this->assertSame( 'ann@example.com', $mail['to'] );
		$this->assertEmpty( $mail['headers'] );
		$this->assertEmpty( $mail['attachments'] );
		$body = $mail['message'];
		foreach ( array( 'Model: X1', 'Serial number: SN-100', 'Purchase date: 2024-01-02', 'Dealer: Corner Shop', 'Name: Ann', 'Email: ann@example.com', 'Phone: 555 0101' ) as $line ) {
			$this->assertStringContainsString( $line, $body );
		}
		$this->assertStringNotContainsString( 'Order number', $body, 'an empty field is left out' );
		$row = Repository::find( $id );
		$this->assertStringContainsString( 'Registered on: ' . wp_date( get_option( 'date_format' ), strtotime( $row['created_gmt'] . ' UTC' ) ), $body );

		preg_match_all( '#https?://\S+#', $body, $links );
		$this->assertSame( array( home_url( '/' ) ), $links[0], 'no link but the site address' );
		preg_match_all( '/[^\s@:]+@[^\s@]+/', $body, $addresses );
		$this->assertSame( array( 'ann@example.com' ), $addresses[0], 'no other address' );
		$this->assertStringNotContainsString( '<', $body, 'plain text, no markup of ours' );
	}

	public function test_a_flagged_duplicate_gets_a_receipt_too(): void {
		$this->register();
		$id = $this->register();
		$this->assertSame( 'needs_review', Repository::find( $id )['status'] );
		$this->assertCount( 2, $this->mails );
	}

	public function test_no_receipt_when_switched_off(): void {
		Settings::save( array( 'receipt' => false ) );
		$this->register();
		$this->assertSame( array(), $this->mails );
	}

	public function test_no_receipt_for_a_missing_row(): void {
		do_action( 'perfwarranty_registered', 999999 );
		$this->assertSame( array(), $this->mails );
	}

	public function test_a_line_break_in_the_name_adds_no_header(): void {
		add_filter( 'option_blogname', static fn() => "Shop\r\nBcc: y@example.com" );
		$this->register( array( 'name' => "Ann\r\nBcc: x@example.com" ) );
		$mail = $this->mails[0];
		$this->assertDoesNotMatchRegularExpression( '/[\r\n]/', $mail['subject'] );
		$this->assertDoesNotMatchRegularExpression( '/[\r\n]/', $mail['to'] );
		$this->assertEmpty( $mail['headers'] );
		$this->assertStringNotContainsString( "\nBcc", $mail['message'] );

		// The mail as PHPMailer builds it (no dev-stack capture in the way): no Bcc header.
		remove_all_filters( 'pre_wp_mail' );
		reset_phpmailer_instance();
		$this->register(
			array(
				'name'       => "Ann\r\nBcc: x@example.com",
				'serial'     => 'SN-2',
				'serial_key' => 'SN2',
			)
		);
		$this->assertFalse( get_option( Receipt::ERROR_OPTION ), 'sent' );
		$sent = tests_retrieve_phpmailer_instance()->get_sent();
		$this->assertIsObject( $sent );
		$this->assertDoesNotMatchRegularExpression( '/^Bcc:/mi', $sent->header );
		$this->assertDoesNotMatchRegularExpression( '/[\r\n]/', $sent->subject );
	}

	public function test_markup_in_the_name_is_plain_text(): void {
		$this->register( array( 'name' => '<script>alert(1)</script>' ) );
		$this->assertStringContainsString( 'Name: <script>alert(1)</script>', $this->mails[0]['message'] );
	}

	public function test_the_filter_replaces_subject_and_body(): void {
		add_filter(
			'perfwarranty_receipt_message',
			static fn( $message, $row ) => array(
				'subject' => 'Thanks ' . $row['model'],
				'body'    => 'Custom body',
			),
			10,
			2
		);
		$this->register();
		$this->assertSame( 'Thanks X1', $this->mails[0]['subject'] );
		$this->assertSame( 'Custom body', $this->mails[0]['message'] );
	}

	public function test_a_filter_result_of_the_wrong_shape_falls_back_to_ours(): void {
		add_filter( 'perfwarranty_receipt_message', static fn() => array( 'subject' => 'Only a subject' ) );
		$this->register();
		$this->assertStringStartsWith( 'Your product registration at', $this->mails[0]['subject'] );
		$this->assertStringContainsString( 'Model: X1', $this->mails[0]['message'] );
	}

	public function test_a_failed_send_keeps_the_row_and_records_the_error(): void {
		remove_filter( 'pre_wp_mail', array( $this, 'catch_mail' ) );
		add_filter(
			'pre_wp_mail',
			static function () {
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core's action, fired as wp_mail() does.
				do_action( 'wp_mail_failed', new WP_Error( 'wp_mail_failed', 'SMTP connect() failed' ) );
				return false;
			}
		);
		// Other plugins (WooCommerce) may listen on wp_mail_failed too, so count our listener by its absence.
		$listeners_before = self::listener_count( 'wp_mail_failed' );
		$id               = $this->register();

		$this->assertNotNull( Repository::find( $id ) );
		$error = get_option( Receipt::ERROR_OPTION );
		$this->assertSame( 'receipt', $error['which'] );
		$this->assertSame( 'SMTP connect() failed', $error['error'] );
		$this->assertMatchesRegularExpression( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $error['time_gmt'] );
		wp_cache_delete( 'alloptions', 'options' );
		$this->assertArrayNotHasKey( Receipt::ERROR_OPTION, wp_load_alloptions() );
		$this->assertSame( $listeners_before, self::listener_count( 'wp_mail_failed' ), 'the listener is removed after the send' );
	}

	/**
	 * Number of callbacks on a hook across all priorities.
	 *
	 * @param string $hook Hook name.
	 */
	private static function listener_count( string $hook ): int {
		global $wp_filter;
		$count = 0;
		foreach ( $wp_filter[ $hook ]->callbacks ?? array() as $callbacks ) {
			$count += count( $callbacks );
		}
		return $count;
	}

	public function test_a_failure_without_an_error_says_wp_mail_returned_false(): void {
		remove_filter( 'pre_wp_mail', array( $this, 'catch_mail' ) );
		add_filter( 'pre_wp_mail', '__return_false' );
		$this->register();
		$this->assertSame( 'wp_mail() returned false', get_option( Receipt::ERROR_OPTION )['error'] );
	}
}
