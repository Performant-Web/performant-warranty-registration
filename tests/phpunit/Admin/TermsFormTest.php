<?php
/**
 * Admin\TermsForm: the warranty-length editor (SPEC §9, F9).
 *
 * @package Performant\WarrantyRegistration
 */

namespace Performant\WarrantyRegistration\Tests\Admin;

use Performant\WarrantyRegistration\Admin\TermsForm;
use Performant\WarrantyRegistration\Core\Settings;
use Performant\WarrantyRegistration\Warranty\Terms;
use WP_Error;
use WP_UnitTestCase;
use WPDieException;

// phpcs:disable WordPress.Security.NonceVerification -- tests drive the handler with crafted requests.

/**
 * Covers TermsForm::save_request() and render().
 */
class TermsFormTest extends WP_UnitTestCase {

	public function tear_down(): void {
		$_POST    = array();
		$_REQUEST = array();
		Terms::reset();
		parent::tear_down();
	}

	/**
	 * Become a user and post the editor.
	 *
	 * @param string $role  Role.
	 * @param array  $terms The perfwarranty_terms value.
	 * @param bool   $nonce Send a valid nonce.
	 */
	private function as_role( string $role, array $terms, bool $nonce = true ): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
		$_POST    = array(
			'perfwarranty_terms' => $terms,
			'_wpnonce'           => $nonce ? wp_create_nonce( TermsForm::ACTION ) : 'bad',
		);
		$_REQUEST = $_POST;
	}

	private function good(): array {
		return array(
			'default' => '12',
			'rules'   => array(
				array(
					'model'  => 'Pro 2',
					'months' => '24',
				),
				array(
					'model'  => 'Mini',
					'months' => '6',
				),
				array(
					'model'  => '',
					'months' => '',
				),
			),
		);
	}

	private function seed(): void {
		$this->as_role( 'administrator', $this->good() );
		$this->assertTrue( TermsForm::save_request() );
		Terms::reset();
	}

	public function test_admin_saves_default_and_rules(): void {
		$this->seed();
		$this->assertSame( 24, Terms::months_for( 'Pro 2' ) );
		$this->assertSame( 6, Terms::months_for( 'Mini' ) );
		$this->assertSame( 12, Terms::months_for( 'Other' ) );
	}

	public function test_editor_gets_403_and_nothing_is_saved(): void {
		$this->as_role( 'editor', $this->good() );
		try {
			TermsForm::save_request();
			$this->fail( 'Expected a 403.' );
		} catch ( WPDieException $e ) {
			$this->assertSame( 403, $e->getCode() );
		}
		$this->assertFalse( Terms::any() );
	}

	public function test_bad_nonce_gets_403_and_nothing_is_saved(): void {
		$this->as_role( 'administrator', $this->good(), false );
		try {
			TermsForm::save_request();
			$this->fail( 'Expected a 403.' );
		} catch ( WPDieException $e ) {
			$this->assertSame( 403, $e->getCode() );
		}
		$this->assertFalse( Terms::any() );
	}

	/**
	 * Out-of-range and non-numeric months save nothing.
	 *
	 * @dataProvider bad_months
	 * @param string $months Bad value.
	 */
	public function test_bad_months_keep_the_old_rules( string $months ): void {
		$this->seed();
		$this->as_role(
			'administrator',
			array(
				'default' => '',
				'rules'   => array(
					array(
						'model'  => 'Pro 2',
						'months' => $months,
					),
				),
			)
		);
		$result = TermsForm::save_request();
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertStringContainsString( 'Pro 2', $result->get_error_message() );
		Terms::reset();
		$this->assertSame( 24, Terms::months_for( 'Pro 2' ) );
		$this->assertSame( 12, Terms::months_for( 'Other' ) );
	}

	/**
	 * Bad months values.
	 */
	public static function bad_months(): array {
		return array( array( '0' ), array( '121' ), array( '1.5' ), array( 'abc' ) );
	}

	public function test_a_201st_rule_saves_nothing(): void {
		$this->seed();
		$rules = array();
		for ( $i = 0; $i < 201; $i++ ) {
			$rules[] = array(
				'model'  => 'M' . $i,
				'months' => '12',
			);
		}
		$this->as_role(
			'administrator',
			array(
				'default' => '',
				'rules'   => $rules,
			)
		);
		$result = TermsForm::save_request();
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertStringContainsString( '200', $result->get_error_message() );
		Terms::reset();
		$this->assertSame( 24, Terms::months_for( 'Pro 2' ) );
	}

	public function test_clearing_both_boxes_removes_a_rule(): void {
		$this->seed();
		$this->as_role(
			'administrator',
			array(
				'default' => '12',
				'rules'   => array(
					array(
						'model'  => '',
						'months' => '',
					),
					array(
						'model'  => 'Mini',
						'months' => '6',
					),
				),
			)
		);
		$this->assertTrue( TermsForm::save_request() );
		Terms::reset();
		$this->assertSame( 12, Terms::months_for( 'Pro 2' ), 'falls back to the default' );
		$this->assertSame( 6, Terms::months_for( 'Mini' ) );
	}

	public function test_empty_state_shows_with_no_rules(): void {
		ob_start();
		TermsForm::render();
		$html = ob_get_clean();
		$this->assertStringContainsString( 'No warranty lengths yet.', $html );
		$this->assertStringContainsString( 'never to the customer', $html );
		$this->assertSame( 3, substr_count( $html, '[model]' ) );
	}

	public function test_posted_values_are_escaped_when_redrawn(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		set_transient(
			'perfwarranty_terms_error_' . get_current_user_id(),
			array(
				'message' => 'Bad <b>x</b>',
				'input'   => array(
					'default' => '',
					'rules'   => array(
						array(
							'model'  => '"><img src=x onerror=alert(1)>',
							'months' => '0',
						),
					),
				),
			),
			60
		);
		ob_start();
		TermsForm::render();
		$html = ob_get_clean();
		$this->assertStringNotContainsString( '<img', $html );
		$this->assertStringContainsString( '&quot;&gt;&lt;img src=x onerror=alert(1)&gt;', $html );
		$this->assertStringContainsString( 'notice-error inline', $html );
		$this->assertStringNotContainsString( '<b>x</b>', $html );
	}
}
