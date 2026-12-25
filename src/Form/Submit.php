<?php
/**
 * The one path a registration takes in: admin-post.php and the REST route (SPEC §9 component 7, F1).
 *
 * @package Performant\WarrantyRegistration
 */

namespace Performant\WarrantyRegistration\Form;

use Performant\WarrantyRegistration\Core\Settings;
use Performant\WarrantyRegistration\Lifecycle;
use Performant\WarrantyRegistration\Links\Orders;
use Performant\WarrantyRegistration\Links\DealerLocator;
use Performant\WarrantyRegistration\Registration\Repository;
use Performant\WarrantyRegistration\Registration\Validator;
use Performant\WarrantyRegistration\Spam\Guard;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Both entry points call process(). Nothing here reads the current user, the visitor's IP address or
 * user agent (F1 criterion 9, Must never 7).
 */
final class Submit {

	private const MAX_INSTANCE = 50;

	/**
	 * Register the REST route.
	 */
	public static function register_route(): void {
		register_rest_route(
			'performant-warranty/v1',
			'/registrations',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'handle_rest' ),
				// Public by design: visitors are not logged in, and the form must work behind a page cache (SPEC §9, §13). The validation of F1 applies (and the guards of F2, once added).
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Validate and store a submission.
	 *
	 * @param array<string,mixed> $input Posted values.
	 * @return array{id:int}|WP_Error
	 */
	public static function process( array $input ) {
		Lifecycle::maybe_upgrade();
		// Before the field filter drops the honeypot.
		$turned = Guard::check( $input );
		if ( 'honeypot' === $turned ) {
			// Looks like a success: nothing stored, nothing sent (F2 criterion 1).
			return array( 'id' => 0 );
		}
		if ( null !== $turned ) {
			return new WP_Error(
				'perfwarranty_try_later',
				__( 'Too many registrations right now. Please try again later.', 'performant-warranty-registration' ),
				array(
					'status' => 429,
					'field'  => '',
				)
			);
		}

		$allowed = array_flip( array_merge( Validator::FIELDS, array( 'dealer_id' ) ) );
		$input   = array_intersect_key( $input, $allowed );
		// Without WooCommerce the form has no order number field, so a posted one is dropped (F6).
		$hidden = Settings::hidden_fields();
		if ( ! Orders::available() ) {
			$hidden[] = 'order_ref';
		}

		$result = Validator::validate( $input, $hidden, null, DealerLocator::choices() ?? array() );
		if ( $result['errors'] ) {
			return new WP_Error(
				'perfwarranty_invalid',
				(string) reset( $result['errors'] ),
				array(
					'status' => 400,
					'field'  => (string) key( $result['errors'] ),
					'errors' => $result['errors'],
				)
			);
		}

		$row            = $result['clean'];
		$row['ack_gmt'] = current_time( 'mysql', true );
		$id             = Repository::insert( $row );
		if ( $id < 1 ) {
			return new WP_Error(
				'perfwarranty_not_saved',
				__( 'Your registration could not be saved. Please try again.', 'performant-warranty-registration' ),
				array( 'status' => 500 )
			);
		}

		/**
		 * Fires after a registration is stored.
		 *
		 * @param int $id The registration id.
		 */
		do_action( 'perfwarranty_registered', $id );
		Guard::count_stored();
		return array( 'id' => $id );
	}

	/**
	 * The REST callback.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_rest( WP_REST_Request $request ) {
		$params = $request->get_json_params();
		if ( ! is_array( $params ) ) {
			$params = $request->get_body_params();
		}
		$result = self::process( $params );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		// No id and no status: a flagged duplicate looks like any other (Must never 5, 9).
		return new WP_REST_Response( array( 'message' => (string) Settings::get( 'success_message' ) ), 201 );
	}

	/**
	 * The admin-post handler: process, then redirect back to the form's anchor.
	 */
	public static function handle_post(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- public, cache-safe form, SPEC §13
		$post   = wp_unslash( $_POST );
		$result = self::process( $post );
		wp_safe_redirect( self::redirect_target( $post, $result ), 303 );
		exit;
	}

	/**
	 * Where the visitor goes after a post.
	 *
	 * @param array<string,mixed>          $post   Posted values.
	 * @param array<string,mixed>|WP_Error $result process()'s answer.
	 */
	public static function redirect_target( array $post, $result ): string {
		$instance = isset( $post['perfwarranty_instance'] ) && is_scalar( $post['perfwarranty_instance'] ) ? absint( $post['perfwarranty_instance'] ) : 1;
		$instance = max( 1, min( self::MAX_INSTANCE, $instance ) );
		$sfx      = Renderer::suffix( $instance );

		$return = isset( $post['perfwarranty_return'] ) && is_string( $post['perfwarranty_return'] ) ? $post['perfwarranty_return'] : '';
		$base   = (string) wp_validate_redirect( $return, home_url( '/' ) );
		$base   = (string) strtok( $base, '#' );

		if ( ! is_wp_error( $result ) ) {
			return $base . '#perfwarranty-done' . $sfx;
		}
		if ( 'perfwarranty_try_later' === $result->get_error_code() ) {
			return $base . '#perfwarranty-later' . $sfx;
		}
		$data  = $result->get_error_data();
		$field = is_array( $data ) && isset( $data['field'] ) ? (string) $data['field'] : '';
		return $base . '#perfwarranty-error' . ( '' !== $field ? '-' . $field : '' ) . $sfx;
	}
}
