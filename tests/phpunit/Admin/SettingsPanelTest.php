<?php
/**
 * Admin\SettingsPanel: the settings on the main screen (SPEC §9, F4).
 *
 * @package Performant\WarrantyRegistration
 */

namespace Performant\WarrantyRegistration\Tests\Admin;

use Performant\WarrantyRegistration\Admin\SettingsPanel;
use Performant\WarrantyRegistration\Core\Settings;
use Performant\WarrantyRegistration\Links\Orders;
use WP_Error;
use WP_UnitTestCase;
use WPDieException;

// phpcs:disable WordPress.Security.NonceVerification -- tests drive the handler with crafted requests.

/**
 * Covers SettingsPanel::save_request().
 */
class SettingsPanelTest extends WP_UnitTestCase {

	public function tear_down(): void {
		$_POST    = array();
		$_REQUEST = array();
		parent::tear_down();
	}

	/**
	 * Become a user and set the request.
	 *
	 * @param string $role  Role.
	 * @param array  $post  Fields.
	 * @param bool   $nonce Send a valid nonce.
	 */
	private function as_role( string $role, array $post, bool $nonce = true ): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
		$_POST    = $post + ( $nonce ? array( '_wpnonce' => wp_create_nonce( SettingsPanel::ACTION ) ) : array( '_wpnonce' => 'bad' ) );
		$_REQUEST = $_POST;
	}

	private function base(): array {
		return array(
			'receipt'         => '1',
			'shown'           => array( 'dealer', 'phone' ),
			'privacy_text'    => 'I agree.',
			'success_message' => 'Thanks.',
		);
	}

	public function test_admin_save_stores_each_field(): void {
		$this->as_role(
			'administrator',
			array(
				'owner_notice'    => '1',
				'owner_email'     => 'owner@example.com',
				'privacy_text'    => 'Agree',
				'success_message' => 'Done',
				'keep_data'       => '1',
			) + $this->base()
		);
		$this->assertTrue( SettingsPanel::save_request() );
		$this->assertTrue( Settings::get( 'owner_notice' ) );
		$this->assertSame( 'owner@example.com', Settings::get( 'owner_email' ) );
		$this->assertSame( 'Agree', Settings::get( 'privacy_text' ) );
		$this->assertSame( 'Done', Settings::get( 'success_message' ) );
		$this->assertTrue( Settings::get( 'receipt' ) );
		$this->assertSame( '1', get_option( Settings::KEEP_OPTION ) );
	}

	public function test_unticking_phone_hides_it(): void {
		// order_ref is only offered with WooCommerce; ticking it keeps it shown on both stacks.
		$shown = array( 'dealer' );
		if ( Orders::available() ) {
			$shown[] = 'order_ref';
		}
		$this->as_role( 'administrator', array( 'shown' => $shown ) + $this->base() );
		$this->assertTrue( SettingsPanel::save_request() );
		$this->assertSame( array( 'phone' ), Settings::hidden_fields() );
	}

	public function test_owner_notice_without_address_is_an_error_and_saves_nothing(): void {
		$this->as_role( 'administrator', array( 'owner_notice' => '1' ) + $this->base() );
		$result = SettingsPanel::save_request();
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'owner_email', $result->get_error_data()['field'] );
		$this->assertFalse( Settings::get( 'owner_notice' ) );
	}

	public function test_editor_gets_403_and_nothing_changes(): void {
		$this->as_role( 'editor', array( 'keep_data' => '1' ) + $this->base() );
		try {
			SettingsPanel::save_request();
			$this->fail( 'Expected a 403.' );
		} catch ( WPDieException $e ) {
			$this->assertSame( 403, $e->getCode() );
		}
		$this->assertNotSame( '1', get_option( Settings::KEEP_OPTION ) );
	}

	public function test_bad_nonce_is_refused_and_nothing_changes(): void {
		$this->as_role( 'administrator', array( 'keep_data' => '1' ) + $this->base(), false );
		try {
			SettingsPanel::save_request();
			$this->fail( 'Expected a refusal.' );
		} catch ( WPDieException $e ) {
			$this->assertSame( 403, $e->getCode() );
		}
		$this->assertNotSame( '1', get_option( Settings::KEEP_OPTION ) );
	}

	public function test_failed_save_is_kept_and_shown_next_to_its_field_once(): void {
		$this->as_role(
			'administrator',
			array(
				'owner_notice' => '1',
				'privacy_text' => 'Typed privacy text',
			) + $this->base()
		);
		unset( $_POST['receipt'] );
		$_REQUEST = $_POST;
		add_filter(
			'wp_redirect',
			static function () {
				throw new \RuntimeException( 'redirected' );
			}
		);
		try {
			SettingsPanel::handle();
			$this->fail( 'Expected a redirect.' );
		} catch ( \RuntimeException $e ) {
			$this->assertSame( 'redirected', $e->getMessage() );
		}
		$_POST = array();

		ob_start();
		SettingsPanel::render();
		$html = ob_get_clean();
		$this->assertMatchesRegularExpression( '/name="owner_email"[^>]*\/>\s*<div class="notice notice-error inline"><p class="description perfwarranty-field-error" role="alert">/', $html );
		$this->assertStringContainsString( 'value="Typed privacy text"', $html );
		$this->assertStringContainsString( 'name="owner_notice"', $html );
		$this->assertDoesNotMatchRegularExpression( '/name="receipt"[^>]*checked/', $html );

		ob_start();
		SettingsPanel::render();
		$again = ob_get_clean();
		$this->assertStringNotContainsString( 'perfwarranty-field-error', $again );
		$this->assertStringNotContainsString( 'Typed privacy text', $again );
	}

	public function test_rendered_panel_has_no_style_attribute(): void {
		ob_start();
		SettingsPanel::render();
		$this->assertStringNotContainsString( ' style=', ob_get_clean() );
	}
}
