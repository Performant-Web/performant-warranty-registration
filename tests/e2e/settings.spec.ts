import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { setPluginStatus, OUR_SCREEN } from './utils/main-flow';
import { lab, mailReset, mailSent, registrations } from './utils/lab';
import { fillForm } from './utils/form';
import { wpCli } from './utils/debug-log';

// The settings on the main screen (SPEC F4).
test.describe( 'Settings panel', () => {
	test.afterAll( () => {
		wpCli( 'option delete perfwarranty_settings' );
		registrations( 'remove' );
		lab( 'off' );
	} );

	test( 'owner email switch sends one email; unticking Phone removes the field', async ( { page, requestUtils, browser } ) => {
		await setPluginStatus( requestUtils, 'active' );
		lab( 'on' );
		mailReset();
		const created = await requestUtils.createPage( { title: 'Settings form', status: 'publish', content: '[performant_warranty_form]' } );

		await page.goto( OUR_SCREEN as string );
		await page.getByLabel( 'Email me each new registration' ).check();
		await page.getByLabel( 'Send it to' ).fill( 'owner@example.com' );
		await page.getByRole( 'button', { name: 'Save changes' } ).click();
		await expect( page.getByText( 'Settings saved.' ) ).toBeVisible();

		const visitor = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const form = await visitor.newPage();
		await form.goto( created.link );
		await fillForm( form, 'settings@lab.example' );
		await form.getByRole( 'button', { name: 'Register' } ).click();
		await expect( form.locator( '#perfwarranty-done' ) ).toBeVisible();
		const toOwner = mailSent().filter( ( m ) => String( m.to ).includes( 'owner@example.com' ) );
		expect( toOwner ).toHaveLength( 1 );

		await page.goto( OUR_SCREEN as string );
		await page.getByLabel( 'Phone', { exact: true } ).uncheck();
		await page.getByRole( 'button', { name: 'Save changes' } ).click();
		await expect( page.getByText( 'Settings saved.' ) ).toBeVisible();
		await form.goto( created.link );
		await expect( form.locator( 'form.perfwarranty-form' ).getByLabel( 'Phone' ) ).toHaveCount( 0 );
		await visitor.close();
	} );
} );
