import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { setPluginStatus, OUR_SCREEN } from './utils/main-flow';
import { registrations } from './utils/lab';

// The certificate's main flow (SPEC F10): open a registration, press "Print certificate".
test.describe( 'Certificate', () => {
	test.afterAll( () => {
		registrations( 'remove' );
	} );

	test( 'prints the values, loads nothing outside the site, refuses a logged-out visitor', async ( { page, requestUtils, browser } ) => {
		await setPluginStatus( requestUtils, 'active' );
		registrations( 'remove' );
		registrations( 'small' );
		await page.goto( OUR_SCREEN as string );
		await page.locator( 'tbody#the-list tr' ).first().locator( 'strong a' ).click();
		const model = await page.locator( 'table.widefat tr' ).first().locator( 'td' ).innerText();

		const requests: string[] = [];
		page.context().on( 'request', ( r ) => requests.push( r.url() ) );
		const popupPromise = page.waitForEvent( 'popup' );
		await page.getByRole( 'link', { name: 'Print certificate' } ).click();
		const popup = await popupPromise;
		await popup.waitForLoadState( 'load' );

		await expect( popup.getByRole( 'heading', { name: 'Warranty certificate' } ) ).toBeVisible();
		await expect( popup.locator( 'dd' ).first() ).toContainText( model );
		const url = popup.url();
		const site = new URL( url ).origin;
		expect( requests.filter( ( u ) => u.startsWith( 'http' ) && ! u.startsWith( site ) ) ).toEqual( [] );

		const anon = await browser.newContext( { baseURL: site, storageState: { cookies: [], origins: [] } } );
		const response = await anon.request.get( url );
		expect( response.status() ).toBe( 403 );
		await anon.close();
	} );
} );
