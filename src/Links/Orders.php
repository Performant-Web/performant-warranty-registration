<?php
/**
 * The optional WooCommerce order link (SPEC §9 component 15, F6).
 *
 * @package Performant\WarrantyRegistration
 */

namespace Performant\WarrantyRegistration\Links;

/**
 * Reads orders only through WooCommerce's own functions, so HPOS on or off both work, and does
 * nothing when WooCommerce is missing. Only the admin screens call find(); never the visitor's request.
 */
final class Orders {

	/**
	 * Whether WooCommerce is active.
	 */
	public static function available(): bool {
		return class_exists( 'WooCommerce' );
	}

	/**
	 * Declare HPOS and block checkout compatible (CORE C1).
	 */
	public static function declare_compatibility(): void {
		if ( ! class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			return;
		}
		foreach ( array( 'custom_order_tables', 'cart_checkout_blocks' ) as $feature ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( $feature, PERFWARRANTY_FILE, true );
		}
	}

	/**
	 * The order a typed number names: all digits, with or without a leading "#".
	 *
	 * @param string $order_ref As the customer typed it.
	 * @return \WC_Order|null Null when there is no WooCommerce or no such order.
	 */
	public static function find( string $order_ref ): ?\WC_Order {
		if ( ! self::available() || ! function_exists( 'wc_get_order' ) ) {
			return null;
		}
		$ref = str_replace( '#', '', trim( $order_ref ) );
		if ( '' === $ref || ! ctype_digit( $ref ) || (int) $ref < 1 ) {
			return null;
		}
		$order = wc_get_order( (int) $ref );
		return $order instanceof \WC_Order ? $order : null;
	}

	/**
	 * The edit link for a typed order number, or '' when there is none.
	 *
	 * @param string $order_ref As typed.
	 */
	public static function edit_url( string $order_ref ): string {
		$order = self::find( $order_ref );
		return null === $order ? '' : (string) $order->get_edit_order_url();
	}
}
