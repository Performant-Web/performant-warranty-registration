<?php
/**
 * The settings registry (CORE C2, SPEC §9, §7, F1, F4).
 *
 * @package Performant\WarrantyRegistration
 */

namespace Performant\WarrantyRegistration\Tests\Core;

use Performant\WarrantyRegistration\Core\Settings;
use WP_Error;
use WP_UnitTestCase;

/**
 * Covers Core\Settings.
 */
class SettingsTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		delete_option( 'perfwarranty_settings' );
		delete_option( 'perfwarranty_keep_data' );
	}

	/**
	 * The defaults the issue and SPEC §9 name.
	 *
	 * @return array<string,mixed>
	 */
	private function expected_defaults(): array {
		return array(
			'hidden_fields'   => array(),
			'privacy_text'    => 'I agree that my details are stored by this site to record my warranty registration.',
			'success_message' => 'Thank you. Your registration has been received.',
			'receipt'         => true,
			'owner_notice'    => false,
			'owner_email'     => '',
			'warranty_terms'  => array(
				'default' => 0,
				'rules'   => array(),
			),
		);
	}

	public function test_invalid_warranty_terms_save_nothing() {
		Settings::save( array( 'success_message' => 'Hello' ) );
		$result = Settings::save(
			array(
				'success_message' => 'Changed',
				'warranty_terms'  => array( 'default' => 121 ),
			)
		);
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'Hello', Settings::get( 'success_message' ) );
		$this->assertSame( 0, Settings::get( 'warranty_terms' )['default'] );
	}

	public function test_save_without_warranty_terms_keeps_the_rules() {
		$terms = array(
			'default' => 12,
			'rules'   => array(
				array(
					'model'  => 'X100',
					'months' => 24,
				),
			),
		);
		$this->assertTrue( Settings::save( array( 'warranty_terms' => $terms ) ) );
		$this->assertTrue( Settings::save( array( 'success_message' => 'Hi' ) ) );
		$this->assertSame( $terms, Settings::get( 'warranty_terms' ) );
	}

	/**
	 * Input that switches the owner's notice on with an address.
	 *
	 * @param string $email Address.
	 * @return array<string,mixed>
	 */
	private function notice( string $email ): array {
		return array(
			'owner_notice' => true,
			'owner_email'  => $email,
		);
	}

	public function test_defaults_and_all_on_a_fresh_site() {
		$this->assertSame( $this->expected_defaults(), Settings::defaults() );
		$this->assertSame( $this->expected_defaults(), Settings::all() );
		$this->assertSame( array(), Settings::hidden_fields() );
		$this->assertTrue( Settings::get( 'receipt' ) );
		$this->assertFalse( Settings::get( 'owner_notice' ) );
	}

	public function test_unknown_key_is_null_and_stored_unknown_keys_are_dropped() {
		$this->assertNull( Settings::get( 'nope' ) );
		update_option(
			'perfwarranty_settings',
			array(
				'nope'    => 'x',
				'receipt' => false,
			),
			false
		);
		$all = Settings::all();
		$this->assertArrayNotHasKey( 'nope', $all );
		$this->assertFalse( $all['receipt'] );
		$this->assertNull( Settings::get( 'nope' ) );
	}

	/**
	 * Each bad value with its field and message.
	 *
	 * @return array<string,array{0:array<string,mixed>,1:string,2:string}>
	 */
	public function bad_values(): array {
		$cant_hide = "Model, serial number, purchase date, name and email can't be hidden.";
		return array(
			'hide email'          => array( array( 'hidden_fields' => array( 'email' ) ), 'hidden_fields', $cant_hide ),
			'hide model'          => array( array( 'hidden_fields' => array( 'dealer', 'model' ) ), 'hidden_fields', $cant_hide ),
			'hidden not a list'   => array( array( 'hidden_fields' => 'phone' ), 'hidden_fields', $cant_hide ),
			'empty privacy'       => array( array( 'privacy_text' => '  ' ), 'privacy_text', 'Enter the privacy checkbox text.' ),
			'long privacy'        => array( array( 'privacy_text' => str_repeat( 'a', 301 ) ), 'privacy_text', 'The privacy checkbox text is too long (at most 300 characters).' ),
			'empty success'       => array( array( 'success_message' => '' ), 'success_message', 'Enter the success message.' ),
			'long success'        => array( array( 'success_message' => str_repeat( 'é', 301 ) ), 'success_message', 'The success message is too long (at most 300 characters).' ),
			'bad receipt'         => array( array( 'receipt' => 'maybe' ), 'receipt', 'Choose on or off.' ),
			'bad owner email'     => array( array( 'owner_email' => 'x' ), 'owner_email', "Enter a valid email address for the owner's notice." ),
			'notice, no address'  => array( $this->notice( '' ), 'owner_email', "Enter the address the owner's notice goes to." ),
			'notice, bad address' => array( $this->notice( 'x' ), 'owner_email', "Enter a valid email address for the owner's notice." ),
			'notice alone'        => array( array( 'owner_notice' => true ), 'owner_email', "Enter the address the owner's notice goes to." ),
			'one bad among good'  => array(
				array(
					'receipt'      => false,
					'privacy_text' => '',
				),
				'privacy_text',
				'Enter the privacy checkbox text.',
			),
		);
	}

	/**
	 * A bad value is refused with its message and field, and nothing is saved.
	 *
	 * @dataProvider bad_values
	 *
	 * @param array<string,mixed> $input   Input.
	 * @param string              $field   Field named in the error.
	 * @param string              $message Message.
	 */
	public function test_bad_value_is_refused_and_nothing_saved( array $input, string $field, string $message ) {
		update_option( 'perfwarranty_settings', array( 'success_message' => 'Before.' ), false );

		$result = Settings::save( $input );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'perfwarranty_invalid_setting', $result->get_error_code() );
		$this->assertSame( $message, $result->get_error_message() );
		$this->assertSame( array( 'field' => $field ), $result->get_error_data() );
		$this->assertSame( array( 'success_message' => 'Before.' ), get_option( 'perfwarranty_settings' ) );
	}

	public function test_good_values_save_and_unknown_input_keys_are_ignored() {
		$result = Settings::save(
			array(
				'privacy_text'    => ' <b>I agree.</b> ',
				'success_message' => 'Thanks!',
				'receipt'         => '0',
				'unknown'         => 'ignored',
			)
		);

		$this->assertTrue( $result );
		$stored = get_option( 'perfwarranty_settings' );
		$this->assertArrayNotHasKey( 'unknown', $stored );
		$this->assertSame( 'I agree.', Settings::get( 'privacy_text' ) );
		$this->assertSame( 'Thanks!', Settings::get( 'success_message' ) );
		$this->assertFalse( Settings::get( 'receipt' ) );
		$this->assertNull( Settings::get( 'unknown' ) );
	}

	public function test_hidden_fields_are_deduplicated_in_form_order() {
		$this->assertTrue( Settings::save( array( 'hidden_fields' => array( 'phone', 'phone', 'dealer' ) ) ) );
		$this->assertSame( array( 'dealer', 'phone' ), Settings::hidden_fields() );

		$this->assertTrue( Settings::save( array( 'hidden_fields' => array() ) ) );
		$this->assertSame( array(), Settings::hidden_fields() );
	}

	public function test_owner_notice_saves_with_a_valid_address() {
		$this->assertTrue( Settings::save( $this->notice( 'owner@example.com' ) ) );
		$this->assertTrue( Settings::get( 'owner_notice' ) );
		$this->assertSame( 'owner@example.com', Settings::get( 'owner_email' ) );

		// Clearing the address while the notice stays on is refused.
		$result = Settings::save( array( 'owner_email' => '' ) );
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'owner@example.com', Settings::get( 'owner_email' ) );
	}

	public function test_options_are_not_autoloaded() {
		$this->assertTrue( Settings::save( array( 'receipt' => false ) ) );
		Settings::set_keep_data( true );
		wp_cache_delete( 'alloptions', 'options' );

		$autoloaded = wp_load_alloptions();
		$this->assertArrayNotHasKey( 'perfwarranty_settings', $autoloaded );
		$this->assertArrayNotHasKey( 'perfwarranty_keep_data', $autoloaded );
	}

	public function test_keep_data() {
		$this->assertFalse( Settings::keep_data() );
		Settings::set_keep_data( true );
		$this->assertSame( '1', get_option( 'perfwarranty_keep_data' ) );
		$this->assertTrue( Settings::keep_data() );
		Settings::set_keep_data( false );
		$this->assertSame( '0', get_option( 'perfwarranty_keep_data' ) );
		$this->assertFalse( Settings::keep_data() );
	}
}
