import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { clearDebugLog, ourLogLines, readDebugLog, testsCli, wpCli } from '../utils/debug-log';
import { mainFlow, setPluginStatus } from '../utils/main-flow';

// Org pain suite, lifecycle (QUALITY §3 and §3.1, SPEC §14): activate → the main flow → deactivate →
// uninstall, with nothing of ours in debug.log and, after uninstall, nothing with our prefix left
// (tests/e2e/fixtures/leftovers.php). Uninstall runs uninstall.php through WP-CLI with --skip-delete:
// the plugin's folder is this checkout, which deleting would remove. The second run ticks "keep data"
// first: then the leftovers are exactly what is kept (KEPT), which the test removes before reactivating.
function leftovers(): string[] {
	return JSON.parse( testsCli( 'wp eval-file wp-content/plugins/performant-warranty-registration/tests/e2e/fixtures/leftovers.php' ) );
}

// What "keep data on uninstall" keeps (SPEC §14): the components that store data add theirs here.
const KEPT: string[] = [ 'option:perfwarranty_db_version', 'table:wp_perfwarranty_registrations' ];

// Remove what keep data kept, so later specs start from a clean site.
const REMOVE_KEPT =
	'global $wpdb;' +
	' foreach ( $wpdb->get_col( $wpdb->prepare( "SHOW TABLES LIKE %s", $wpdb->esc_like( $wpdb->prefix . "perfwarranty_" ) . "%" ) ) as $t ) { $wpdb->query( "DROP TABLE IF EXISTS `$t`" ); }' +
	' $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( "perfwarranty_" ) . "%" ) );' +
	' wp_cache_flush();';

test.describe( 'Org pain suite: lifecycle', () => {
	test.describe.configure( { timeout: 300_000 } );

	test.afterAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		await requestUtils.deleteAllPages();
	} );

	test( 'activate, use, deactivate and uninstall leaves nothing behind', async ( { browser, page, admin, editor, requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		clearDebugLog();
		await mainFlow( { browser, page, admin, editor, requestUtils } );

		await setPluginStatus( requestUtils, 'inactive' );
		expect( wpCli( 'plugin uninstall performant-warranty-registration --skip-delete' ) ).toContain( 'Success' );

		expect( ourLogLines( readDebugLog() ), 'debug.log lines from our files' ).toEqual( [] );
		expect( leftovers(), 'nothing with our prefix after uninstall (QUALITY §3.1)' ).toEqual( [] );
	} );

	test( 'with keep data ticked, uninstall leaves only what is kept', async ( { browser, page, admin, editor, requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		clearDebugLog();
		await mainFlow( { browser, page, admin, editor, requestUtils } );
		wpCli( 'option update perfwarranty_keep_data 1' );

		await setPluginStatus( requestUtils, 'inactive' );
		expect( wpCli( 'plugin uninstall performant-warranty-registration --skip-delete' ) ).toContain( 'Success' );

		expect( ourLogLines( readDebugLog() ), 'debug.log lines from our files' ).toEqual( [] );
		expect( leftovers(), 'only the kept items after uninstall with keep data' ).toEqual( KEPT );

		wpCli( `eval '${ REMOVE_KEPT }'` );
		expect( leftovers(), 'nothing left once the kept items are removed' ).toEqual( [] );
	} );
} );
