<?php
/**
 * The dynamic block that prints the form (SPEC §9 component 5, §11).
 *
 * @package Performant\WarrantyRegistration
 */

namespace Performant\WarrantyRegistration\Form;

/**
 * Registers `performant/warranty-form`. Dynamic: the saved content is only the block comment.
 */
final class Block {

	public const NAME = 'performant/warranty-form';

	/**
	 * Register the block from assets/block/block.json.
	 */
	public static function register(): void {
		if ( \WP_Block_Type_Registry::get_instance()->is_registered( self::NAME ) ) {
			return;
		}
		register_block_type(
			PERFWARRANTY_DIR . '/assets/block',
			array( 'render_callback' => array( self::class, 'render' ) )
		);
	}

	/**
	 * The form, or nothing in a feed, where it can't be submitted.
	 */
	public static function render(): string {
		return is_feed() ? '' : Renderer::render();
	}
}
