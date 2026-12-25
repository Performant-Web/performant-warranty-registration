<?php
/**
 * The block and the shortcode (SPEC §9 components 5 and 6, F1).
 *
 * @package Performant\WarrantyRegistration
 */

namespace Performant\WarrantyRegistration\Tests\Form;

use Performant\WarrantyRegistration\Form\Renderer;
use WP_UnitTestCase;

/**
 * Covers Form\Block and Form\Shortcode.
 */
class BlockTest extends WP_UnitTestCase {

	private const MARK = 'name="action" value="perfwarranty_submit"';

	public function set_up(): void {
		parent::set_up();
		Renderer::reset();
	}

	public function test_block_is_registered_dynamic_without_attributes(): void {
		$type = \WP_Block_Type_Registry::get_instance()->get_registered( 'performant/warranty-form' );
		$this->assertNotNull( $type );
		$this->assertTrue( $type->is_dynamic() );
		$json = json_decode( (string) file_get_contents( PERFWARRANTY_DIR . '/assets/block/block.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local file.
		$this->assertArrayNotHasKey( 'attributes', $json );
	}

	public function test_block_prints_the_form(): void {
		$this->assertStringContainsString( self::MARK, do_blocks( '<!-- wp:performant/warranty-form /-->' ) );
	}

	public function test_shortcode_prints_the_form_and_ignores_attributes_and_content(): void {
		$this->assertStringContainsString( self::MARK, do_shortcode( '[performant_warranty_form]' ) );
		$out = do_shortcode( '[performant_warranty_form foo="bar"]Text[/performant_warranty_form]' );
		$this->assertStringContainsString( self::MARK, $out );
		$this->assertStringNotContainsString( '>Text<', $out );
		$this->assertSame( 1, substr_count( $out, self::MARK ) );
	}

	public function test_both_print_nothing_in_a_feed(): void {
		global $wp_query;
		$wp_query->is_feed = true;
		$this->assertSame( '', do_blocks( '<!-- wp:performant/warranty-form /-->' ) );
		$this->assertSame( '', do_shortcode( '[performant_warranty_form]' ) );
		$wp_query->is_feed = false;
	}
}
