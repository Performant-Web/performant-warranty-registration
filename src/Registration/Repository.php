<?php
/**
 * Reads and writes of the registrations table (SPEC §9, §12 F3, F5).
 *
 * @package Performant\WarrantyRegistration
 */

namespace Performant\WarrantyRegistration\Registration;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- our own table: a registration is never cached, so every read must see the current row.

/**
 * Insert, find, status change, delete and count. Every query is prepared; the table name goes in as
 * an identifier (%i). A missing table gives each method its empty value and prints nothing; the status
 * screen reports it (Table::check()). Nothing here takes or stores an IP address, user agent or user id
 * (SPEC §6, Must never 7). Rows go only by an owner's delete, the eraser or uninstall (Must never 3).
 */
final class Repository {

	private const DELETE_CHUNK   = 500;
	private const DUPLICATES_MAX = 20;
	private const STATUS_MAX_LEN = 20;
	private const DEFAULT_STATUS = array( 'registered', 'needs_review', 'void' );

	/**
	 * Store a registration. Flags it needs_review when a row with the same serial key and model exists.
	 *
	 * @param array<string,mixed> $row Values; unknown keys are ignored. Validated by the caller.
	 * @return int The new id, or 0 when the insert fails.
	 */
	public static function insert( array $row ): int {
		global $wpdb;
		foreach ( array( 'model', 'serial', 'serial_key', 'purchase_date', 'name', 'email', 'ack_gmt' ) as $key ) {
			if ( ! isset( $row[ $key ] ) || ! is_scalar( $row[ $key ] ) ) {
				return 0;
			}
		}
		$now = current_time( 'mysql', true );

		$data = array(
			'created_gmt'   => $now,
			'status'        => self::has_duplicate( (string) $row['serial_key'], (string) $row['model'] ) ? 'needs_review' : 'registered',
			'status_gmt'    => $now,
			'model'         => (string) $row['model'],
			'serial'        => (string) $row['serial'],
			'serial_key'    => (string) $row['serial_key'],
			'purchase_date' => (string) $row['purchase_date'],
			'dealer_name'   => isset( $row['dealer_name'] ) ? (string) $row['dealer_name'] : '',
			'dealer_id'     => isset( $row['dealer_id'] ) ? (int) $row['dealer_id'] : null,
			'order_ref'     => isset( $row['order_ref'] ) ? (string) $row['order_ref'] : null,
			'name'          => (string) $row['name'],
			'email'         => (string) $row['email'],
			'phone'         => isset( $row['phone'] ) ? (string) $row['phone'] : null,
			'ack_gmt'       => (string) $row['ack_gmt'],
		);

		$suppressed = $wpdb->suppress_errors( true );
		$done       = $wpdb->insert( Table::name(), $data );
		$id         = $done ? (int) $wpdb->insert_id : 0;
		$wpdb->suppress_errors( $suppressed );
		return $id;
	}

	/**
	 * Whether any stored row, void included, has this serial key and model (the model by the column's collation).
	 *
	 * @param string $serial_key Normalised serial.
	 * @param string $model      Model text.
	 */
	public static function has_duplicate( string $serial_key, string $model ): bool {
		global $wpdb;
		$suppressed = $wpdb->suppress_errors( true );
		$found      = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE serial_key = %s AND model = %s LIMIT 1', Table::name(), $serial_key, $model ) );
		$wpdb->suppress_errors( $suppressed );
		return null !== $found && '' !== $found;
	}

