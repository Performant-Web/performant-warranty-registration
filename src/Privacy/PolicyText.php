<?php
/**
 * The suggested privacy policy text (SPEC F7, §13, §14 Install).
 *
 * @package Performant\WarrantyRegistration
 */

namespace Performant\WarrantyRegistration\Privacy;

/**
 * Suggests text for the site's privacy policy on Settings → Privacy → Policy guide.
 * Wording is provisional (issue #41), reviewed at the release gate (DECISIONS row 111).
 */
final class PolicyText {

	/**
	 * Hand the text to WordPress (on admin_init).
	 */
	public static function register(): void {
		if ( ! is_admin() || ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		wp_add_privacy_policy_content( __( 'Warranty Registration', 'performant-warranty-registration' ), wp_kses_post( wpautop( self::text(), false ) ) );
	}

	/**
	 * The suggested text, plain.
	 */
	public static function text(): string {
		return __( 'When you register a product, this site stores the model, serial number, purchase date and dealer you enter, your name, email address and, if you give them, your phone number and order number, and the time you agreed to this. They are kept on this site only, are not sent to anyone else, and are kept until the site owner deletes them. You will receive one email confirming your registration.', 'performant-warranty-registration' );
	}
}
