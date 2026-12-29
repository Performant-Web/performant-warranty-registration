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

/**
 * Runs PHP in the tests site through `wp eval`. The code travels base64-encoded, so no quoting in the
 * shell can change it.
 */
export function evalPhp( code: string ): string {
	const encoded = Buffer.from( code ).toString( 'base64' );
	return wpCli( `eval "$(echo ${ encoded } | base64 -d)"` );
}

export type InsightRow = { status: string; model: string; created: string; serial: string; email: string };

/** Inserts rows straight into the table (the F11 Insights test state). `created` is GMT, Y-m-d H:i:s. */
export function insertRegistrations( rows: InsightRow[] ): void {
	const payload = Buffer.from( JSON.stringify( rows ) ).toString( 'base64' );
	evalPhp( `global $wpdb;
$table = \\Performant\\WarrantyRegistration\\Registration\\Table::name();
foreach ( json_decode( base64_decode( "${ payload }" ), true ) as $row ) {
	$wpdb->insert( $table, array(
		'created_gmt'   => $row['created'],
		'status'        => $row['status'],
		'status_gmt'    => $row['created'],
		'model'         => $row['model'],
		'serial'        => $row['serial'],
		'serial_key'    => $row['serial'],
		'purchase_date' => '2025-01-02',
		'dealer_name'   => 'Lab Dealer 0',
		'name'          => 'Lab Customer',
		'email'         => $row['email'],
		'ack_gmt'       => $row['created'],
	) );
}` );
}

/**
 * What the F11 section should show, counted from the table itself (never from the transient or
 * Status\Insights): the last 12 months newest first in the site's zone, the count per status, the
 * count per model (count descending, then name ascending, top ten), and every row.
 */
export function tableCounts(): {
	months: { label: string; count: number }[];
	statuses: { status: string; count: number }[];
	models: { model: string; count: number }[];
	total: number;
} {
	const json = evalPhp( `global $wpdb;
$table = \\Performant\\WarrantyRegistration\\Registration\\Table::name();
$zone = wp_timezone();
$now = new DateTimeImmutable( 'now', $zone );
$months = array();
for ( $i = 0; $i < 12; $i++ ) {
	$start = $now->modify( 'first day of this month midnight' )->modify( "-$i months" );
	$months[ $start->format( 'Y-m' ) ] = array( 'label' => $start->format( 'F Y' ), 'count' => 0 );
}
foreach ( $wpdb->get_col( "SELECT created_gmt FROM $table" ) as $created ) {
	$key = ( new DateTimeImmutable( $created . ' UTC' ) )->setTimezone( $zone )->format( 'Y-m' );
	if ( isset( $months[ $key ] ) ) {
		$months[ $key ]['count']++;
	}
}
echo wp_json_encode( array(
	'months'   => array_map( fn( $m ) => array( 'label' => $m['label'], 'count' => $m['count'] ), array_values( $months ) ),
	'statuses' => $wpdb->get_results( "SELECT status, COUNT(*) AS count FROM $table GROUP BY status", ARRAY_A ),
	'models'   => $wpdb->get_results( "SELECT model, COUNT(*) AS count FROM $table GROUP BY model ORDER BY count DESC, model ASC LIMIT 10", ARRAY_A ),
	'total'    => (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table" ),
) );` );
	const raw = JSON.parse( json ) as {
		months: { label: string; count: number }[];
		statuses: { status: string; count: string }[];
		models: { model: string; count: string }[];
		total: number;
	};
	return {
		months: raw.months,
		statuses: raw.statuses.map( ( row ) => ( { status: row.status, count: Number( row.count ) } ) ),
		models: raw.models.map( ( row ) => ( { model: row.model, count: Number( row.count ) } ) ),
		total: raw.total,
	};
}
