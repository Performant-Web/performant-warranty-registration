<?php
/**
 * The registrant's receipt (SPEC F4, §9 component 9).
 *
 * @package Performant\WarrantyRegistration
 */

namespace Performant\WarrantyRegistration\Mail;

use Performant\WarrantyRegistration\Core\Settings;
use Performant\WarrantyRegistration\Registration\Repository;
use Performant\WarrantyRegistration\Registration\Validator;
use WP_Error;

/**
 * Sends one plain-text email to the registrant with what they entered, when the receipt is on (the
 * default). It is the only email a registrant ever gets (Must never 2). No headers of ours: the site's
 * mail settings decide the sender. Every value has its line breaks removed, so none can add a header.
 * A failed send keeps the row and records the error for the status screen (STANDARDS N10).
 */
final class Receipt {

	public const ERROR_OPTION = 'perfwarranty_last_mail_error';

	/** Row column of each shown field, in form order (OwnerNotice uses it too). */
	public const COLUMNS = array(
		'model'         => 'model',
		'serial'        => 'serial',
		'purchase_date' => 'purchase_date',
		'dealer'        => 'dealer_name',
		'name'          => 'name',
		'email'         => 'email',
		'phone'         => 'phone',
		'order_ref'     => 'order_ref',
	);

	/**
	 * Send the receipt for a stored registration (on perfwarranty_registered).
	 *
	 * @param int $id Registration id.
	 */
	public static function send( $id ): void {
		if ( ! Settings::get( 'receipt' ) ) {
			return;
		}
		$row = Repository::find( (int) $id );
		if ( null === $row ) {
			return;
		}
		$message = self::message( $row );
		$to      = self::one_line( (string) $row['email'] );
		$error   = self::capture( fn() => wp_mail( $to, $message['subject'], $message['body'] ) );
		if ( null !== $error ) {
			self::record_failure( 'receipt', $error );
		}
	}

	/**
	 * The subject and body, after the perfwarranty_receipt_message filter.
	 *
	 * @param array<string,mixed> $row Stored row.
	 * @return array{subject: string, body: string}
	 */
	public static function message( array $row ): array {
		$ours = array(
			'subject' => self::subject(),
			'body'    => self::body( $row ),
		);

		$filtered = self::filtered( $ours, $row );
		return self::well_formed( $filtered ) ? array(
			'subject' => self::one_line( $filtered['subject'] ),
			'body'    => $filtered['body'],
		) : $ours;
	}

	/**
	 * The filter's result, which may be anything.
	 *
	 * @param array{subject: string, body: string} $ours Our message.
	 * @param array<string,mixed>                  $row  Stored row.
	 * @return mixed
	 */
	private static function filtered( array $ours, array $row ) {
		/**
		 * Filters the receipt email. A result that is not an array of string subject and body is ignored.
		 *
		 * @param array{subject: string, body: string} $ours The subject and plain-text body.
		 * @param array<string,mixed>                  $row  The stored registration.
		 */
		return apply_filters( 'perfwarranty_receipt_message', $ours, $row );
	}

	/**
	 * Whether a filter result has a string subject and a string body.
	 *
	 * @param mixed $message Filter result.
	 * @phpstan-assert-if-true array{subject: string, body: string} $message
	 */
	private static function well_formed( $message ): bool {
		return is_array( $message ) && isset( $message['subject'], $message['body'] )
			&& is_string( $message['subject'] ) && is_string( $message['body'] );
	}

	/**
	 * Keep the last mail error, for the status screen: one option, autoload off, only the newest.
	 *
	 * @param string $which Which email: receipt or owner_notice.
	 * @param string $error What went wrong.
	 */
	public static function record_failure( string $which, string $error ): void {
		update_option(
			self::ERROR_OPTION,
			array(
				'time_gmt' => current_time( 'mysql', true ),
				'which'    => $which,
				'error'    => $error,
			),
			false
		);
	}

	/**
	 * Run a send and return its error, or null when it worked. The wp_mail_failed message is caught
	 * by a listener present only during this send.
	 *
	 * @param callable():bool $send The send.
	 */
	public static function capture( callable $send ): ?string {
		$caught   = '';
		$listener = static function ( $error ) use ( &$caught ): void {
			if ( $error instanceof WP_Error ) {
				$caught = $error->get_error_message();
			}
		};
		add_action( 'wp_mail_failed', $listener );
		$sent = $send();
		remove_action( 'wp_mail_failed', $listener );
		if ( $sent ) {
			return null;
		}
		return '' !== $caught ? $caught : 'wp_mail() returned false';
	}

	/**
	 * The subject: the site title with any line break removed.
	 */
	private static function subject(): string {
		$site = sanitize_text_field( self::one_line( wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ) ) );
		/* translators: %s: the site title. */
		return sprintf( __( 'Your product registration at %s', 'performant-warranty-registration' ), $site );
	}

	/**
	 * The plain-text body: what was received, the registration date and the site address.
	 *
	 * @param array<string,mixed> $row Stored row.
	 */
	private static function body( array $row ): string {
		$lines = array( __( 'Thank you for registering your product. This is what we received:', 'performant-warranty-registration' ), '' );
		foreach ( self::COLUMNS as $field => $column ) {
			$value = self::one_line( (string) ( $row[ $column ] ?? '' ) );
			if ( '' !== trim( $value ) ) {
				$lines[] = Validator::label( $field ) . ': ' . $value;
			}
		}
		$created = strtotime( (string) $row['created_gmt'] . ' UTC' );
		$lines[] = sprintf(
			/* translators: %s: the date of the registration. */
			__( 'Registered on: %s', 'performant-warranty-registration' ),
			(string) wp_date( (string) get_option( 'date_format' ), false === $created ? null : $created )
		);
		$lines[] = '';
		$lines[] = home_url( '/' );
		return implode( "\n", $lines ) . "\n";
	}

	/**
	 * A value with every line break turned into a space (OwnerNotice uses it too).
	 *
	 * @param string $value Text.
	 */
	public static function one_line( string $value ): string {
		return str_replace( array( "\r", "\n" ), ' ', $value );
	}
}
