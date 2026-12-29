import { test, expect, type Page } from '@wordpress/e2e-test-utils-playwright';
import { setPluginStatus, OUR_SCREEN } from './utils/main-flow';
import { insertRegistrations, registrations, tableCounts, type InsightRow } from './utils/lab';
import { wpCli } from './utils/debug-log';

// The Insights section (SPEC F11) on the main screen, checked against the table itself (QUALITY §9).
// Dates sit on the 15th of a month, noon GMT, so no timezone can move a row into another month.

const STATUS_LABEL: Record< string, string > = { registered: 'Registered', needs_review: 'Needs review', void: 'Void' };

/** A GMT timestamp on the 15th, noon, `monthsAgo` months before this month. */
function monthsAgo( monthsBack: number ): string {
	const now = new Date();
	const when = new Date( Date.UTC( now.getUTCFullYear(), now.getUTCMonth() - monthsBack, 15, 12 ) );
	return when.toISOString().slice( 0, 19 ).replace( 'T', ' ' );
}

let serials = 0;

/** Rows as [status, model, months back, how many]; serials are unique across calls. */
function rows( spec: [ string, string, number, number ][] ): InsightRow[] {
	const out: InsightRow[] = [];
	for ( const [ status, model, monthsBack, count ] of spec ) {
		for ( let i = 0; i < count; i++ ) {
			const serial = `INS${ ++serials }`;
			out.push( { status, model, created: monthsAgo( monthsBack ), serial, email: `${ serial.toLowerCase() }@lab.example` } );
		}
	}
	return out;
}

/** Each row of one of the section's three tables, as [first cell, second cell]. */
async function tableRows( page: Page, index: number ): Promise< [ string, string ][] > {
	const table = page.locator( '.perfwarranty-insights table' ).nth( index );
	const body = table.locator( 'tbody tr' );
	const out: [ string, string ][] = [];
	for ( let i = 0; i < ( await body.count() ); i++ ) {
		const cells = body.nth( i ).locator( 'td' );
		out.push( [ await cells.nth( 0 ).innerText(), await cells.nth( 1 ).innerText() ] );
	}
	return out;
}

/** The section as the screen shows it: month rows, status rows, top-model rows. */
async function shown( page: Page ) {
	return {
		months: await tableRows( page, 0 ),
		statuses: await tableRows( page, 1 ),
		models: await tableRows( page, 2 ),
	};
}

/** The section as the table says it should be. */
function expected() {
	const counts = tableCounts();
	const countOf = ( status: string ) => counts.statuses.find( ( row ) => row.status === status )?.count ?? 0;
	return {
		months: counts.months.map( ( m ) => [ m.label, String( m.count ) ] as [ string, string ] ),
		statuses: Object.keys( STATUS_LABEL ).map( ( status ) => [ STATUS_LABEL[ status ], String( countOf( status ) ) ] as [ string, string ] ),
		models: counts.models.map( ( m ) => [ m.model, String( m.count ) ] as [ string, string ] ),
		total: counts.total,
	};
}

async function expectMatchesTable( page: Page ): Promise< void > {
	const want = expected();
	const got = await shown( page );
	expect( got.months ).toEqual( want.months );
	expect( got.statuses ).toEqual( want.statuses );
	expect( got.models ).toEqual( want.models );
	const sum = got.statuses.reduce( ( total, [ , count ] ) => total + Number( count ), 0 );
	expect( sum, 'status counts add up to the table' ).toBe( want.total );
}

test.describe( 'Insights section', () => {
	test.beforeAll( () => {
		wpCli( 'transient delete perfwarranty_insights' );
	} );

	test.afterAll( () => {
		registrations( 'remove' );
		wpCli( 'transient delete perfwarranty_insights' );
	} );

	test( 'counts match the table; refresh shows new rows; empty state', async ( { page, requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		registrations( 'remove' );
		wpCli( 'transient delete perfwarranty_insights' );

		// Four models; Heater A and Heater B tie on count and are ordered by name. The row 13 months back
		// is counted in the status and model figures but not in the months.
		insertRegistrations( rows( [
			[ 'registered', 'Heater B', 5, 2 ],
			[ 'registered', 'Heater A', 0, 2 ],
			[ 'needs_review', 'Heater A', 2, 1 ],
			[ 'needs_review', 'Heater C', 0, 2 ],
			[ 'void', 'Heater D', 2, 1 ],
			[ 'registered', 'Heater B', 13, 1 ],
		] ) );

		await page.goto( OUR_SCREEN as string );
		await expect( page.locator( '.perfwarranty-insights' ) ).toBeVisible();
		await expectMatchesTable( page );
		expect( ( await shown( page ) ).models.map( ( [ model ] ) => model ) ).toEqual( [ 'Heater A', 'Heater B', 'Heater C', 'Heater D' ] );

		// Cached: one more row does not show until Refresh is pressed.
		const before = await shown( page );
		insertRegistrations( rows( [ [ 'registered', 'Heater C', 0, 1 ] ] ) );
		await page.goto( OUR_SCREEN as string );
		expect( await shown( page ) ).toEqual( before );

		await page.getByRole( 'button', { name: 'Refresh', exact: true } ).click();
		await expect( page.getByText( 'Nothing to count yet.' ) ).toHaveCount( 0 );
		await expectMatchesTable( page );
		const after = await shown( page );
		expect( after.statuses.find( ( [ label ] ) => label === 'Registered' ) ).toEqual( [ 'Registered', '6' ] );

		// Empty state: the rows go, then Refresh on the page already open.
		registrations( 'remove' );
		await page.getByRole( 'button', { name: 'Refresh', exact: true } ).click();
		await expect( page.getByText( 'Nothing to count yet.' ) ).toBeVisible();
	} );
} );
