import { readFileSync } from 'fs';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { setPluginStatus, OUR_SCREEN } from './utils/main-flow';
import { registrations } from './utils/lab';

// The list screen's main flow (SPEC F5): Tools → Warranty Registrations.
test.describe( 'List screen', () => {
	test.afterAll( () => {
		registrations( 'remove' );
	} );

	test( 'empty, then 30 rows: views, search, bulk delete with confirmation', async ( { page, requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		registrations( 'remove' );
		await page.goto( OUR_SCREEN as string );
		await expect( page.getByText( 'No registrations yet.' ) ).toBeVisible();

		registrations( 'small' );
		await page.goto( OUR_SCREEN as string );
		await expect( page.locator( 'tbody#the-list tr' ) ).toHaveCount( 25 );
		await expect( page.locator( '.subsubsub' ) ).toContainText( 'All (30)' );
		await expect( page.locator( '.subsubsub' ) ).toContainText( 'Needs review (1)' );

		await page.getByRole( 'searchbox', { name: /Search serial or email/ } ).fill( 'ab-123 4' );
		await page.getByRole( 'button', { name: /Search serial or email/ } ).click();
		await expect( page.locator( 'tbody#the-list tr' ).first() ).toContainText( 'AB-1234' );

		await page.goto( OUR_SCREEN as string );
		await page.locator( 'tbody#the-list input[name="ids[]"]' ).nth( 0 ).check();
		await page.locator( 'tbody#the-list input[name="ids[]"]' ).nth( 1 ).check();
		await page.locator( '#bulk-action-selector-top' ).selectOption( 'delete' );
		await page.locator( '#doaction' ).click();
		await expect( page.getByText( "Delete 2 registrations? This can't be undone." ) ).toBeVisible();
		await page.getByRole( 'button', { name: 'Delete', exact: true } ).click();
		await expect( page.getByText( '2 registrations deleted.' ) ).toBeVisible();
	} );

	test( 'open a needs_review row, set it to registered', async ( { page, requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		registrations( 'remove' );
		registrations( 'small' );
		await page.goto( `${ OUR_SCREEN as string }&status=needs_review` );
		await page.locator( 'tbody#the-list tr' ).first().locator( 'strong a' ).click();
		await expect( page.getByText( 'Same serial as', { exact: true } ) ).toBeVisible();
		await page.getByLabel( 'Status', { exact: true } ).selectOption( 'registered' );
		await page.getByRole( 'button', { name: 'Update' } ).click();
		await expect( page.getByText( 'Status updated.' ) ).toBeVisible();
		await page.goto( OUR_SCREEN as string );
		await expect( page.locator( '.subsubsub' ) ).toContainText( 'Needs review (0)' );
	} );
} );

test.describe( 'CSV export', () => {
	test.afterAll( () => {
		registrations( 'remove' );
	} );

	test( 'Export CSV on the Needs review view downloads that view plus the header', async ( { page, requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		registrations( 'remove' );
		registrations( 'small' );
		await page.goto( `${ OUR_SCREEN as string }&status=needs_review` );
		const [ download ] = await Promise.all( [ page.waitForEvent( 'download' ), page.getByRole( 'link', { name: 'Export CSV' } ).click() ] );
		const text = readFileSync( ( await download.path() ) as string, 'utf8' );
		const records = text.replace( /^\uFEFF/, '' ).trim().split( /\r?\n/ );
		expect( records ).toHaveLength( 2 );
		expect( records[ 0 ] ).toContain( 'Serial number' );
	} );
} );
