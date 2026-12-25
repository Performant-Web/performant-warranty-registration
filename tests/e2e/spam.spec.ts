import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { setPluginStatus } from './utils/main-flow';
import { lab, registrations, siteCookies, browserStorage } from './utils/lab';
import { wpCli } from './utils/debug-log';
import { fillForm, rowsFor } from './utils/form';

// The visitor limit (SPEC F2): the second registration is turned away with a plain message.
test.describe( 'Rate limit', () => {
	test.beforeAll( () => {
		lab( 'on' );
		wpCli( 'option update wrlab_rate_limit_visitor 1' );
		wpCli( 'transient delete --all' );
	} );
	test.afterAll( () => {
		wpCli( 'option delete wrlab_rate_limit_visitor' );
		wpCli( 'transient delete --all' );
		lab( 'off' );
		registrations( 'remove' );
	} );

	test( 'the second registration is refused and stores nothing', async ( { requestUtils, browser } ) => {
		await setPluginStatus( requestUtils, 'active' );
		const created = await requestUtils.createPage( { title: 'Limit', status: 'publish', content: '[performant_warranty_form]' } );
		const context = await browser.newContext( { javaScriptEnabled: true, storageState: { cookies: [], origins: [] } } );
		const page = await context.newPage();
		await page.goto( created.link );
		await fillForm( page, 'limit-1@lab.example' );
		await page.getByRole( 'button', { name: 'Register' } ).click();
		await expect( page.locator( '#perfwarranty-done' ) ).toBeVisible();

		await page.goto( created.link );
		await fillForm( page, 'limit-2@lab.example' );
		await page.getByRole( 'button', { name: 'Register' } ).click();
		await expect( page.getByText( 'Too many registrations right now. Please try again later.' ) ).toBeVisible();
		expect( rowsFor( 'limit-1@lab.example' ) ).toBe( 1 );
		expect( rowsFor( 'limit-2@lab.example' ) ).toBe( 0 );
		expect( await siteCookies( context ) ).toEqual( [] );
		const storage = await browserStorage( page );
		expect( [ ...storage.local, ...storage.session ].filter( ( key ) => key !== 'wpEmojiSettingsSupports' ) ).toEqual( [] );
		await context.close();
	} );
} );
