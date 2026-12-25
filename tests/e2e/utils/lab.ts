import type { BrowserContext, Page } from '@playwright/test';
import { testsCli, wpCli } from './debug-log';

// The lab (SPEC §12): tests/fixtures/warranty-lab/warranty-lab.php, installed as a must-use plugin.
// Every value below comes from this file's own constants, never from test input.
const MU = 'wp-content/mu-plugins/wrlab.php';
const LOADER = 'wp-content/plugins/performant-warranty-registration/tests/fixtures/warranty-lab/loader.php';

export type MailCall = { to: string | string[]; subject: string; message: string; headers: string | string[]; attachments: string[]; time: number };

/** `on` installs the lab; `off` removes it and deletes its options. */
export function lab( action: 'on' | 'off' ): void {
	if ( action === 'on' ) {
		testsCli( `mkdir -p wp-content/mu-plugins && cp ${ LOADER } ${ MU }` );
		return;
	}
	testsCli( `rm -f ${ MU }` );
	wpCli( 'option delete wrlab_mail wrlab_mail_mode wrlab_page_cache' );
	clearCopies();
}

function clearCopies(): void {
	wpCli( `eval 'global $wpdb; $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE \\"wrlab\\\\_cache\\\\_%\\"" ); wp_cache_flush();'` );
}

export function mailSent(): MailCall[] {
	const json = wpCli( `eval 'echo wp_json_encode( array_values( (array) get_option( "wrlab_mail", array() ) ) );'` );
	return json.trim() ? ( JSON.parse( json ) as MailCall[] ) : [];
}

export function mailReset(): void {
	wpCli( 'option update wrlab_mail --format=json []' );
}

export function mailMode( mode: 'capture' | 'fail' ): void {
	wpCli( `option update wrlab_mail_mode ${ mode === 'fail' ? 'fail' : 'capture' }` );
}

/** `off` also clears every stored copy. */
export function pageCache( action: 'on' | 'off' ): void {
	if ( action === 'on' ) {
		wpCli( 'option update wrlab_page_cache 1' );
		return;
	}
	wpCli( 'option delete wrlab_page_cache' );
	clearCopies();
}

const CORE_COOKIE = /^(wordpress_|wp-settings-)/;

/** Cookies of the site's host that are not WordPress's own (SPEC §6 Must never 1). */
export async function siteCookies( context: BrowserContext, siteUrl = 'http://localhost:8888' ): Promise< string[] > {
	const cookies = await context.cookies( siteUrl );
	return cookies.map( ( cookie ) => cookie.name ).filter( ( name ) => ! CORE_COOKIE.test( name ) );
}

/** Keys in localStorage and sessionStorage for the page's origin (SPEC §6 Must never 1). */
export async function browserStorage( page: Page ): Promise< { local: string[]; session: string[] } > {
	return page.evaluate( () => ( {
		local: Object.keys( window.localStorage ),
		session: Object.keys( window.sessionStorage ),
	} ) );
}

/** Collects the URL of every request the page makes; read `urls` after the page has settled. */
export function requestLog( page: Page ): { urls: string[] } {
	const log = { urls: [] as string[] };
	page.on( 'request', ( request ) => log.urls.push( request.url() ) );
	return log;
}

/**
 * The registrations fixture (tests/fixtures/registrations/registrations.php): `small` writes the 30 rows
 * of small.json, `large` writes `count` (default 100,000), `remove` deletes every row ending @lab.example.
 */
export function registrations( action: 'small' | 'large' | 'remove', count?: number ): void {
	const file = 'wp-content/plugins/performant-warranty-registration/tests/fixtures/registrations/registrations.php';
	const extra = action === 'large' && count !== undefined ? ` ${ Math.trunc( count ) }` : '';
	wpCli( `eval-file ${ file } ${ action }${ extra }` );
}
