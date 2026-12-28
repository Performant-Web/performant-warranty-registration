<?php
/**
 * The counts section of the main screen (SPEC §9 v0.2 component 20, §8 F11).
 *
 * @package Performant\WarrantyRegistration
 */

namespace Performant\WarrantyRegistration\Status;

use Performant\WarrantyRegistration\Admin\DetailScreen;
use Performant\WarrantyRegistration\Admin\ListScreen;
use Performant\WarrantyRegistration\Registration\Repository;
use Performant\WarrantyRegistration\Registration\Table;

/**
 * Registrations per month, per status and the top models. Counts only, kept an hour, never leaving the site.
 */
final class Insights {

	public const TRANSIENT = 'perfwarranty_insights';
	private const CAP      = 'manage_options';
	private const MONTHS   = 12;

	/**
	 * Hook the Refresh action.
	 */
	public static function register(): void {
		add_action( 'admin_post_perfwarranty_refresh_insights', array( self::class, 'handle_refresh' ) );
	}

	/**
	 * Forget the counts so the next render counts again (admin-post action).
	 */
	public static function handle_refresh(): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'performant-warranty-registration' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'perfwarranty_refresh_insights' );
		delete_transient( self::TRANSIENT );
		wp_safe_redirect( ListScreen::url(), 303 );
		exit;
	}

	/**
	 * Draw the section.
	 */
	public static function render(): void {
		$data = self::data();
		echo '<div class="perfwarranty-insights"><h2>' . esc_html__( 'Insights', 'performant-warranty-registration' ) . '</h2>';
		if ( isset( $data['error'] ) ) {
			/* translators: %s: the database error. */
			echo '<p>' . esc_html( sprintf( __( "The insights couldn't be counted: %s", 'performant-warranty-registration' ), $data['error'] ) ) . '</p></div>';
			return;
		}
		if ( 0 === $data['total'] ) {
			echo '<p>' . esc_html__( 'Nothing to count yet.', 'performant-warranty-registration' ) . '</p></div>';
			return;
		}
		self::table( __( 'Month', 'performant-warranty-registration' ), $data['months'] );
		$statuses = array();
		foreach ( $data['statuses'] as $status => $count ) {
			$statuses[ DetailScreen::status_label( (string) $status ) ] = $count;
		}
		self::table( __( 'Status', 'performant-warranty-registration' ), $statuses );
		self::table( __( 'Top models', 'performant-warranty-registration' ), $data['models'] );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="perfwarranty_refresh_insights" />';
		wp_nonce_field( 'perfwarranty_refresh_insights' );
		/* translators: %s: the time the counts were made. */
		echo '<p>' . esc_html( sprintf( __( 'Counted at %s', 'performant-warranty-registration' ), DetailScreen::when( $data['counted_gmt'] ) ) ) . ' ';
		echo '<button type="submit" class="button">' . esc_html__( 'Refresh', 'performant-warranty-registration' ) . '</button></p></form></div>';
	}

	/**
	 * One plain two-column table.
	 *
	 * @param string            $heading First column heading.
	 * @param array<string,int> $rows    Label => count.
	 */
	private static function table( string $heading, array $rows ): void {
		echo '<table class="widefat striped" style="max-width:32em"><thead><tr><th scope="col">' . esc_html( $heading ) . '</th><th scope="col">' . esc_html__( 'Registrations', 'performant-warranty-registration' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $label => $count ) {
			echo '<tr><td>' . esc_html( (string) $label ) . '</td><td>' . esc_html( number_format_i18n( (int) $count ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * The counts, from the cache or counted now. An error is never cached.
	 *
	 * @return array<string,mixed>
	 */
	private static function data(): array {
		$cached = get_transient( self::TRANSIENT );
		if ( is_array( $cached ) && isset( $cached['counted_gmt'] ) ) {
			return $cached;
		}
		$data = self::count();
		if ( ! isset( $data['error'] ) ) {
			$ttl = max( 60, (int) apply_filters( 'perfwarranty_insights_ttl', HOUR_IN_SECONDS ) );
			set_transient( self::TRANSIENT, $data, $ttl );
		}
		return $data;
	}

	/**
	 * Three queries: months, statuses, models.
	 *
	 * @return array<string,mixed> The counts, or array( 'error' => message ).
	 */
	private static function count(): array {
		global $wpdb;
		$wpdb->last_error = '';
		$months           = self::months();
		$statuses         = Repository::status_counts();
		$models           = self::models();
		$error            = self::error();
		if ( '' !== $error || null === $months || null === $models ) {
			return array( 'error' => '' !== $error ? $error : __( 'unknown error', 'performant-warranty-registration' ) );
		}
		$ordered = array();
		foreach ( Repository::statuses() as $status ) {
			$ordered[ $status ] = $statuses[ $status ] ?? 0;
		}
		foreach ( $statuses as $status => $count ) {
			$ordered[ $status ] = $count;
		}
		return array(
			'months'      => $months,
			'statuses'    => $ordered,
			'models'      => $models,
			'total'       => array_sum( $ordered ),
			'counted_gmt' => current_time( 'mysql', true ),
		);
	}

	/**
	 * The last 12 months in the site's zone, newest first, in one query.
	 *
	 * @return array<int|string,int>|null Label => count; null on an error.
	 */
	private static function months(): ?array {
		global $wpdb;
		$first  = ( new \DateTimeImmutable( 'now', wp_timezone() ) )->modify( 'first day of this month midnight' );
		$labels = array();
		$sums   = array();
		$args   = array();
		for ( $i = 0; $i < self::MONTHS; $i++ ) {
			$start    = $first->modify( "-{$i} months" );
			$end      = $start->modify( '+1 month' );
			$labels[] = wp_date( 'F Y', $start->getTimestamp() );
			$sums[]   = "SUM(created_gmt >= %s AND created_gmt < %s) AS m{$i}";
			$args[]   = gmdate( 'Y-m-d H:i:s', $start->getTimestamp() );
			$args[]   = gmdate( 'Y-m-d H:i:s', $end->getTimestamp() );
		}
		$oldest = $first->modify( '-' . ( self::MONTHS - 1 ) . ' months' );
		$args[] = gmdate( 'Y-m-d H:i:s', $oldest->getTimestamp() );
		$sql    = 'SELECT ' . implode( ', ', $sums ) . ' FROM %i WHERE created_gmt >= %s'; // Placeholders only; values are prepared below.
		array_splice( $args, count( $args ) - 1, 0, array( Table::name() ) );
		$row = $wpdb->get_row( $wpdb->prepare( $sql, $args ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $sql is fixed text plus %s and %i placeholders; every value goes through prepare(). Counts are cached.
		if ( '' !== self::error() ) {
			return null;
		}
		$out = array();
		foreach ( $labels as $i => $label ) {
			$out[ $label ] = (int) ( $row[ 'm' . $i ] ?? 0 );
		}
		return $out;
	}

	/**
	 * The ten most registered models, ties by name.
	 *
	 * @return array<int|string,int>|null Model => count; null on an error.
	 */
	private static function models(): ?array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT model, COUNT(*) AS total FROM %i GROUP BY model ORDER BY total DESC, model ASC LIMIT 10', Table::name() ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- counts are cached.
		if ( '' !== self::error() ) {
			return null;
		}
		$out = array();
		foreach ( (array) $rows as $row ) {
			$out[ (string) $row['model'] ] = (int) $row['total'];
		}
		return $out;
	}

	/**
	 * The last database error, empty when none.
	 */
	private static function error(): string {
		global $wpdb;
		return (string) $wpdb->last_error;
	}
}
