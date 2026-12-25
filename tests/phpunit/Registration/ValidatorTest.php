<?php
/**
 * Registration\Validator: field rules, limits, the serial key, the purchase-date check (SPEC §8, §12 F1, F3).
 *
 * @package Performant\WarrantyRegistration
 */

namespace Performant\WarrantyRegistration\Tests\Registration;

use Performant\WarrantyRegistration\Registration\Validator;
use WP_UnitTestCase;

/**
 * Covers Validator.
 */
class ValidatorTest extends WP_UnitTestCase {

	private const TODAY = '2026-06-15';

	public function tear_down(): void {
		update_option( 'timezone_string', '' );
		parent::tear_down();
	}

	/**
	 * A valid input.
	 *
	 * @param array<string,mixed> $over Overrides.
	 * @return array<string,mixed>
	 */
	private static function input( array $over = array() ): array {
		return array_merge(
			array(
				'model'         => 'Model X',
				'serial'        => 'ab-1234',
				'purchase_date' => '2026-01-02',
				'dealer'        => 'Corner Shop',
				'dealer_id'     => '7',
				'name'          => 'Ann Example',
				'email'         => 'Ann@Example.com',
				'phone'         => '',
				'order_ref'     => 'A-1',
				'ack'           => '1',
			),
			$over
		);
	}

	/**
	 * Validate with a fixed today.
	 *
	 * @param array<string,mixed> $over   Overrides.
	 * @param string[]            $hidden Hidden fields.
	 * @return array{clean: array<string,mixed>, errors: array<string,string>}
	 */
	private static function check( array $over = array(), array $hidden = array() ): array {
		return Validator::validate( self::input( $over ), $hidden, self::TODAY );
	}

	public function test_valid_input_gives_the_clean_shape(): void {
		$result = self::check();
		$this->assertSame( array(), $result['errors'] );
		$this->assertSame(
			array(
				'model'         => 'Model X',
				'serial'        => 'ab-1234',
				'serial_key'    => 'AB1234',
				'purchase_date' => '2026-01-02',
				'dealer_name'   => 'Corner Shop',
				'dealer_id'     => 7,
				'name'          => 'Ann Example',
				'email'         => 'Ann@Example.com',
				'phone'         => null,
				'order_ref'     => 'A-1',
				'ack'           => true,
			),
			$result['clean']
		);
	}

	/**
	 * Each required field empty.
	 *
	 * @return array<string,array{string,string}>
	 */
	public static function required_fields(): array {
		return array(
			'model'         => array( 'model', 'Enter the model.' ),
			'serial'        => array( 'serial', 'Enter the serial number.' ),
			'purchase_date' => array( 'purchase_date', 'Enter the purchase date.' ),
			'dealer'        => array( 'dealer', 'Enter the dealer.' ),
			'name'          => array( 'name', 'Enter your name.' ),
			'email'         => array( 'email', 'Enter your email address.' ),
		);
	}

	/**
	 * A required field left empty gives its message.
	 *
	 * @dataProvider required_fields
	 *
	 * @param string $field   Field.
	 * @param string $message Expected message.
	 */
	public function test_required_field_empty( string $field, string $message ): void {
		$result = self::check( array( $field => "  \t " ) );
		$this->assertSame( array( $field => $message ), $result['errors'] );
	}

	public function test_hidden_dealer_is_not_required(): void {
		$result = self::check( array( 'dealer' => '' ), array( 'dealer' ) );
		$this->assertSame( array(), $result['errors'] );
		$this->assertSame( '', $result['clean']['dealer_name'] );
		$this->assertNull( $result['clean']['dealer_id'] );
	}

	public function test_errors_follow_field_order(): void {
		$result = self::check(
			array(
				'email' => '',
				'model' => '',
				'ack'   => '',
			)
		);
		$this->assertSame( array( 'model', 'email', 'ack' ), array_keys( $result['errors'] ) );
	}

	public function test_invalid_email_is_refused(): void {
		$this->assertSame( array( 'email' => 'Enter a valid email address.' ), self::check( array( 'email' => 'a@b' ) )['errors'] );
	}

	/**
	 * Purchase dates refused.
	 *
	 * @return array<string,array{string,string}>
	 */
	public static function bad_dates(): array {
		$format = 'Enter the purchase date as a real date (YYYY-MM-DD).';
		return array(
			'no 30 Feb'  => array( '2026-02-30', $format ),
			'tomorrow'   => array( 'tomorrow', $format ),
			'us format'  => array( '12/01/2025', $format ),
			'empty'      => array( '', 'Enter the purchase date.' ),
			'future'     => array( '2026-06-16', "The purchase date can't be in the future." ),
			'before1990' => array( '1989-12-31', "The purchase date can't be before 1 January 1990." ),
		);
	}

	/**
	 * A bad purchase date gives its message.
	 *
	 * @dataProvider bad_dates
	 *
	 * @param string $date    Posted date.
	 * @param string $message Expected message.
	 */
	public function test_bad_purchase_date( string $date, string $message ): void {
		$this->assertSame( array( 'purchase_date' => $message ), self::check( array( 'purchase_date' => $date ) )['errors'] );
	}

	public function test_boundary_dates_are_accepted(): void {
		$this->assertSame( array(), self::check( array( 'purchase_date' => self::TODAY ) )['errors'] );
		$this->assertSame( array(), self::check( array( 'purchase_date' => '1990-01-01' ) )['errors'] );
	}

