<?php
/**
 * Warranty length rules and the expiry date logic (SPEC §8 F9, §9 component 17).
 *
 * @package Performant\WarrantyRegistration
 */

namespace Performant\WarrantyRegistration\Warranty;

use Performant\WarrantyRegistration\Core\Settings;
use WP_Error;

/**
 * Reads, validates and applies the warranty lengths. Nothing is stored on a registration.
 */
final class Terms {

	public const MAX_RULES = 200;
	public const MAX_MODEL = 120;

	/**
	 * Lower-cased model => months, for this request.
	 *
	 * @var array<string,int>|null
	 */
	private static ?array $map = null;

	/**
	 * The default months for this request.
	 *
	 * @var int
	 */
	private static int $default = 0;

	/**
	 * Forget what was read, for tests and after a save.
	 */
	public static function reset(): void {
		self::$map     = null;
		self::$default = 0;
	}

	/**
	 * Validate the stored shape: array( 'default' => int, 'rules' => list of model/months ).
	 *
	 * @param mixed $value Input.
	 * @return array{default:int,rules:array<int,array{model:string,months:int}>}|WP_Error
	 */
	public static function clean( $value ) {
		$value = is_array( $value ) ? $value : array();
		$out   = array(
			'default' => 0,
			'rules'   => array(),
		);

		$default = $value['default'] ?? 0;
		if ( 0 !== $default && ! self::blank( $default ) ) {
			$months = self::months( $default );
			if ( null === $months ) {
				return self::months_error( __( 'the default', 'performant-warranty-registration' ) );
			}
			$out['default'] = $months;
		}

		$seen = array();
		foreach ( (array) ( $value['rules'] ?? array() ) as $rule ) {
			$rule   = is_array( $rule ) ? $rule : array();
			$model  = is_string( $rule['model'] ?? null ) ? trim( sanitize_text_field( $rule['model'] ) ) : '';
			$months = $rule['months'] ?? '';
			if ( '' === $model && self::blank( $months ) ) {
				continue;
			}
			if ( '' === $model ) {
				return new WP_Error( 'invalid', __( 'Enter the model this length is for.', 'performant-warranty-registration' ) );
			}
			if ( mb_strlen( $model ) > self::MAX_MODEL ) {
				return new WP_Error( 'invalid', __( 'The model name is too long (at most 120 characters).', 'performant-warranty-registration' ) );
			}
			$count = self::months( $months );
			if ( null === $count ) {
				return self::months_error( $model );
			}
			$key = mb_strtolower( $model );
			if ( isset( $seen[ $key ] ) ) {
				/* translators: %s: model name. */
				return new WP_Error( 'invalid', sprintf( __( '%s already has a warranty length.', 'performant-warranty-registration' ), $model ) );
			}
			$seen[ $key ]   = true;
			$out['rules'][] = array(
				'model'  => $model,
				'months' => $count,
			);
			if ( count( $out['rules'] ) > self::MAX_RULES ) {
				return new WP_Error( 'invalid', __( 'At most 200 warranty lengths can be set.', 'performant-warranty-registration' ) );
			}
		}
		return $out;
	}

	/**
	 * The months that apply to a model, or null.
	 *
	 * @param string $model The row's model.
	 */
	public static function months_for( string $model ): ?int {
		self::load();
		$key = mb_strtolower( trim( $model ) );
		if ( isset( self::$map[ $key ] ) ) {
			return self::$map[ $key ];
		}
		return self::$default > 0 ? self::$default : null;
	}

