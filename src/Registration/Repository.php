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
			$id = (int) $id;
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
	 * One page of registrations, newest first unless asked otherwise. Search is by the serial key (equal)
	 * or the start of the email, name or model, all indexed (SPEC §9).
	 *
	 * @param array<string,mixed> $args status, search, order (asc|desc), per_page, page.
	 * @return array<int,array<string,mixed>>
	 */
	public static function search( array $args ): array {
		global $wpdb;
		$per_page = isset( $args['per_page'] ) ? max( 1, min( 200, (int) $args['per_page'] ) ) : 25;
		$page     = isset( $args['page'] ) ? max( 1, (int) $args['page'] ) : 1;
		$order    = isset( $args['order'] ) && 'asc' === strtolower( (string) $args['order'] ) ? 'ASC' : 'DESC';
		$where    = self::where( $args );

		$suppressed = $wpdb->suppress_errors( true );
		$rows       = $wpdb->get_results( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- $where is built only from prepare() results; see the line below.
			$wpdb->prepare( "SELECT * FROM %i WHERE {$where} ORDER BY id {$order} LIMIT %d OFFSET %d", Table::name(), $per_page, ( $page - 1 ) * $per_page ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $where is built from prepared pieces, $order from a fixed pair.
			ARRAY_A
		);
		$wpdb->suppress_errors( $suppressed );
		return array_map( array( self::class, 'cast' ), (array) $rows );
	}

	/**
	 * The next rows for the export: those matching, with an id above the last one seen, oldest id first.
	 *
	 * @param array<string,mixed> $args    status, search.
	 * @param int                 $after   Last id already read (0 for the first batch).
	 * @param int                 $limit   Rows to read.
	 * @return array<int,array<string,mixed>>
	 */
	public static function export_batch( array $args, int $after, int $limit ): array {
		global $wpdb;
		$where      = self::where( $args );
		$suppressed = $wpdb->suppress_errors( true );
		$rows       = $wpdb->get_results( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- $where is built only from prepare() results; see the line below.
			$wpdb->prepare( "SELECT * FROM %i WHERE id > %d AND {$where} ORDER BY id ASC LIMIT %d", Table::name(), $after, $limit ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $where is built from prepared pieces.
			ARRAY_A
		);
		$wpdb->suppress_errors( $suppressed );
		return array_map( array( self::class, 'cast' ), (array) $rows );
	}

	/**
	 * One page of the rows for an email address, oldest id first, for the privacy tools (F7). The match is
	 * by the column's collation, so case-insensitive, and uses the email index.
	 *
	 * @param string $email    Address.
	 * @param int    $page     Page, from 1.
	 * @param int    $per_page Rows per page.
	 * @return array<int,array<string,mixed>>
	 */
	public static function by_email( string $email, int $page, int $per_page ): array {
		global $wpdb;
		$per_page   = max( 1, $per_page );
		$offset     = ( max( 1, $page ) - 1 ) * $per_page;
		$suppressed = $wpdb->suppress_errors( true );
		$rows       = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE email = %s ORDER BY id ASC LIMIT %d OFFSET %d', Table::name(), $email, $per_page, $offset ), ARRAY_A );
		$wpdb->suppress_errors( $suppressed );
		return array_map( array( self::class, 'cast' ), (array) $rows );
	}

	/**
	 * How many rows match the same arguments as search().
	 *
	 * @param array<string,mixed> $args status, search.
	 */
	public static function count_matching( array $args ): int {
		global $wpdb;
		$where      = self::where( $args );
		$suppressed = $wpdb->suppress_errors( true );
		$count      = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE {$where}", Table::name() ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $where is built from prepared pieces.
		$wpdb->suppress_errors( $suppressed );
		return (int) $count;
	}

	/**
	 * Rows per status, in one query.
	 *
	 * @return array<string,int>
	 */
	public static function status_counts(): array {
		global $wpdb;
		$suppressed = $wpdb->suppress_errors( true );
		$rows       = $wpdb->get_results( $wpdb->prepare( 'SELECT status, COUNT(*) AS total FROM %i GROUP BY status', Table::name() ), ARRAY_A );
		$wpdb->suppress_errors( $suppressed );
		$counts = array();
		foreach ( (array) $rows as $row ) {
			$counts[ (string) $row['status'] ] = (int) $row['total'];
		}
		return $counts;
	}

	/**
	 * For each given row, the ids of the other rows with its serial key and model, in one query (at most 20 each).
	 *
	 * @param array<int,array<string,mixed>> $rows Rows as search() returns them.
	 * @return array<int,int[]> Row id => ids of the other rows.
	 */
	public static function duplicate_map( array $rows ): array {
		global $wpdb;
		$pairs = array();
		foreach ( $rows as $row ) {
			$pairs[ $row['serial_key'] . "\0" . $row['model'] ] = $wpdb->prepare( '(serial_key = %s AND model = %s)', $row['serial_key'], $row['model'] );
		}
		if ( array() === $pairs ) {
			return array();
		}
		$where      = implode( ' OR ', $pairs );
		$suppressed = $wpdb->suppress_errors( true );
		$found      = $wpdb->get_results( $wpdb->prepare( "SELECT id, serial_key, model FROM %i WHERE {$where} ORDER BY id ASC", Table::name() ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $where is built from prepared pieces.
		$wpdb->suppress_errors( $suppressed );

		$map = array();
		foreach ( $rows as $row ) {
			$map[ $row['id'] ] = array();
			foreach ( (array) $found as $other ) {
				$same = $other['serial_key'] === $row['serial_key'] && 0 === strcasecmp( $other['model'], $row['model'] );
				if ( $same && (int) $other['id'] !== $row['id'] && count( $map[ $row['id'] ] ) < self::DUPLICATES_MAX ) {
					$map[ $row['id'] ][] = (int) $other['id'];
				}
			}
		}
		return $map;
	}

	/**
	 * The WHERE clause for search() and count_matching(), already prepared. Always true or narrower.
	 *
	 * @param array<string,mixed> $args status, search.
	 */
	private static function where( array $args ): string {
		global $wpdb;
		$where = '1=1';
		if ( isset( $args['status'] ) && is_string( $args['status'] ) && '' !== $args['status'] ) {
			$where .= $wpdb->prepare( ' AND status = %s', $args['status'] );
		}
		$term = isset( $args['search'] ) && is_string( $args['search'] ) ? trim( $args['search'] ) : '';
		if ( '' !== $term ) {
			$key   = Validator::serial_key( $term );
			$like  = $wpdb->esc_like( $term ) . '%';
			$parts = array(
				$wpdb->prepare( 'email LIKE %s', $like ),
				$wpdb->prepare( 'name LIKE %s', $like ),
				$wpdb->prepare( 'model LIKE %s', $like ),
			);
			if ( '' !== $key ) {
				$parts[] = $wpdb->prepare( 'serial_key = %s', $key );
			}
			$where .= ' AND (' . implode( ' OR ', $parts ) . ')';
		}
		return $where;
	}

	/**
	 * Today's, this month's, all and to-review counts, in one query.
	 *
	 * @param string $today_gmt Start of today, GMT.
	 * @param string $month_gmt Start of this month, GMT.
	 * @return array{today:int,month:int,total:int,needs_review:int}
	 */
	public static function summary_counts( string $today_gmt, string $month_gmt ): array {
		global $wpdb;
		$suppressed = $wpdb->suppress_errors( true );
		$row        = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COUNT(*) AS total, COALESCE(SUM(created_gmt >= %s),0) AS today, COALESCE(SUM(created_gmt >= %s),0) AS month, COALESCE(SUM(status = 'needs_review'),0) AS needs_review FROM %i",
				$today_gmt,
				$month_gmt,
				Table::name()
			),
			ARRAY_A
		);
		$wpdb->suppress_errors( $suppressed );
		$row = is_array( $row ) ? $row : array();
		return array(
			'today'        => (int) ( $row['today'] ?? 0 ),
			'month'        => (int) ( $row['month'] ?? 0 ),
			'total'        => (int) ( $row['total'] ?? 0 ),
			'needs_review' => (int) ( $row['needs_review'] ?? 0 ),
		);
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
