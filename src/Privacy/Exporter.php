<?php
/**
 * The personal-data exporter (SPEC F7, §9 component 14).
 *
 * @package Performant\WarrantyRegistration
 */

namespace Performant\WarrantyRegistration\Privacy;

use Performant\WarrantyRegistration\Admin\DetailScreen;
use Performant\WarrantyRegistration\Registration\Repository;
use Performant\WarrantyRegistration\Registration\Validator;

/**
 * Adds the registrations for an email address to Tools → Export Personal Data, 50 per page,
 * each with every stored field labelled as on the detail screen.
 */
final class Exporter {

	public const PER_PAGE = 50;

	/**
	 * Add ours to WordPress's exporters (on wp_privacy_personal_data_exporters).
	 *
	 * @param mixed $exporters Registered exporters.
	 * @return array<string,mixed>
	 */
	public static function register( $exporters ): array {
		$exporters = is_array( $exporters ) ? $exporters : array();

		$exporters['performant-warranty-registration'] = array(
			'exporter_friendly_name' => __( 'Product registrations', 'performant-warranty-registration' ),
			'callback'               => array( self::class, 'export' ),
		);
		return $exporters;
	}

	/**
	 * One page of the export.
	 *
	 * @param string $email Address asked about.
	 * @param int    $page  Page, from 1.
	 * @return array{data: array<int,array<string,mixed>>, done: bool}
	 */
	public static function export( $email, $page = 1 ): array {
		$rows = Repository::by_email( (string) $email, (int) $page, self::PER_PAGE );
		$data = array();
		foreach ( $rows as $row ) {
			$data[] = array(
				'group_id'    => 'perfwarranty-registrations',
				'group_label' => __( 'Product registrations', 'performant-warranty-registration' ),
				'item_id'     => 'perfwarranty-registration-' . $row['id'],
				'data'        => self::fields( $row ),
			);
		}
		return array(
			'data' => $data,
			'done' => count( $rows ) < self::PER_PAGE,
		);
	}

	/**
	 * Every stored field, then the status and the times.
	 *
	 * @param array<string,mixed> $row Registration.
	 * @return array<int,array{name: string, value: string}>
	 */
	private static function fields( array $row ): array {
		$fields = array();
		foreach ( array( 'model', 'serial', 'purchase_date', 'dealer', 'name', 'email', 'phone', 'order_ref' ) as $field ) {
			$key      = 'dealer' === $field ? 'dealer_name' : $field;
			$fields[] = array(
				'name'  => Validator::label( $field ),
				'value' => (string) ( $row[ $key ] ?? '' ),
			);
		}
		$extra = array(
			__( 'Status', 'performant-warranty-registration' )             => DetailScreen::status_label( (string) $row['status'] ),
			__( 'Status changed', 'performant-warranty-registration' )     => DetailScreen::when( (string) $row['status_gmt'] ),
			__( 'Registered', 'performant-warranty-registration' )         => DetailScreen::when( (string) $row['created_gmt'] ),
			__( 'Privacy box ticked', 'performant-warranty-registration' ) => DetailScreen::when( (string) $row['ack_gmt'] ),
		);
		foreach ( $extra as $name => $value ) {
			$fields[] = array(
				'name'  => (string) $name,
				'value' => $value,
			);
		}
		return $fields;
	}
}
