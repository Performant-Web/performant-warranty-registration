<?php
/**
 * The owner's notice (SPEC F4).
 *
 * @package Performant\WarrantyRegistration
 */

namespace Performant\WarrantyRegistration\Tests\Mail;

use Performant\WarrantyRegistration\Core\Settings;
use Performant\WarrantyRegistration\Mail\OwnerNotice;
use Performant\WarrantyRegistration\Mail\Receipt;
use Performant\WarrantyRegistration\Registration\Repository;
use Performant\WarrantyRegistration\Registration\Table;
use WP_Error;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- tests drop and recreate the table.

/**
 * Covers Mail\OwnerNotice.
 */
class OwnerNoticeTest extends WP_UnitTestCase {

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

	private function switch_on(): void {
		$this->assertTrue(
			Settings::save(
				array(
					'owner_notice' => true,
					'owner_email'  => 'owner@example.com',
				)
			)
		);
	}

	/**
	 * The mails sent to the owner.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function owner_mails(): array {
		return array_values( array_filter( $this->mails, static fn( $mail ) => 'owner@example.com' === $mail['to'] ) );
	}

	/**
	 * Store a row directly and fire the action.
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
					'order_ref'     => 'A-77',
					'ack_gmt'       => current_time( 'mysql', true ),
				),
				$over
			)
		);
		$this->assertGreaterThan( 0, $id );
		do_action( 'perfwarranty_registered', $id );
		return $id;
	}

	public function test_off_by_default_only_the_receipt_is_sent(): void {
		$this->register();
		$this->assertCount( 1, $this->mails );
		$this->assertSame( 'ann@example.com', $this->mails[0]['to'] );
	}

	public function test_no_notice_without_a_valid_address(): void {
		update_option(
			Settings::OPTION,
			array(
				'owner_notice' => true,
				'owner_email'  => 'not an address',
				'receipt'      => false,
			)
		);
		$this->register();
		$this->assertSame( array(), $this->mails );
	}

	public function test_switched_on_one_notice_goes_to_the_owner_with_every_field_and_the_link(): void {
		$this->switch_on();
		$id    = $this->register();
		$mails = $this->owner_mails();
		$this->assertCount( 1, $mails );
		$mail = $mails[0];
		$this->assertSame( 'New product registration: X1 SN-100', $mail['subject'] );
		$this->assertEmpty( $mail['headers'] );
		$body = $mail['message'];
		foreach ( array( 'Model: X1', 'Serial number: SN-100', 'Purchase date: 2024-01-02', 'Dealer: Corner Shop', 'Name: Ann', 'Email: ann@example.com', 'Phone: 555 0101', 'Order number: A-77', 'Status: Registered' ) as $line ) {
			$this->assertStringContainsString( $line . "\n", $body );
		}
		$row    = Repository::find( $id );
		$format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		$this->assertStringContainsString( 'Registered on: ' . wp_date( $format, strtotime( $row['created_gmt'] . ' UTC' ) ), $body );
		$url = admin_url( 'tools.php?page=performant-warranty-registration&registration=' . $id );
		$this->assertStringContainsString( "\n\nOpen it: " . $url . "\n", $body );
		$this->assertLessThan( strpos( $body, 'Serial number:' ), strpos( $body, 'Model:' ), 'form order' );
	}

	public function test_a_needs_review_row_is_flagged_in_the_subject(): void {
		$this->switch_on();
		$this->register();
		$id = $this->register();
		$this->assertSame( 'needs_review', Repository::find( $id )['status'] );
		$mails = $this->owner_mails();
		$this->assertCount( 2, $mails );
		$this->assertStringStartsWith( 'New product registration:', $mails[0]['subject'] );
		$this->assertStringStartsWith( '[Needs review] ', $mails[1]['subject'] );
		$this->assertStringContainsString( 'Status: Needs review', $mails[1]['message'] );
	}

	public function test_a_line_break_in_the_model_adds_no_header(): void {
		$this->switch_on();
		$this->register( array( 'model' => "X\nBcc: y@example.com" ) );
		$mail = $this->owner_mails()[0];
		$this->assertDoesNotMatchRegularExpression( '/[\r\n]/', $mail['subject'] );
		$this->assertEmpty( $mail['headers'] );
		$this->assertStringNotContainsString( "\nBcc", $mail['message'] );
	}

	public function test_a_failed_send_keeps_the_row_and_records_the_error(): void {
		$this->switch_on();
		remove_filter( 'pre_wp_mail', array( $this, 'catch_mail' ) );
		add_filter(
			'pre_wp_mail',
			static function ( $pre, $atts ) {
				if ( 'owner@example.com' !== $atts['to'] ) {
					return true;
				}
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core's action, fired as wp_mail() does.
				do_action( 'wp_mail_failed', new WP_Error( 'wp_mail_failed', 'SMTP connect() failed' ) );
				return false;
			},
			10,
			2
		);
		$id = $this->register();

		$this->assertNotNull( Repository::find( $id ) );
		$error = get_option( Receipt::ERROR_OPTION );
		$this->assertSame( 'owner_notice', $error['which'] );
		$this->assertSame( 'SMTP connect() failed', $error['error'] );
	}

	public function test_preview_sends_nothing_and_returns_the_sample(): void {
		$this->switch_on();
		$preview = OwnerNotice::preview();
		$this->assertSame( array(), $this->mails, 'pre_wp_mail not called' );
		$this->assertSame( 'New product registration: Example model SN-0001', $preview['subject'] );
		foreach ( array( 'Model: Example model', 'Serial number: SN-0001', 'Purchase date: ' . wp_date( 'Y-m-d' ), 'Name: Example Customer', 'Email: customer@example.com', 'Status: Registered', 'Registered on: ', 'Open it: ' ) as $line ) {
			$this->assertStringContainsString( $line, $preview['body'] );
		}
	}
}
