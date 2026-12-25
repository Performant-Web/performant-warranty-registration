<?php
/**
 * Field rules, limits, the serial key and the purchase-date check (SPEC §8, §9, §12 F1, F3).
 *
 * @package Performant\WarrantyRegistration
 */

namespace Performant\WarrantyRegistration\Registration;

/**
 * A pure validator: posted values in, a cleaned row and one message per failing field out. No database,
 * no HTTP, no output. Text is not run through sanitize_text_field(): that deletes `<script>` and
 * `"><img …>`, which are stored and later escaped wherever they are shown (SPEC F4, F5, §13). Turning
 * control characters (CR, LF) into spaces is what stops header injection. Only the form's own fields
 * reach the row, so an IP address or user agent can never be stored (Must never 7).
 */
final class Validator {

	/** The form's fields, in its order (SPEC §7). */
	public const FIELDS = array( 'model', 'serial', 'purchase_date', 'dealer', 'name', 'email', 'phone', 'order_ref', 'ack' );

	/** Most characters (not bytes) each text field may hold (SPEC §8). */
	public const LIMITS = array(
		'model'     => 120,
		'serial'    => 80,
		'dealer'    => 160,
		'name'      => 120,
		'email'     => 190,
		'phone'     => 40,
		'order_ref' => 40,
	);

	/** Fields the owner may hide; a hidden field's posted value is dropped (F1 criterion 4). */
	public const HIDEABLE = array( 'dealer', 'phone', 'order_ref' );

	/** Fields that must not be empty when shown; phone and order number are optional (SPEC §7). */
	private const REQUIRED = array( 'model', 'serial', 'purchase_date', 'dealer', 'name', 'email' );

	private const MIN_DATE = '1990-01-01';

	/** Whitespace and the dashes phones and word processors type for `-`. */
	private const KEY_STRIP = '/[\s\x{2D}\x{2010}-\x{2015}\x{2212}]+/u';

	/**
	 * The visible label of a field, shared with the form.
	 *
	 * @param string $field A name from FIELDS.
	 */
	public static function label( string $field ): string {
		$labels = array(
			'model'         => __( 'Model', 'performant-warranty-registration' ),
			'serial'        => __( 'Serial number', 'performant-warranty-registration' ),
			'purchase_date' => __( 'Purchase date', 'performant-warranty-registration' ),
			'dealer'        => __( 'Dealer', 'performant-warranty-registration' ),
			'name'          => __( 'Name', 'performant-warranty-registration' ),
			'email'         => __( 'Email', 'performant-warranty-registration' ),
			'phone'         => __( 'Phone', 'performant-warranty-registration' ),
			'order_ref'     => __( 'Order number', 'performant-warranty-registration' ),
		);
		return $labels[ $field ] ?? $field;
	}

	/**
	 * Check and clean a submission.
	 *
	 * @param array<string,mixed>    $input   Posted values; keys outside FIELDS and dealer_id are ignored.
	 * @param string[]               $hidden  Fields the owner hid; only HIDEABLE names count.
	 * @param string|null            $today   Y-m-d; defaults to the site's date, not UTC.
	 * @param array<int,string>|null $dealers Dealer Locator's id => name, or null to take dealer_id as posted.
	 * @return array{clean: array<string,mixed>, errors: array<string,string>}
	 */
	public static function validate( array $input, array $hidden = array(), ?string $today = null, ?array $dealers = null ): array {
		$hidden = array_values( array_intersect( self::HIDEABLE, $hidden ) );
		$today  = $today ?? current_time( 'Y-m-d' );

		$values = array();
		$errors = array();
		$chosen = self::chosen_dealer( $input['dealer_id'] ?? null, $dealers );
		if ( null !== $chosen ) {
			// The dealer's own name wins over whatever was posted (F6).
			$input['dealer'] = $chosen[1];
		}
		foreach ( self::FIELDS as $field ) {
			if ( in_array( $field, $hidden, true ) ) {
				$values[ $field ] = '';
				continue;
			}
			if ( 'ack' === $field ) {
				$error = self::check_ack( $input['ack'] ?? null );
			} else {
				$values[ $field ] = self::clean( $input[ $field ] ?? '' );
				$error            = self::check_field( $field, $values[ $field ], $today );
			}
			if ( '' !== $error ) {
				$errors[ $field ] = $error;
			}
		}

		return array(
			'clean'  => self::row( $values, null === $dealers ? ( $input['dealer_id'] ?? null ) : ( $chosen[0] ?? null ) ),
			'errors' => $errors,
		);
	}

	/**
	 * The dealer a posted id names, when Dealer Locator's list is known.
	 *
	 * @param mixed                  $posted  Posted dealer_id.
	 * @param array<int,string>|null $dealers id => name.
	 * @return array{0:int,1:string}|null
	 */
	private static function chosen_dealer( $posted, ?array $dealers ): ?array {
		if ( null === $dealers || ! is_scalar( $posted ) || ! preg_match( '/^[1-9]\d{0,17}$/', (string) $posted ) ) {
			return null;
		}
		$id = (int) $posted;
		return isset( $dealers[ $id ] ) ? array( $id, $dealers[ $id ] ) : null;
	}

