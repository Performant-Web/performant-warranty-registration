import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { setPluginStatus } from './utils/main-flow';

// The owner's main flow of placing the form (SPEC §11, F1): insert the block, publish, see the form logged out.
test.describe( 'Warranty registration form block', () => {
	test.beforeEach( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
	} );

	test( 'is inserted from the inserter and shows on the published page', async ( { admin, editor, page, browser } ) => {
		await admin.createNewPost( { postType: 'page', title: 'Register your product' } );
		await editor.insertBlock( { name: 'performant/warranty-form' } );
		await expect( editor.canvas.getByText( 'Register', { exact: false } ).first() ).toBeVisible();

		const id = await editor.publishPost();
		expect( id ).toBeTruthy();
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const visitor = await context.newPage();
		await visitor.goto( `/?page_id=${ id }` );
		for ( const label of [ 'Model', 'Serial number', 'Purchase date', 'Dealer', 'Name', 'Email' ] ) {
			await expect( visitor.getByLabel( label ).first() ).toBeVisible();
		}
		await expect( visitor.getByRole( 'button', { name: 'Register' } ) ).toBeVisible();
		await context.close();
	} );

	test( 'a block and a shortcode on one page print two forms with no repeated id', async ( { requestUtils, browser } ) => {
		const created = await requestUtils.createPage( {
			title: 'Two forms',
			status: 'publish',
			content: '<!-- wp:performant/warranty-form /--><!-- wp:shortcode -->[performant_warranty_form]<!-- /wp:shortcode -->',
		} );
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const visitor = await context.newPage();
		await visitor.goto( created.link );
		await expect( visitor.locator( 'form input[name="action"][value="perfwarranty_submit"]' ) ).toHaveCount( 2 );
		const ids = await visitor.locator( 'main [id]' ).evaluateAll( ( els ) => els.map( ( e ) => e.id ) );
		expect( new Set( ids ).size ).toBe( ids.length );
		await context.close();
	} );
} );
