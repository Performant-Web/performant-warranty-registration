<?php
/**
 * The owner's notice (SPEC F4, §9 component 10).
 *
 * @package Performant\WarrantyRegistration
 */

namespace Performant\WarrantyRegistration\Mail;

use Performant\WarrantyRegistration\Core\Settings;
use Performant\WarrantyRegistration\Registration\Repository;
use Performant\WarrantyRegistration\Registration\Validator;

/**
 * Sends one plain-text email to the owner's address for each stored registration, only when the owner
 * switched it on and the address is valid (off by default, DECISIONS row 115). It links to the row's
 * detail screen on the owner's own site. Every value has its line breaks removed, so none can add a
 * header. A failed send keeps the row and records the error, as the receipt does.
 */
final class OwnerNotice {

	/**
	 * Send the notice for a stored registration (on perfwarranty_registered).
	 *
	 * @param int $id Registration id.
	 */
	public static function send( $id ): void {
		$to = (string) Settings::get( 'owner_email' );
		if ( ! Settings::get( 'owner_notice' ) || ! is_email( $to ) ) {
			return;
		}
		$row = Repository::find( (int) $id );
		if ( null === $row ) {
			return;
		}
		$message = self::message( $row );
		$error   = Receipt::capture( fn() => wp_mail( $to, $message['subject'], $message['body'] ) );
		if ( null !== $error ) {
			Receipt::record_failure( 'owner_notice', $error );
		}
	}

	/**
	 * What the notice would say, from a sample row, without sending: for the main screen.
	 *
	 * @return array{subject: string, body: string}
	 */
	public static function preview(): array {
		return self::message(
			array(
				'id'            => 0,
				'model'         => __( 'Example model', 'performant-warranty-registration' ),
				'serial'        => 'SN-0001',
				'purchase_date' => (string) wp_date( 'Y-m-d' ),
				'name'          => __( 'Example Customer', 'performant-warranty-registration' ),
				'email'         => 'customer@example.com',
				'status'        => 'registered',
				'created_gmt'   => current_time( 'mysql', true ),
			)
		);
	}

	/**
	 * The subject and plain-text body for a row.
	 *
	 * @param array<string,mixed> $row Stored row.
	 * @return array{subject: string, body: string}
	 */
	public static function message( array $row ): array {
		return array(
			'subject' => self::subject( $row ),
			'body'    => self::body( $row ),
		);
	}

	/**
	 * The detail screen of a registration.
	 *
	 * @param int $id Registration id.
	 */
	public static function detail_url( int $id ): string {
		return admin_url( 'tools.php?page=performant-warranty-registration&registration=' . $id );
	}

	/**
	 * The subject: model and serial, flagged when the row needs review.
	 *
	 * @param array<string,mixed> $row Stored row.
	 */
	private static function subject( array $row ): string {
		$subject = sprintf(
			/* translators: 1: the product model, 2: the serial number. */
			__( 'New product registration: %1$s %2$s', 'performant-warranty-registration' ),
			(string) ( $row['model'] ?? '' ),
			(string) ( $row['serial'] ?? '' )
		);
		if ( 'needs_review' === ( $row['status'] ?? '' ) ) {
			$subject = __( '[Needs review]', 'performant-warranty-registration' ) . ' ' . $subject;
		}
		return trim( Receipt::one_line( $subject ) );
	}

	/**
	 * The body: each field in form order, the status, the date and time, and the link to the row.
	 *
	 * @param array<string,mixed> $row Stored row.
	 */
	private static function body( array $row ): string {
		$lines = array();
		foreach ( Receipt::COLUMNS as $field => $column ) {
			$value = Receipt::one_line( (string) ( $row[ $column ] ?? '' ) );
			if ( '' !== trim( $value ) ) {
				$lines[] = Validator::label( $field ) . ': ' . $value;
			}
		}
		/* translators: %s: the registration's status. */
		$lines[] = sprintf( __( 'Status: %s', 'performant-warranty-registration' ), self::status_label( (string) ( $row['status'] ?? '' ) ) );
		$created = strtotime( (string) ( $row['created_gmt'] ?? '' ) . ' UTC' );
		$format  = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		$lines[] = sprintf(
			/* translators: %s: the date and time of the registration. */
			__( 'Registered on: %s', 'performant-warranty-registration' ),
			(string) wp_date( $format, false === $created ? null : $created )
		);
		$lines[] = '';
		/* translators: %s: the address of the registration's screen in the site's admin. */
		$lines[] = sprintf( __( 'Open it: %s', 'performant-warranty-registration' ), self::detail_url( (int) ( $row['id'] ?? 0 ) ) );
		return implode( "\n", $lines ) . "\n";
	}

	/**
	 * A status as the owner reads it; a status added by a filter shows as stored.
	 *
	 * @param string $status Stored status.
	 */
	private static function status_label( string $status ): string {
		$labels = array(
			'registered'   => __( 'Registered', 'performant-warranty-registration' ),
			'needs_review' => __( 'Needs review', 'performant-warranty-registration' ),
			'void'         => __( 'Void', 'performant-warranty-registration' ),
		);
		return $labels[ $status ] ?? $status;
	}
}