	/**
	 * The key a serial is matched by: upper case, no whitespace or dashes (F3).
	 *
	 * @param string $serial Serial as typed.
	 */
	public static function serial_key( string $serial ): string {
		return (string) preg_replace( self::KEY_STRIP, '', mb_strtoupper( trim( $serial ) ) );
	}

	/**
	 * Clean one text value: a non-string is empty; invalid UTF-8 goes; control characters and runs
	 * of whitespace become one space; the ends are trimmed. Markup and quotes stay as text.
	 *
	 * @param mixed $value Posted value.
	 */
	private static function clean( $value ): string {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$value = wp_check_invalid_utf8( $value, true );
		$value = (string) preg_replace( '/\p{Cc}/u', ' ', $value );
		$value = (string) preg_replace( '/\s+/u', ' ', $value );
		return trim( $value );
	}

	/**
	 * The first rule a field fails (required, then length, then format), or ''.
	 *
	 * @param string $field Field name.
	 * @param string $value Cleaned value.
	 * @param string $today Y-m-d.
	 */
	private static function check_field( string $field, string $value, string $today ): string {
		if ( '' === $value ) {
			return in_array( $field, self::REQUIRED, true ) ? self::required_message( $field ) : '';
		}
		$limit = self::LIMITS[ $field ] ?? 0;
		if ( $limit && mb_strlen( $value ) > $limit ) {
			return sprintf(
				/* translators: 1: field label, e.g. "Serial number"; 2: the most characters allowed. */
				__( '%1$s is too long (at most %2$d characters).', 'performant-warranty-registration' ),
				self::label( $field ),
				$limit
			);
		}
		if ( 'email' === $field && ! is_email( $value ) ) {
			return __( 'Enter a valid email address.', 'performant-warranty-registration' );
		}
		if ( 'serial' === $field && '' === self::serial_key( $value ) ) {
			return self::required_message( 'serial' );
		}
		if ( 'purchase_date' === $field ) {
			return self::check_date( $value, $today );
		}
		return '';
	}

	/**
	 * A real calendar date, not after today and not before 1990 (SPEC §8). Compared as Y-m-d strings:
	 * a purchase date is a date, not a time, so no timezone conversion applies.
	 *
	 * @param string $value Cleaned value.
	 * @param string $today Y-m-d.
	 */
	private static function check_date( string $value, string $today ): string {
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts ) || ! checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] ) ) {
			return __( 'Enter the purchase date as a real date (YYYY-MM-DD).', 'performant-warranty-registration' );
		}
		if ( $value > $today ) {
			return __( "The purchase date can't be in the future.", 'performant-warranty-registration' );
		}
		if ( $value < self::MIN_DATE ) {
			return __( "The purchase date can't be before 1 January 1990.", 'performant-warranty-registration' );
		}
		return '';
	}

	/**
	 * The privacy box must be ticked (F1 criterion 8).
	 *
	 * @param mixed $value Posted value.
	 */
	private static function check_ack( $value ): string {
		if ( '1' === $value || true === $value ) {
			return '';
		}
		return __( 'Tick the box to agree that your details are stored.', 'performant-warranty-registration' );
	}

	/**
	 * The message for an empty required field.
	 *
	 * @param string $field Field name.
	 */
	private static function required_message( string $field ): string {
		$messages = array(
			'model'         => __( 'Enter the model.', 'performant-warranty-registration' ),
			'serial'        => __( 'Enter the serial number.', 'performant-warranty-registration' ),
			'purchase_date' => __( 'Enter the purchase date.', 'performant-warranty-registration' ),
			'dealer'        => __( 'Enter the dealer.', 'performant-warranty-registration' ),
			'name'          => __( 'Enter your name.', 'performant-warranty-registration' ),
			'email'         => __( 'Enter your email address.', 'performant-warranty-registration' ),
		);
		return $messages[ $field ] ?? '';
	}

	/**
	 * The row shape Repository::insert() takes; Form\Submit adds ack_gmt.
	 *
	 * @param array<string,string> $values    Cleaned values; hidden fields are ''.
	 * @param mixed                $dealer_id Posted dealer id.
	 * @return array<string,mixed>
	 */
	private static function row( array $values, $dealer_id ): array {
		$is_id = ( is_int( $dealer_id ) && $dealer_id > 0 )
			|| ( is_string( $dealer_id ) && preg_match( '/^[1-9]\d{0,17}$/', $dealer_id ) );

		return array(
			'model'         => $values['model'],
			'serial'        => $values['serial'],
			'serial_key'    => self::serial_key( $values['serial'] ),
			'purchase_date' => $values['purchase_date'],
			'dealer_name'   => $values['dealer'],
			'dealer_id'     => $is_id && '' !== $values['dealer'] ? (int) $dealer_id : null,
			'name'          => $values['name'],
			'email'         => $values['email'],
			'phone'         => '' === $values['phone'] ? null : $values['phone'],
			'order_ref'     => '' === $values['order_ref'] ? null : $values['order_ref'],
			'ack'           => true,
		);
	}
}
