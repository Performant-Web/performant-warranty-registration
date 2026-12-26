<?php
/**
 * Test-only stand-in for Dealer Locator's dealer post type (SPEC §12 F6).
 * Registers `perfdealer` (Dealer Locator's SPEC F1); wrlab_dealer_seed( $n ) adds n published dealers (3 by default; 501
 * tests the limit). Nothing here makes an HTTP request.
 *
 * @package Performant\WarrantyRegistration
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- `wrlab_` is deliberate.

/** Register the post type. */
function wrlab_dealer_register(): void {
	register_post_type( 'perfdealer', array( 'public' => false ) );
}

/**
 * Add published dealers: Zeta, Alpha, Mid first, then numbered ones.
 *
 * @param int $count How many.
 * @return int[] Their ids, in creation order.
 */
function wrlab_dealer_seed( int $count = 3 ): array {
	$names = array( 'Zeta Motors', 'Alpha Cycles', 'Mid Town' );
	$ids   = array();
	for ( $i = 0; $i < $count; $i++ ) {
		$ids[] = (int) wp_insert_post(
			array(
				'post_type'   => 'perfdealer',
				'post_status' => 'publish',
				'post_title'  => $names[ $i ] ?? sprintf( 'Dealer %04d', $i ),
			)
		);
	}
	return $ids;
}

if ( did_action( 'init' ) ) {
	wrlab_dealer_register();
} else {
	add_action( 'init', 'wrlab_dealer_register' );
}
