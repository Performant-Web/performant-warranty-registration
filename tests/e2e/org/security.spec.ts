import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { randomUUID } from 'node:crypto';
import type { APIRequestContext } from '@playwright/test';
import { securityProbe, wpCli } from '../utils/debug-log';
import { setPluginStatus } from '../utils/main-flow';
import { registrations } from '../utils/lab';

// Org pain suite, security (QUALITY §3, SPEC §13): every entry point of ours refuses anonymous users,
// subscribers and requests without a valid nonce, and nothing changes. An empty plugin has none. The
// PR that adds one (a REST route, an admin-ajax or admin-post action) lists it here and adds its
// refusals: anonymous, a subscriber with their own valid nonce, and the administrator with a missing
// or wrong one. tests/e2e/fixtures/security-probe.php lists our hooks and routes, and gives a user's
// own nonce for an action (`nonce_for`).
// Both are public by design (SPEC §9, §13): no capability or nonce refusal to check.
const REST: string[] = [ '/performant-warranty/v1', '/performant-warranty/v1/registrations' ];
const AJAX: string[] = [];
const ADMIN_POST: string[] = [
	'admin_post_nopriv_perfwarranty_certificate',
	'admin_post_nopriv_perfwarranty_submit',
	'admin_post_perfwarranty_certificate',
	'admin_post_perfwarranty_delete',
	'admin_post_perfwarranty_dismiss_mail_error',
	'admin_post_perfwarranty_export',
	'admin_post_perfwarranty_refresh_insights',
	'admin_post_perfwarranty_repair',
	'admin_post_perfwarranty_save_settings',
	'admin_post_perfwarranty_save_terms',
	'admin_post_perfwarranty_set_status',
	'admin_post_perfwarranty_submit',
];

// The administrator-only admin-post actions (SPEC F3, F4, F5, F8, F9, F10, F11), and the nonce action each one checks.
// `%id` stands for a stored registration's id. perfwarranty_submit is the public form (SPEC §13).
const PROTECTED: { action: string; nonce: string; fields?: Record< string, string > }[] = [
	{ action: 'perfwarranty_set_status', nonce: 'perfwarranty_status_%id', fields: { id: '%id', status: 'held' } },
	{ action: 'perfwarranty_delete', nonce: 'perfwarranty_delete_%id', fields: { id: '%id' } },
	{ action: 'perfwarranty_export', nonce: 'perfwarranty_export' },
	{ action: 'perfwarranty_repair', nonce: 'perfwarranty_repair' },
	{ action: 'perfwarranty_dismiss_mail_error', nonce: 'perfwarranty_dismiss_mail_error' },
	{ action: 'perfwarranty_save_settings', nonce: 'perfwarranty_save_settings', fields: { owner_notice: '1' } },
	{ action: 'perfwarranty_save_terms', nonce: 'perfwarranty_save_terms', fields: { 'perfwarranty_terms[default]': '36' } },
	{ action: 'perfwarranty_refresh_insights', nonce: 'perfwarranty_refresh_insights' },
	{ action: 'perfwarranty_certificate', nonce: 'perfwarranty_certificate_%id', fields: { id: '%id' } },
];

type Probe = { ajax: string[]; admin_post: string[]; rest: string[]; nonce: string };

test.describe( 'Org pain suite: our entry points', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		securityProbe( 'on' );
	} );

	test.afterAll( () => securityProbe( 'off' ) );

	test( 'are the ones this spec checks', async ( { page } ) => {
		const response = await page.request.get( '/wp-admin/admin-ajax.php?action=e2e_security_probe' );
		expect( response.status(), 'the security probe answers' ).toBe( 200 );
		const found = ( await response.json() ) as Probe;
		expect( found.rest, 'REST routes of ours (add them to this spec)' ).toEqual( REST );
		expect( found.ajax, 'admin-ajax actions of ours (add them to this spec)' ).toEqual( AJAX );
		expect( found.admin_post, 'admin-post actions of ours (add them to this spec)' ).toEqual( ADMIN_POST );
	} );
} );

