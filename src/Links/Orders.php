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
		$number = self::number( $order_ref );
		if ( 0 === $number || ! self::available() || ! function_exists( 'wc_get_order' ) ) {
			return null;
		}
		$order = wc_get_order( $number );
		return $order instanceof \WC_Order ? $order : null;
	}

	/**
	 * The order number a typed value names, or 0 when it names none (non-numeric, or below 1).
	 *
	 * @param string $order_ref As the customer typed it.
	 */
	public static function number( string $order_ref ): int {
		$ref = str_replace( '#', '', trim( $order_ref ) );
		return ( '' !== $ref && ctype_digit( $ref ) && (int) $ref >= 1 ) ? (int) $ref : 0;
	}

	/**
	 * The numbers, from a page's typed values, that match an order: one WooCommerce query for the
	 * whole list, so the admin list costs the same whatever its size (SPEC §10, F6).
	 *
	 * `post__in` is the key WooCommerce accepts on both order stores (HPOS and posts storage);
	 * wc_get_orders() has no `include` argument.
	 *
	 * @param string[] $order_refs As typed, one per row.
	 * @return int[] The matching order numbers, in the order given.
	 */
	public static function existing( array $order_refs ): array {
		if ( ! self::available() || ! function_exists( 'wc_get_orders' ) ) {
			return array();
		}
		$numbers = array_values( array_unique( array_filter( array_map( array( self::class, 'number' ), $order_refs ) ) ) );
		if ( array() === $numbers ) {
			return array();
		}
		try {
			$found = wc_get_orders(
				array(
					'post__in' => $numbers,
					'return'   => 'ids',
					'limit'    => count( $numbers ),
					'status'   => 'any',
				)
			);
		} catch ( \Throwable $error ) {
			return array(); // The list still shows; no row is marked.
		}
		if ( ! is_array( $found ) ) {
			return array();
		}
		return array_values( array_intersect( $numbers, array_map( 'intval', $found ) ) );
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
