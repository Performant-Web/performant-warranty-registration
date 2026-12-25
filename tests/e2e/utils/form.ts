import type { Page } from '@playwright/test';
import { wpCli } from './debug-log';

/** The number of stored registrations with this email (the lab's `@lab.example` rows are removed after). */
export function rowsFor( email: string ): number {
	const out = wpCli(
		`eval 'global $wpdb; echo "N=" . (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}perfwarranty_registrations WHERE email = %s", "${ email }" ) );'`
	);
	return Number( /N=(\d+)/.exec( out )?.[ 1 ] ?? -1 );
}

/** Fill a form (the nth on the page) with a valid registration. */
export async function fillForm( page: Page, email: string, index = 0, serial = 'E2E-' + Date.now() ): Promise< void > {
	const form = page.locator( 'form.perfwarranty-form' ).nth( index );
	await form.getByLabel( 'Model' ).fill( 'Model X' );
	await form.getByLabel( 'Serial number' ).fill( serial );
	await form.getByLabel( 'Purchase date' ).fill( '2024-01-02' );
	await form.getByLabel( 'Dealer' ).fill( 'Shop' );
	await form.getByLabel( 'Name' ).fill( 'Ann' );
	await form.getByLabel( 'Email' ).fill( email );
	await form.locator( 'input[name="ack"]' ).check();
}
