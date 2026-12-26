import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { setPluginStatus } from './utils/main-flow';
import { registrations, siteCookies, browserStorage, requestLog } from './utils/lab';
import { fillForm, rowsFor } from './utils/form';
import { wpCli } from './utils/debug-log';

// The visitor's main flow (SPEC F1): the form answers in place with JavaScript and by redirect without it.
for ( const js of [ true, false ] ) {
	test.describe( `Registration form, JavaScript ${ js ? 'on' : 'off' }`, () => {
		test.beforeEach( async ( { requestUtils } ) => {
			// The visitor limit is 5 an hour (SPEC F2, #42); earlier specs on this run's one address used it up.
			wpCli( 'transient delete --all' );
			await setPluginStatus( requestUtils, 'active' );
		} );
		test.afterAll( () => registrations( 'remove' ) );

		test( 'a valid registration is stored and confirmed', async ( { requestUtils, browser } ) => {
			const created = await requestUtils.createPage( { title: `Form ${ js }`, status: 'publish', content: '[performant_warranty_form]' } );
			const context = await browser.newContext( { javaScriptEnabled: js, storageState: { cookies: [], origins: [] } } );
			const page = await context.newPage();
			const log = requestLog( page );
			const email = `ok-${ js }@lab.example`;
			await page.goto( created.link );
			await fillForm( page, email );
			await page.getByRole( 'button', { name: 'Register' } ).click();
			await expect( page.locator( '#perfwarranty-done' ) ).toBeVisible();
			if ( ! js ) {
				expect( page.url() ).toContain( '#perfwarranty-done' );
			}
			expect( rowsFor( email ) ).toBe( 1 );
			expect( await siteCookies( context ) ).toEqual( [] );
			if ( js ) {
				const storage = await browserStorage( page );
				// WordPress core's own emoji check writes this one key; it is not ours.
				expect( [ ...storage.local, ...storage.session ].filter( ( key ) => key !== 'wpEmojiSettingsSupports' ) ).toEqual( [] );
			}
			const hosts = new Set( log.urls.filter( ( url ) => /^https?:/.test( url ) ).map( ( url ) => new URL( url ).host ) );
			expect( [ ...hosts ] ).toEqual( [ 'localhost:8888' ] );
			await context.close();
		} );

		test( 'an empty serial shows its hint and stores nothing', async ( { requestUtils, browser } ) => {
			const created = await requestUtils.createPage( { title: `Hint ${ js }`, status: 'publish', content: '[performant_warranty_form]' } );
			const context = await browser.newContext( { javaScriptEnabled: js, storageState: { cookies: [], origins: [] } } );
			const page = await context.newPage();
			const email = `hint-${ js }@lab.example`;
			await page.goto( created.link );
			await fillForm( page, email );
			// Drop browser validation so the server answers.
			await page.locator( 'form.perfwarranty-form' ).evaluate( ( f ) => {
				( f as HTMLFormElement ).noValidate = true;
				( f.querySelector( '[name="serial"]' ) as HTMLInputElement ).value = '';
			} );
			await page.getByRole( 'button', { name: 'Register' } ).click();
			await expect( page.locator( '#perfwarranty-error-serial' ) ).toBeVisible();
			expect( rowsFor( email ) ).toBe( 0 );
			await context.close();
		} );

		test( 'the second of two forms ends at its own anchor', async ( { requestUtils, browser } ) => {
			const created = await requestUtils.createPage( {
				title: `Two ${ js }`,
				status: 'publish',
				content: '[performant_warranty_form][performant_warranty_form]',
			} );
			const context = await browser.newContext( { javaScriptEnabled: js, storageState: { cookies: [], origins: [] } } );
			const page = await context.newPage();
			const email = `two-${ js }@lab.example`;
			await page.goto( created.link );
			await fillForm( page, email, 1 );
			await page.getByRole( 'button', { name: 'Register' } ).nth( 1 ).click();
			await expect( page.locator( '#perfwarranty-done-2' ) ).toBeVisible();
			if ( ! js ) {
				expect( page.url() ).toContain( '#perfwarranty-done-2' );
			}
			expect( rowsFor( email ) ).toBe( 1 );
			await context.close();
		} );
	} );
}