	/**
	 * Purchase date plus months, the day clamped to the target month's last day.
	 *
	 * @param string $purchase_date Y-m-d.
	 * @param int    $months        Months.
	 * @return string|null Y-m-d, or null for an invalid date.
	 */
	public static function expiry( string $purchase_date, int $months ): ?string {
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $purchase_date, $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return null;
		}
		$index = (int) $m[1] * 12 + ( (int) $m[2] - 1 ) + $months;
		$year  = intdiv( $index, 12 );
		$month = $index % 12 + 1;
		$day   = min( (int) $m[3], self::days_in( $month, $year ) );
		return sprintf( '%04d-%02d-%02d', $year, $month, $day );
	}

	/**
	 * Active up to and including the expiry date, expired from the next day.
	 *
	 * @param string      $expiry Y-m-d.
	 * @param string|null $today  Y-m-d; the site's today by default.
	 * @return string 'active' or 'expired'.
	 */
	public static function state( string $expiry, ?string $today = null ): string {
		$today = $today ?? wp_date( 'Y-m-d' );
		return $today > $expiry ? 'expired' : 'active';
	}

	/**
	 * Expiry and state for a registration row.
	 *
	 * @param array<string,mixed> $row Needs model and purchase_date.
	 * @return array{expiry:string,state:string}|null Null when no length applies.
	 */
	public static function for_row( array $row ): ?array {
		$months = self::months_for( (string) ( $row['model'] ?? '' ) );
		if ( null === $months ) {
			return null;
		}
		$expiry = self::expiry( (string) ( $row['purchase_date'] ?? '' ), $months );
		if ( null === $expiry ) {
			return null;
		}
		return array(
			'expiry' => $expiry,
			'state'  => self::state( $expiry ),
		);
	}

	/**
	 * The words for a state.
	 *
	 * @param string $state 'active' or 'expired'.
	 */
	public static function label( string $state ): string {
		return 'expired' === $state
			? __( 'Expired', 'performant-warranty-registration' )
			: __( 'Active', 'performant-warranty-registration' );
	}

	/**
	 * Whether any rule or a default is set.
	 */
	public static function any(): bool {
		self::load();
		return self::$default > 0 || array() !== self::$map;
	}

	/**
	 * Read the setting once per request.
	 */
	private static function load(): void {
		if ( null !== self::$map ) {
			return;
		}
		$terms         = (array) Settings::get( 'warranty_terms' );
		self::$default = (int) ( $terms['default'] ?? 0 );
		self::$map     = array();
		foreach ( (array) ( $terms['rules'] ?? array() ) as $rule ) {
			self::$map[ mb_strtolower( trim( (string) $rule['model'] ) ) ] = (int) $rule['months'];
		}
	}

	/**
	 * Days in a month (February by the Gregorian rule).
	 *
	 * @param int $month 1-12.
	 * @param int $year  Year.
	 */
	private static function days_in( int $month, int $year ): int {
		if ( 2 === $month ) {
			return ( 0 === $year % 4 && ( 0 !== $year % 100 || 0 === $year % 400 ) ) ? 29 : 28;
		}
		return in_array( $month, array( 4, 6, 9, 11 ), true ) ? 30 : 31;
	}

	/**
	 * Empty input.
	 *
	 * @param mixed $value Input.
	 */
	private static function blank( $value ): bool {
		return null === $value || '' === $value || ( is_string( $value ) && '' === trim( $value ) );
	}

	/**
	 * A whole number from 1 to 120, or null.
	 *
	 * @param mixed $value Input.
	 */
	private static function months( $value ): ?int {
		if ( is_int( $value ) ) {
			$n = $value;
		} elseif ( is_string( $value ) && preg_match( '/^\s*\d{1,4}\s*$/', $value ) ) {
			$n = (int) $value;
		} else {
			return null;
		}
		return $n >= 1 && $n <= 120 ? $n : null;
	}

	/**
	 * The months error.
	 *
	 * @param string $what Model or "the default".
	 */
	private static function months_error( string $what ): WP_Error {
		/* translators: %s: model name, or "the default". */
		return new WP_Error( 'invalid', sprintf( __( 'Enter a whole number of months from 1 to 120 for %s.', 'performant-warranty-registration' ), $what ) );
	}
}
