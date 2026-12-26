<?php
/**
 * The registrations table: schema, creation, health check, repair and row cap (SPEC §9, §12 F8).
 *
 * @package Performant\WarrantyRegistration
 */

namespace Performant\WarrantyRegistration\Registration;

use Performant\WarrantyRegistration\Lifecycle;

/**
 * Owns the one custom table. Reads and writes are Registration\Repository's.
 * The table holds no IP address, user agent or user id (SPEC §6, Must never 7).
 */
final class Table {

	private const VERSION_OPTION = 'perfwarranty_db_version';
	private const DEFAULT_CAP    = 100000;

	/**
	 * The column names, in table order.
	 *
	 * @var string[]
	 */
	private const COLUMNS = array(
		'id',
		'created_gmt',
		'status',
		'status_gmt',
		'model',
		'serial',
		'serial_key',
		'purchase_date',
		'dealer_name',
		'dealer_id',
		'order_ref',
		'name',
		'email',
		'phone',
		'ack_gmt',
	);

	/**
	 * The database error of the last create(), kept because the checks after it run queries that clear it.
	 *
	 * @var string
	 */
	private static string $last_error = '';

	/**
	 * The table name for the current site.
	 */
	public static function name(): string {
		global $wpdb;
		return $wpdb->prefix . 'perfwarranty_registrations';
	}

	/**
	 * Create or update the table. Migration 1.
	 *
	 * @return bool True when the table exists with every column afterwards.
	 */
	public static function create(): bool {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$wpdb->last_error = '';
		$sql              = self::schema( self::name(), $wpdb->get_charset_collate() );
		$suppressed       = $wpdb->suppress_errors( true ); // A failure is reported by repair() on our screen, never printed.
		dbDelta( $sql );
		$wpdb->suppress_errors( $suppressed );
		self::$last_error = (string) $wpdb->last_error;
		return self::exists() && array() === self::missing_columns();
	}

	/**
	 * The CREATE TABLE statement, in dbDelta's format. The key on model is prefixed so the index stays
	 * under the 767-byte limit of older InnoDB row formats.
	 *
	 * @param string $name    Table name.
	 * @param string $charset Charset and collation clause.
	 */
	private static function schema( string $name, string $charset ): string {
		return "CREATE TABLE {$name} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  created_gmt datetime NOT NULL,
  status varchar(20) NOT NULL,
  status_gmt datetime NOT NULL,
  model varchar(120) NOT NULL,
  serial varchar(80) NOT NULL,
  serial_key varchar(80) NOT NULL,
  purchase_date date NOT NULL,
  dealer_name varchar(160) NOT NULL DEFAULT '',
  dealer_id bigint(20) unsigned NULL,
  order_ref varchar(40) NULL,
  name varchar(120) NOT NULL,
  email varchar(190) NOT NULL,
  phone varchar(40) NULL,
  ack_gmt datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY serial_model (serial_key,model(100)),
  KEY email (email),
  KEY name (name),
  KEY model (model),
  KEY status_created (status,created_gmt)
) {$charset};";
	}

	/**
	 * Whether the table exists.
	 */
	public static function exists(): bool {
		global $wpdb;
		$name = self::name();
		return $name === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $name ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the schema, not data: no cache applies.
	}

	/**
	 * The expected column names the table lacks.
	 *
	 * @return string[]
	 */
	public static function missing_columns(): array {
		global $wpdb;
		if ( ! self::exists() ) {
			return self::COLUMNS;
		}
		$have = (array) $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', self::name() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the schema, not data: no cache applies.
		return array_values( array_diff( self::COLUMNS, $have ) );
	}

	/**
	 * Why the table is not healthy, or null when it is.
	 */
	public static function check(): ?string {
		if ( ! self::exists() ) {
			return 'The registrations table is missing.';
		}
		$missing = self::missing_columns();
		if ( $missing ) {
			return 'The registrations table is missing columns: ' . implode( ', ', $missing ) . '.';
		}
		$stored   = (int) get_option( self::VERSION_OPTION, '0' );
		$expected = Lifecycle::schema_version();
		if ( $stored < $expected ) {
			return sprintf( 'The registrations table is out of date (version %d, expected %d).', $stored, $expected );
		}
		return null;
	}

	/**
	 * Run the migration again and store the schema version when it works.
	 *
	 * @return true|\WP_Error
	 */
	public static function repair() {
		if ( ! self::create() ) {
			$error = '' !== self::$last_error ? self::$last_error : 'unknown database error';
			return new \WP_Error( 'perfwarranty_table_failed', 'The registrations table could not be created: ' . $error );
		}
		update_option( self::VERSION_OPTION, (string) Lifecycle::schema_version(), false );
		return true;
	}

	/**
	 * The most registrations the site keeps. Enforced by Spam\Guard.
	 */
	public static function cap(): int {
		return max( 1, (int) apply_filters( 'perfwarranty_row_cap', self::DEFAULT_CAP ) );
	}
}
