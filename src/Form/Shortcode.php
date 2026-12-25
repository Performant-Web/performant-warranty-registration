<?php
/**
 * The [performant_warranty_form] shortcode (SPEC §9 component 6, §11).
 *
 * @package Performant\WarrantyRegistration
 */

namespace Performant\WarrantyRegistration\Form;

/**
 * Prints the form for classic editors, page builders and text widgets. The form is fixed: attributes and
 * enclosed content are ignored (§7).
 */
final class Shortcode {

	public const TAG = 'performant_warranty_form';

	/**
	 * Register the shortcode.
	 */
	public static function register(): void {
		add_shortcode( self::TAG, array( self::class, 'render' ) );
	}

	/**
	 * The form, or nothing in a feed.
	 */
	public static function render(): string {
		return is_feed() ? '' : Renderer::render();
	}
}