// What a refused request must leave alone: the rows and their statuses, the settings, the mail error.
function stored(): string {
	return wpCli(
		`eval 'global $wpdb; echo md5( serialize( array( $wpdb->get_results( "SELECT id, status FROM {$wpdb->prefix}perfwarranty_registrations ORDER BY id" ), get_option( "perfwarranty_settings" ), get_option( "perfwarranty_last_mail_error" ) ) ) );'`
	).trim();
}

async function login( request: APIRequestContext, user: string, password: string ): Promise< void > {
	await request.get( '/wp-login.php' );
	await request.post( '/wp-login.php', {
		form: { log: user, pwd: password, 'wp-submit': 'Log In', testcookie: '1' },
		headers: { Cookie: 'wordpress_test_cookie=WP Cookie check' },
		maxRedirects: 0,
	} );
}

async function nonceFor( request: APIRequestContext, action: string ): Promise< string > {
	const response = await request.get( `/wp-admin/admin-ajax.php?action=e2e_security_probe&nonce_for=${ action }` );
	return ( ( await response.json() ) as Probe ).nonce;
}

async function send( request: APIRequestContext, action: string, nonce: string | null, fields: Record< string, string > ) {
	const query = new URLSearchParams( { action, ...( nonce ? { _wpnonce: nonce } : {} ) } );
	return request.post( `/wp-admin/admin-post.php?${ query }`, { form: { ...fields, ...( nonce ? { _wpnonce: nonce } : {} ) }, maxRedirects: 0 } );
}

test.describe( 'Org pain suite: our administrator-only actions refuse', () => {
	// A new random password for each run; nothing to commit.
	const SUBSCRIBER = { user: 'perfwarranty_sub', password: randomUUID() };
	let id = '';

	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		securityProbe( 'on' );
		registrations( 'small' );
		id = wpCli( `eval 'global $wpdb; echo (int) $wpdb->get_var( "SELECT MIN(id) FROM {$wpdb->prefix}perfwarranty_registrations" );'` ).trim();
		wpCli( `user create ${ SUBSCRIBER.user } ${ SUBSCRIBER.user }@lab.example --role=subscriber --user_pass=${ SUBSCRIBER.password }` );
	} );

	test.afterAll( () => {
		securityProbe( 'off' );
		registrations( 'remove' );
		wpCli( `user delete ${ SUBSCRIBER.user } --yes` );
	} );

	for ( const entry of PROTECTED ) {
		test( `${ entry.action }: anonymous, subscriber and a missing or wrong nonce change nothing`, async ( { page, playwright, baseURL } ) => {
			expect( id, 'a stored registration to act on' ).toMatch( /^[1-9]\d*$/ );
			const nonceAction = entry.nonce.replace( '%id', id );
			const fields = Object.fromEntries( Object.entries( entry.fields ?? {} ).map( ( [ k, v ] ) => [ k, v.replace( '%id', id ) ] ) );
			const before = stored();
			const refused = ( status: number ) => status === 400 || status === 403;

			const anonymous = await playwright.request.newContext( { baseURL, storageState: { cookies: [], origins: [] } } );
			expect( refused( ( await send( anonymous, entry.action, null, fields ) ).status() ), 'anonymous' ).toBe( true );
			await anonymous.dispose();

			const subscriber = await playwright.request.newContext( { baseURL, storageState: { cookies: [], origins: [] } } );
			await login( subscriber, SUBSCRIBER.user, SUBSCRIBER.password );
			const own = await nonceFor( subscriber, nonceAction );
			expect( own, "the subscriber's own valid nonce" ).not.toBe( '' );
			expect( ( await send( subscriber, entry.action, own, fields ) ).status(), 'subscriber with a valid nonce' ).toBe( 403 );
			await subscriber.dispose();

			expect( ( await send( page.request, entry.action, null, fields ) ).status(), 'administrator, no nonce' ).toBe( 403 );
			expect( ( await send( page.request, entry.action, 'wrong', fields ) ).status(), 'administrator, wrong nonce' ).toBe( 403 );
			expect( stored(), 'nothing changed' ).toBe( before );
		} );
	}
} );
