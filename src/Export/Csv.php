<?php
/**
 * The CSV export of the list's current filter (SPEC §9 component 13, §12 F5).
 *
 * @package Performant\WarrantyRegistration
 */

namespace Performant\WarrantyRegistration\Export;

use Performant\WarrantyRegistration\Registration\Repository;
use Performant\WarrantyRegistration\Warranty\Terms;

/**
 * Streams every matching row in keyset batches of 500: nothing is written to disk and only one batch is in memory.
 */
final class Csv {

	public const ACTION = 'perfwarranty_export';
	private const CAP   = 'manage_options';
	private const BATCH = 500;

	/**
	 * Hook the admin-post action.
	 */
	public static function register(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
	}

	/**
	 * The address of the export for a filter, with its nonce.
	 *
	 * @param string $status Status filter or ''.
	 * @param string $search Search term or ''.
	 */
	public static function url( string $status, string $search ): string {
		$args = array( 'action' => self::ACTION );
		if ( '' !== $status ) {
			$args['status'] = $status;
		}
		if ( '' !== $search ) {
			$args['s'] = $search;
		}
		return wp_nonce_url( add_query_arg( $args, admin_url( 'admin-post.php' ) ), self::ACTION );
	}

	/**
	 * Check the capability and the nonce, send the headers and stream the file.
	 */
	public static function handle(): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to export registrations.', 'performant-warranty-registration' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION );
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		$search = isset( $_GET['s'] ) ? trim( sanitize_text_field( wp_unslash( $_GET['s'] ) ) ) : '';
		$args   = array(
			'status' => in_array( $status, Repository::statuses(), true ) ? $status : '',
			'search' => $search,
		);

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="warranty-registrations-' . gmdate( 'Y-m-d' ) . '.csv"' );
		self::stream( $args );
		exit;
	}

	/**
	 * Write the file to php://output.
	 *
	 * @param array<string,mixed> $args status, search.
	 */
	public static function stream( array $args ): void {
		$out = fopen( 'php://output', 'w' );
		if ( false === $out ) {
			return;
		}
		$columns = self::columns();
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- streaming to php://output.
		self::put( $out, array_values( $columns ) );

		$last = 0;
		$more = true;
		while ( $more ) {
			$rows = Repository::export_batch( $args, $last, self::BATCH );
			foreach ( $rows as $row ) {
				$values = self::values( $row );
				$line   = array();
				foreach ( array_keys( $columns ) as $key ) {
					$line[] = $values[ $key ] ?? '';
				}
				self::put( $out, $line );
				$last = (int) $row['id'];
			}
			if ( ob_get_level() > 0 ) {
				ob_flush();
			}
			flush();
			$more = count( $rows ) === self::BATCH;
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- php://output.
	}

	/**
	 * The columns, key => header, after the filter; unknown keys are dropped.
	 *
	 * @return array<string,string>
	 */
	public static function columns(): array {
		$defaults = array(
			'id'             => __( 'ID', 'performant-warranty-registration' ),
			'created_gmt'    => __( 'Registered', 'performant-warranty-registration' ),
			'status'         => __( 'Status', 'performant-warranty-registration' ),
			'model'          => __( 'Model', 'performant-warranty-registration' ),
			'serial'         => __( 'Serial number', 'performant-warranty-registration' ),
			'name'           => __( 'Name', 'performant-warranty-registration' ),
			'email'          => __( 'Email', 'performant-warranty-registration' ),
			'dealer_name'    => __( 'Dealer', 'performant-warranty-registration' ),
			'purchase_date'  => __( 'Purchase date', 'performant-warranty-registration' ),
			'phone'          => __( 'Phone', 'performant-warranty-registration' ),
			'order_ref'      => __( 'Order number', 'performant-warranty-registration' ),
			'ack_gmt'        => __( 'Privacy accepted', 'performant-warranty-registration' ),
			'status_gmt'     => __( 'Status changed', 'performant-warranty-registration' ),
			'expiry'         => __( 'Warranty expires', 'performant-warranty-registration' ),
			'warranty_state' => __( 'Warranty', 'performant-warranty-registration' ),
		);
		/**
		 * Filters the export's columns.
		 *
		 * @param array<string,string> $defaults Column key => header.
		 */
		$filtered = apply_filters( 'perfwarranty_export_columns', $defaults );
		$columns  = array();
		foreach ( (array) $filtered as $key => $header ) {
			if ( isset( $defaults[ $key ] ) ) {
				$columns[ $key ] = (string) $header;
			}
		}
		return $columns;
	}

	/**
	 * One row's cell values by column key.
	 *
	 * @param array<string,mixed> $row A stored row.
	 * @return array<string,string>
	 */
	private static function values( array $row ): array {
		$values = array();
		foreach ( $row as $key => $value ) {
			$values[ $key ] = null === $value ? '' : (string) $value;
		}
		foreach ( array( 'created_gmt', 'ack_gmt', 'status_gmt' ) as $key ) {
			$time = isset( $values[ $key ] ) ? strtotime( $values[ $key ] . ' UTC' ) : false;
			if ( false !== $time ) {
				$values[ $key ] = (string) wp_date( 'c', $time );
			}
		}
		$terms                    = Terms::for_row( $row );
		$values['expiry']         = null === $terms ? '' : $terms['expiry'];
		$values['warranty_state'] = null === $terms ? '' : Terms::label( $terms['state'] );
		return $values;
	}

	/**
	 * Write one escaped line.
	 *
	 * @param resource $out  Output stream.
	 * @param string[] $cells Cells.
	 */
	private static function put( $out, array $cells ): void {
		fputcsv( $out, array_map( array( CellEscaper::class, 'escape' ), $cells ), ',', '"', '' );
	}
}