	public function test_default_today_is_the_site_date(): void {
		update_option( 'timezone_string', 'Pacific/Auckland' );
		$today = current_time( 'Y-m-d' );
		$next  = gmdate( 'Y-m-d', (int) strtotime( $today . ' +1 day' ) );

		$this->assertSame( array(), Validator::validate( self::input( array( 'purchase_date' => $today ) ) )['errors'] );
		$this->assertSame(
			array( 'purchase_date' => "The purchase date can't be in the future." ),
			Validator::validate( self::input( array( 'purchase_date' => $next ) ) )['errors']
		);
	}

	/**
	 * Limited fields.
	 *
	 * @return array<string,array{string,int,string}>
	 */
	public static function limited_fields(): array {
		return array(
			'model'     => array( 'model', 120, 'Model' ),
			'serial'    => array( 'serial', 80, 'Serial number' ),
			'dealer'    => array( 'dealer', 160, 'Dealer' ),
			'name'      => array( 'name', 120, 'Name' ),
			'phone'     => array( 'phone', 40, 'Phone' ),
			'order_ref' => array( 'order_ref', 40, 'Order number' ),
		);
	}

	/**
	 * At the limit is fine; one over names the field.
	 *
	 * @dataProvider limited_fields
	 *
	 * @param string $field Field.
	 * @param int    $limit Limit.
	 * @param string $label Label.
	 */
	public function test_limits_in_characters( string $field, int $limit, string $label ): void {
		$this->assertSame( array(), self::check( array( $field => str_repeat( 'é', $limit ) ) )['errors'] );
		$this->assertSame(
			array( $field => "$label is too long (at most $limit characters)." ),
			self::check( array( $field => str_repeat( 'é', $limit + 1 ) ) )['errors']
		);
	}

	public function test_email_limit(): void {
		$at_limit = str_repeat( 'a', 190 - strlen( '@example.com' ) ) . '@example.com';
		$this->assertSame( array(), self::check( array( 'email' => $at_limit ) )['errors'] );
		$this->assertSame(
			array( 'email' => 'Email is too long (at most 190 characters).' ),
			self::check( array( 'email' => 'a' . $at_limit ) )['errors']
		);
	}

	public function test_hidden_phone_is_dropped(): void {
		$result = self::check( array( 'phone' => str_repeat( 'x', 500 ) ), array( 'phone' ) );
		$this->assertSame( array(), $result['errors'] );
		$this->assertNull( $result['clean']['phone'] );
	}

	public function test_model_cannot_be_hidden(): void {
		$this->assertSame( array( 'model' => 'Enter the model.' ), self::check( array( 'model' => '' ), array( 'model' ) )['errors'] );
	}

	public function test_ack_missing(): void {
		$input = self::input();
		unset( $input['ack'] );
		$this->assertSame(
			array( 'ack' => 'Tick the box to agree that your details are stored.' ),
			Validator::validate( $input, array(), self::TODAY )['errors']
		);
	}

	public function test_array_counts_as_empty(): void {
		$this->assertSame( array( 'model' => 'Enter the model.' ), self::check( array( 'model' => array( 'x' ) ) )['errors'] );
	}

	public function test_unknown_keys_are_ignored(): void {
		$result = self::check( array( 'ip' => '203.0.113.9' ) );
		$this->assertArrayNotHasKey( 'ip', $result['clean'] );
	}

	public function test_bad_dealer_id_is_dropped(): void {
		$this->assertNull( self::check( array( 'dealer_id' => '-3' ) )['clean']['dealer_id'] );
		$this->assertNull( self::check( array( 'dealer_id' => '2x' ) )['clean']['dealer_id'] );
	}

	/**
	 * Names kept as typed.
	 *
	 * @return array<string,array{string}>
	 */
	public static function kept_names(): array {
		return array(
			'script' => array( '<script>' ),
			'img'    => array( '"><img src=x onerror=alert(1)>' ),
			'rtl'    => array( 'سارة أحمد' ),
			'emoji'  => array( 'Ana 🔧 Silva' ),
		);
	}

	/**
	 * A name with markup, RTL or emoji is stored as typed.
	 *
	 * @dataProvider kept_names
	 *
	 * @param string $name Name.
	 */
	public function test_name_is_kept_as_typed( string $name ): void {
		$result = self::check( array( 'name' => $name ) );
		$this->assertSame( array(), $result['errors'] );
		$this->assertSame( $name, $result['clean']['name'] );
	}

	public function test_line_breaks_become_spaces(): void {
		$this->assertSame( 'Ann Bcc: x@example.com', self::check( array( 'name' => "Ann\r\nBcc: x@example.com" ) )['clean']['name'] );
	}

	public function test_sql_like_serial_is_text(): void {
		$clean = self::check( array( 'serial' => "' OR 1=1 --" ) )['clean'];
		$this->assertSame( "' OR 1=1 --", $clean['serial'] );
		$this->assertSame( "'OR1=1", $clean['serial_key'] );
	}

	public function test_serial_key(): void {
		$this->assertSame( 'AB1234', Validator::serial_key( 'ab-123 4' ) );
		$this->assertSame( 'AB1234', Validator::serial_key( " ab\u{2013}123 4 " ) );
		$this->assertSame( 'AB1234', Validator::serial_key( "AB\u{2011}1234" ) );
		$this->assertSame( '', Validator::serial_key( '---' ) );
		$this->assertSame( array( 'serial' => 'Enter the serial number.' ), self::check( array( 'serial' => '---' ) )['errors'] );
	}

	public function test_labels(): void {
		$this->assertSame( 'Serial number', Validator::label( 'serial' ) );
		$this->assertSame( 'Order number', Validator::label( 'order_ref' ) );
	}
}