	/**
	 * One registration.
	 *
	 * @param int $id Row id.
	 * @return array<string,mixed>|null
	 */
	public static function find( int $id ): ?array {
		global $wpdb;
		$suppressed = $wpdb->suppress_errors( true );
		$row        = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Table::name(), $id ), ARRAY_A );
		$wpdb->suppress_errors( $suppressed );
		return is_array( $row ) ? self::cast( $row ) : null;
	}

	/**
	 * The other rows with the same serial key and model, oldest first, at most 20.
	 *
	 * @param int $id Row id.
	 * @return array<int,array<string,mixed>>
	 */
	public static function duplicates_of( int $id ): array {
		global $wpdb;
		$row = self::find( $id );
		if ( null === $row ) {
			return array();
		}
		$suppressed = $wpdb->suppress_errors( true );
		$rows       = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE serial_key = %s AND model = %s AND id <> %d ORDER BY id ASC LIMIT %d',
				Table::name(),
				$row['serial_key'],
				$row['model'],
				$id,
				self::DUPLICATES_MAX
			),
			ARRAY_A
		);
		$wpdb->suppress_errors( $suppressed );
		return array_map( array( self::class, 'cast' ), (array) $rows );
	}

	/**
	 * The statuses a registration can have: ours, plus what the filter adds.
	 *
	 * @return string[]
	 */
	public static function statuses(): array {
		$statuses = array();
		foreach ( (array) apply_filters( 'perfwarranty_statuses', self::DEFAULT_STATUS ) as $status ) {
			if ( is_string( $status ) && '' !== $status && sanitize_key( $status ) === $status && strlen( $status ) <= self::STATUS_MAX_LEN ) {
				$statuses[] = $status;
			}
		}
		return array_values( array_unique( array_merge( self::DEFAULT_STATUS, $statuses ) ) );
	}

	/**
	 * Change a status and stamp the time.
	 *
	 * @param int    $id     Row id.
	 * @param string $status New status.
	 * @return bool False for an unknown status or a missing row.
	 */
	public static function set_status( int $id, string $status ): bool {
		global $wpdb;
		if ( ! in_array( $status, self::statuses(), true ) ) {
			return false;
		}
		$row = self::find( $id );
		if ( null === $row ) {
			return false;
		}
		if ( $row['status'] === $status ) {
			return true;
		}
		$suppressed = $wpdb->suppress_errors( true );
		$done       = $wpdb->update(
			Table::name(),
			array(
				'status'     => $status,
				'status_gmt' => current_time( 'mysql', true ),
			),
			array( 'id' => $id )
		);
		$wpdb->suppress_errors( $suppressed );
		return false !== $done;
	}

	/**
	 * Delete registrations. Called only by the owner's actions, the eraser and uninstall.
	 *
	 * @param int[] $ids Row ids.
	 * @return int Rows deleted.
	 */
	public static function delete( array $ids ): int {
		global $wpdb;
		$clean = array();
		foreach ( $ids as $id ) {
			if ( $id > 0 ) {
				$clean[ $id ] = $id;
			}
		}
		$deleted    = 0;
		$suppressed = $wpdb->suppress_errors( true );
		foreach ( array_chunk( array_values( $clean ), self::DELETE_CHUNK ) as $chunk ) {
			$marks = implode( ', ', array_fill( 0, count( $chunk ), '%d' ) );

			$count = $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE id IN ({$marks})", array_merge( array( Table::name() ), $chunk ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- placeholders only, built for the chunk.

			$deleted += is_int( $count ) ? $count : 0;
		}
		$wpdb->suppress_errors( $suppressed );
		return $deleted;
	}

	/**
	 * How many registrations are stored.
	 */
	public static function count_all(): int {
		global $wpdb;
		$suppressed = $wpdb->suppress_errors( true );
		$count      = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', Table::name() ) );
		$wpdb->suppress_errors( $suppressed );
		return (int) $count;
	}

	/**
	 * Whether the row cap is reached.
	 */
	public static function is_full(): bool {
		return self::count_all() >= Table::cap();
	}

	/**
	 * Give id and dealer_id their types.
	 *
	 * @param array<string,mixed> $row A database row.
	 * @return array<string,mixed>
	 */
	private static function cast( array $row ): array {
		$row['id']        = (int) $row['id'];
		$row['dealer_id'] = null === $row['dealer_id'] ? null : (int) $row['dealer_id'];
		return $row;
	}
}
