import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { setPluginStatus } from './utils/main-flow';
import { lab, pageCache, registrations } from './utils/lab';
import { fillForm, rowsFor } from './utils/form';

// P5: the form page is the same for every visitor, so a page cache can store it, and a registration
// submitted from the cached copy still works.
test.describe( 'Registration form behind a page cache', () => {
	test.beforeEach( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
	} );
	test.beforeAll( () => lab( 'on' ) );
	test.afterAll( () => {
		pageCache( 'off' );
		registrations( 'remove' );
		lab( 'off' );
	} );

	test( 'two anonymous fetches are byte-identical', async ( { requestUtils, playwright } ) => {
		pageCache( 'off' );
		const created = await requestUtils.createPage( { title: 'Cache twin', status: 'publish', content: '[performant_warranty_form]' } );
		const anon = await playwright.request.newContext( { storageState: { cookies: [], origins: [] } } );
		const first = await ( await anon.get( created.link ) ).text();
		const second = await ( await anon.get( created.link ) ).text();
		expect( second ).toBe( first );
		await anon.dispose();
	} );

	for ( const js of [ true, false ] ) {
		test( `a registration from the cached copy succeeds, JavaScript ${ js ? 'on' : 'off' }`, async ( { requestUtils, browser } ) => {
			const created = await requestUtils.createPage( { title: `Cached ${ js }`, status: 'publish', content: '[performant_warranty_form]' } );
			pageCache( 'on' );
			const context = await browser.newContext( { javaScriptEnabled: js, storageState: { cookies: [], origins: [] } } );
			await context.request.get( created.link );
			const hit = await context.request.get( created.link );
			expect( hit.headers()[ 'x-wrlab-cache' ] ).toBe( 'hit' );
			const page = await context.newPage();
			await page.goto( created.link );
			const email = `cache-${ js }@lab.example`;
			await fillForm( page, email );
			await page.getByRole( 'button', { name: 'Register' } ).click();
			await expect( page.locator( '#perfwarranty-done' ) ).toBeVisible();
			expect( rowsFor( email ) ).toBe( 1 );
			await context.close();
		} );
	}
} );
