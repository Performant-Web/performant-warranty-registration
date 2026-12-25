<?php
/**
 * The personal-data eraser (SPEC F7, §9 component 14).
 *
 * @package Performant\WarrantyRegistration
 */

namespace Performant\WarrantyRegistration\Privacy;

use Performant\WarrantyRegistration\Registration\Repository;

/**
 * Deletes the registrations for an email address from Tools → Erase Personal Data, 50 per call.
 * Whole rows go (F7; provisional, DECISIONS row 111). One of the ways a row is deleted (Must never 3).
 */
final class Eraser {

	/**
	 * Add ours to WordPress's erasers (on wp_privacy_personal_data_erasers).
	 *
	 * @param mixed $erasers Registered erasers.
	 * @return array<string,mixed>
	 */
	public static function register( $erasers ): array {
		$erasers = is_array( $erasers ) ? $erasers : array();

		$erasers['performant-warranty-registration'] = array(
			'eraser_friendly_name' => __( 'Product registrations', 'performant-warranty-registration' ),
			'callback'             => array( self::class, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Delete the next batch. Always reads the first page: the rows of earlier calls are already gone,
	 * so WordPress's page number would skip rows.
	 *
	 * @param string $email Address asked about.
	 * @param int    $page  Page WordPress is on; not used, see above.
	 * @return array{items_removed: bool, items_retained: bool, messages: string[], done: bool}
	 */
	public static function erase( $email, $page = 1 ): array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- WordPress passes it.
		$rows    = Repository::by_email( (string) $email, 1, Exporter::PER_PAGE );
		$removed = Repository::delete( array_column( $rows, 'id' ) );

		$messages = array();
		if ( $removed > 0 ) {
			/* translators: %d: number of registrations deleted. */
			$messages[] = sprintf( _n( '%d product registration removed.', '%d product registrations removed.', $removed, 'performant-warranty-registration' ), $removed );
		}
		return array(
			'items_removed'  => $removed > 0,
			'items_retained' => false,
			'messages'       => $messages,
			'done'           => count( $rows ) < Exporter::PER_PAGE,
		);
	}
}
