<?php
/**
 * The settings registry (CORE C2): typed fields declared as data, defaults, validation and saving.
 *
 * @package Performant\WarrantyRegistration
 */

namespace Performant\WarrantyRegistration\Core;

use Performant\WarrantyRegistration\Warranty\Terms;
use WP_Error;

/**
 * Reads and saves the fields declared in src/data/settings.php, all in one option, autoload off (SPEC §9),
 * and the separate keep-data switch that Lifecycle reads at uninstall.
 */
final class Settings {

	public const OPTION      = 'perfwarranty_settings';
	public const KEEP_OPTION = 'perfwarranty_keep_data';

	/**
	 * The declaration.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private static function schema(): array {
		return require dirname( __DIR__ ) . '/data/settings.php';
	}

	/**
	 * Every default.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults(): array {
		return array_map( static fn( array $rule ) => $rule['default'], self::schema() );
	}

	/**
	 * Every value: the stored ones over the defaults; stored keys no longer declared are dropped.
	 *
	 * @return array<string,mixed>
	 */
	public static function all(): array {
		$defaults = self::defaults();
		$stored   = get_option( self::OPTION, array() );
		if ( ! is_array( $stored ) ) {
			return $defaults;
		}
		return array_merge( $defaults, array_intersect_key( $stored, $defaults ) );
	}

	/**
	 * One value.
	 *
	 * @param string $key Field.
	 * @return mixed Null for an unknown field.
	 */
	public static function get( string $key ) {
		return self::all()[ $key ] ?? null;
	}

	/**
	 * The optional form fields the owner hid, in form order.
	 *
	 * @return string[]
	 */
	public static function hidden_fields(): array {
		return (array) self::get( 'hidden_fields' );
	}

	/**
	 * Validate every known field in the input and save; nothing is saved when one fails.
	 *
	 * @param array<string,mixed> $input Field => value; unknown keys are ignored.
	 * @return true|WP_Error The first error, with data `field`.
	 */
	public static function save( array $input ) {
		$all = self::all();
		foreach ( self::schema() as $key => $rule ) {
			if ( ! array_key_exists( $key, $input ) ) {
				continue;
			}
			$value = self::clean( $rule, $input[ $key ] );
			if ( $value instanceof WP_Error ) {
				return self::error( $key, $value->get_error_message() );
			}
			$all[ $key ] = $value;
		}

		// Checked on the result, so the address can't be cleared while the notice stays on.
		if ( $all['owner_notice'] && '' === $all['owner_email'] ) {
			return self::error( 'owner_email', self::schema()['owner_email']['required'] );
		}

		update_option( self::OPTION, $all, false );
		return true;
	}

	/**
	 * Whether the owner chose to keep the data on uninstall.
	 */
	public static function keep_data(): bool {
		return '1' === get_option( self::KEEP_OPTION, '0' );
	}

	/**
	 * Keep the data on uninstall, or not.
	 *
	 * @param bool $keep Keep it.
	 */
	public static function set_keep_data( bool $keep ): void {
		update_option( self::KEEP_OPTION, $keep ? '1' : '0', false );
	}

	/**
	 * One value, cleaned, or a WP_Error with the message.
	 *
	 * @param array<string,mixed> $rule  The field's rule.
	 * @param mixed               $value Input.
	 * @return mixed|WP_Error
	 */
	private static function clean( array $rule, $value ) {
		switch ( $rule['type'] ) {
			case 'hideable':
				return self::clean_hideable( $rule, $value );
			case 'text':
				$text = is_string( $value ) ? sanitize_text_field( $value ) : '';
				if ( '' === $text ) {
					return new WP_Error( 'invalid', $rule['empty'] );
				}
				return mb_strlen( $text ) > $rule['max'] ? new WP_Error( 'invalid', $rule['too_long'] ) : $text;
			case 'bool':
				if ( is_scalar( $value ) && in_array( $value, array( true, 1, '1', 'true' ), true ) ) {
					return true;
				}
				if ( is_scalar( $value ) && in_array( $value, array( false, 0, '0', 'false', '' ), true ) ) {
					return false;
				}
				return new WP_Error( 'invalid', __( 'Choose on or off.', 'performant-warranty-registration' ) );
			case 'terms':
				$terms = Terms::clean( $value );
				Terms::reset();
				return $terms;
			case 'email':
				$email = is_string( $value ) ? trim( $value ) : null;
				if ( null === $email || ( '' !== $email && ! is_email( $email ) ) ) {
					return new WP_Error( 'invalid', $rule['invalid'] );
				}
				return $email;
		}
		return new WP_Error( 'invalid', __( 'This setting is not valid.', 'performant-warranty-registration' ) );
	}

	/**
	 * A list of hideable field names, de-duplicated, in form order.
	 *
	 * @param array<string,mixed> $rule  Rule.
	 * @param mixed               $value Input.
	 * @return string[]|WP_Error
	 */
	private static function clean_hideable( array $rule, $value ) {
		if ( ! is_array( $value ) ) {
			return new WP_Error( 'invalid', $rule['invalid'] );
		}
		foreach ( $value as $name ) {
			if ( ! is_string( $name ) || ! in_array( $name, $rule['choices'], true ) ) {
				return new WP_Error( 'invalid', $rule['invalid'] );
			}
		}
		return array_values( array_intersect( $rule['choices'], $value ) );
	}

	/**
	 * The error shape the screen shows next to the field.
	 *
	 * @param string $field   Field.
	 * @param string $message Message.
	 */
	private static function error( string $field, string $message ): WP_Error {
		return new WP_Error( 'perfwarranty_invalid_setting', $message, array( 'field' => $field ) );
	}
}
