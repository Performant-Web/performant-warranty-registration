<?php
/**
 * The lab (SPEC §12): registrations fixtures. Small (30 known rows) and large (100,000 by default).
 *
 * Run: wp eval-file tests/fixtures/registrations/registrations.php small|large [count]|remove
 *
 * Writes straight to the table, so it is fast and sets status and dates exactly. Test code only.
 *
 * @package Performant\WarrantyRegistration
 */

use Performant\WarrantyRegistration\Registration\Table;

const WRLAB_REG_DOMAIN = '@lab.example';

/**
 * Stop when the table is missing.
 *
 * @throws RuntimeException When the table does not exist.
 */
function wrlab_registrations_require_table(): void {
	if ( ! Table::exists() ) {
		throw new RuntimeException( 'The registrations table is missing; activate the plugin first.' );
	}
}

/**
 * F3's rule: trimmed, upper-cased, spaces and dashes removed.
 *
 * @param string $serial The serial as entered.
 */
function wrlab_registrations_key( string $serial ): string {
	return str_replace( array( ' ', '-' ), '', mb_strtoupper( trim( $serial ), 'UTF-8' ) );
}

/**
 * Write the 30 rows of small.json.
 *
 * @return int Rows written.
 */
function wrlab_registrations_small(): int {
	global $wpdb;
	wrlab_registrations_remove();
	$rows = json_decode( (string) file_get_contents( __DIR__ . '/small.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local fixture file.
	foreach ( $rows as $row ) {
		unset( $row['n'] );
		$row['serial_key'] = wrlab_registrations_key( $row['serial'] );
		$row = array_filter( $row, static fn( $value ) => null !== $value ); // NULL columns are left out.
		$wpdb->insert( Table::name(), $row, array_fill( 0, count( $row ), '%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- test fixture.
	}
	return count( $rows );
}

/**
 * Write the large fixture, 1,000 rows per INSERT.
 *
 * @param int $count Rows to write.
 * @return int Rows written.
 */
function wrlab_registrations_large( int $count = 100000 ): int {
	global $wpdb;
	wrlab_registrations_remove();
	$base    = strtotime( '2025-01-01 00:00:00 UTC' );
	$batch   = array();
	$written = 0;
	for ( $n = 1; $n <= $count; $n++ ) {
		$repeat  = 0 === $n % 1000;
		$prev    = $n - 1;
		$model   = 'Lab model ' . ( ( $repeat ? $prev : $n ) % 200 );
		$serial  = sprintf( 'L-%06d', $repeat ? $prev : $n );
		$status  = $repeat ? 'needs_review' : ( 0 === $n % 97 ? 'void' : 'registered' );
		$created = gmdate( 'Y-m-d H:i:s', $base + $n * 300 );
		$batch[] = $wpdb->prepare(
			'(%s,%s,%s,%s,%s,%s,%s,%s,NULL,NULL,%s,%s,NULL,%s)',
			$created,
			$status,
			$created,
			$model,
			$serial,
			wrlab_registrations_key( $serial ),
			gmdate( 'Y-m-d', strtotime( '2020-01-01 UTC' ) + ( $n % 2000 ) * 86400 ),
			'Lab Dealer ' . ( $n % 50 ),
			'Lab Customer ' . $n,
			'customer' . ( $n % 40000 ) . WRLAB_REG_DOMAIN,
			$created
		);
		// The unused placeholders above are order_ref, dealer_id and phone, written as NULL.
		if ( 1000 === count( $batch ) || $n === $count ) {
			$written += wrlab_registrations_insert( $batch );
			$batch    = array();
		}
	}
	return $written;
}

/**
 * One multi-row INSERT of prepared value lists.
 *
 * @param string[] $values Prepared "(…)" lists.
 */
function wrlab_registrations_insert( array $values ): int {
	global $wpdb;
	$sql = 'INSERT INTO ' . Table::name() . ' (created_gmt,status,status_gmt,model,serial,serial_key,purchase_date,dealer_name,dealer_id,order_ref,name,email,phone,ack_gmt) VALUES ' . implode( ',', $values );
	return (int) $wpdb->query( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery -- values are prepared above; test fixture.
}

/**
 * Delete the fixture rows (email ending @lab.example), and nothing else.
 *
 * @return int Rows deleted.
 */
function wrlab_registrations_remove(): int {
	global $wpdb;
	wrlab_registrations_require_table();
	$deleted = 0;
	do {
		$batch    = (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE email LIKE %s LIMIT 5000', Table::name(), '%' . $wpdb->esc_like( WRLAB_REG_DOMAIN ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- test fixture.
		$deleted += $batch;
	} while ( $batch > 0 );
	return $deleted;
}

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	$wrlab_args = isset( $args ) ? $args : array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride -- set by wp eval-file.
	try {
		switch ( $wrlab_args[0] ?? '' ) {
			case 'small':
				WP_CLI::success( wrlab_registrations_small() . ' rows written.' );
				break;
			case 'large':
				WP_CLI::success( wrlab_registrations_large( isset( $wrlab_args[1] ) ? max( 1, (int) $wrlab_args[1] ) : 100000 ) . ' rows written.' );
				break;
			case 'remove':
				WP_CLI::success( wrlab_registrations_remove() . ' rows deleted.' );
				break;
			default:
				WP_CLI::error( 'Usage: wp eval-file registrations.php small|large [count]|remove' );
		}
	} catch ( RuntimeException $e ) {
		WP_CLI::error( $e->getMessage() );
	}
}
