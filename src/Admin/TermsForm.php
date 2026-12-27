<?php
/**
 * The warranty-length editor on the main screen (SPEC §9 component 18, F9).
 *
 * @package Performant\WarrantyRegistration
 */

namespace Performant\WarrantyRegistration\Admin;

use Performant\WarrantyRegistration\Core\Settings;
use Performant\WarrantyRegistration\Warranty\Terms;
use WP_Error;

/**
 * Draws the warranty-length form and saves it through Core\Settings. No JavaScript.
 */
final class TermsForm {

	public const ACTION   = 'perfwarranty_save_terms';
	private const CAP     = 'manage_options';
	private const NEW_ROW = 3;

	/**
	 * Hook the save handler.
	 */
	public static function register(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
	}

	/**
	 * The admin-post handler: save, remember an error for the next screen, go back (303).
	 */
	public static function handle(): void {
		$result = self::save_request();
		$args   = array( 'terms-saved' => '1' );
		if ( $result instanceof WP_Error ) {
			set_transient(
				self::error_key(),
				array(
					'message' => $result->get_error_message(),
					'input'   => self::posted(),
				),
				60
			);
			$args = array( 'terms-error' => '1' );
		}
		wp_safe_redirect( add_query_arg( $args, ListScreen::url() ), 303 );
		exit;
	}

	/**
	 * Check the capability and the nonce (403 otherwise), then save the posted rows.
	 *
	 * @return true|WP_Error
	 */
	public static function save_request() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'performant-warranty-registration' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION );
		$input  = self::posted();
		$result = Settings::save( array( 'warranty_terms' => $input ) );
		Terms::reset();
		if ( true !== $result ) {
			return $result;
		}
		$clean = Terms::clean( $input );
		if ( $clean instanceof WP_Error || Settings::get( 'warranty_terms' ) !== $clean ) {
			return new WP_Error( 'invalid', __( "The warranty lengths couldn't be saved. The old ones are kept.", 'performant-warranty-registration' ) );
		}
		return true;
	}

	/**
	 * The posted default and rows, as strings, in the shape Terms::clean() takes.
	 *
	 * @return array{default:string,rules:array<int,array{model:string,months:string}>}
	 */
	private static function posted(): array {
		$post  = isset( $_POST['perfwarranty_terms'] ) && is_array( $_POST['perfwarranty_terms'] ) ? wp_unslash( $_POST['perfwarranty_terms'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- callers check the nonce first; every value is cleaned below.
		$text  = static fn( $value ): string => is_string( $value ) ? sanitize_text_field( $value ) : '';
		$rules = array();
		foreach ( is_array( $post['rules'] ?? null ) ? $post['rules'] : array() as $row ) {
			$row     = is_array( $row ) ? $row : array();
			$rules[] = array(
				'model'  => $text( $row['model'] ?? '' ),
				'months' => $text( $row['months'] ?? '' ),
			);
		}
		return array(
			'default' => $text( $post['default'] ?? '' ),
			'rules'   => $rules,
		);
	}

	/**
	 * The transient holding a failed save for this user.
	 */
	private static function error_key(): string {
		return 'perfwarranty_terms_error_' . get_current_user_id();
	}

	/**
	 * Draw the notices and the form.
	 */
	public static function render(): void {
		$error = get_transient( self::error_key() );
		if ( is_array( $error ) ) {
			delete_transient( self::error_key() );
		} else {
			$error = null;
		}
		echo '<h2>' . esc_html__( 'Warranty lengths', 'performant-warranty-registration' ) . '</h2>';
		if ( $error ) {
			echo '<div class="notice notice-error inline"><p role="alert">' . esc_html( (string) $error['message'] ) . '</p></div>';
		} elseif ( isset( $_GET['terms-saved'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- shows a notice only.
			echo '<div class="notice notice-success inline"><p>' . esc_html__( 'Warranty lengths saved.', 'performant-warranty-registration' ) . '</p></div>';
		}
		$values = $error ? $error['input'] : self::stored();
		if ( '' === $values['default'] && array() === $values['rules'] ) {
			echo '<p>' . esc_html__( 'No warranty lengths yet.', 'performant-warranty-registration' ) . '</p>';
			echo '<p class="description">' . esc_html__( 'Set how many months the warranty lasts for a model. The expiry is worked out from the purchase date and shown to you, never to the customer.', 'performant-warranty-registration' ) . '</p>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="perfwarranty-terms">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" />';
		wp_nonce_field( self::ACTION );
		echo '<table class="form-table" role="presentation"><tr><th scope="row"><label for="perfwarranty-terms-default">' . esc_html__( 'Default length (months)', 'performant-warranty-registration' ) . '</label></th><td>';
		echo '<input type="number" min="1" max="120" step="1" class="small-text" name="perfwarranty_terms[default]" id="perfwarranty-terms-default" value="' . esc_attr( $values['default'] ) . '" />';
		echo '</td></tr></table>';
		self::rows_table( $values['rules'] );
		submit_button( __( 'Save warranty lengths', 'performant-warranty-registration' ) );
		echo '</form><hr />';
	}

	/**
	 * The saved rules as strings, for the form.
	 *
	 * @return array{default:string,rules:array<int,array{model:string,months:string}>}
	 */
	private static function stored(): array {
		$terms = (array) Settings::get( 'warranty_terms' );
		$rules = array();
		foreach ( (array) ( $terms['rules'] ?? array() ) as $rule ) {
			$rules[] = array(
				'model'  => (string) $rule['model'],
				'months' => (string) $rule['months'],
			);
		}
		$default = (int) ( $terms['default'] ?? 0 );
		return array(
			'default' => $default > 0 ? (string) $default : '',
			'rules'   => $rules,
		);
	}

	/**
	 * The table of rules, followed by empty rows to add new ones.
	 *
	 * @param array<int,array{model:string,months:string}> $rules Rows to show.
	 */
	private static function rows_table( array $rules ): void {
		echo '<table class="widefat striped" style="max-width:40em"><thead><tr><th scope="col">' . esc_html__( 'Model', 'performant-warranty-registration' ) . '</th><th scope="col">' . esc_html__( 'Months', 'performant-warranty-registration' ) . '</th></tr></thead><tbody>';
		for ( $i = 0; $i < self::NEW_ROW; $i++ ) {
			$rules[] = array(
				'model'  => '',
				'months' => '',
			);
		}
		foreach ( array_values( $rules ) as $i => $rule ) {
			echo '<tr><td><input type="text" class="regular-text" maxlength="' . esc_attr( (string) Terms::MAX_MODEL ) . '" name="perfwarranty_terms[rules][' . (int) $i . '][model]" value="' . esc_attr( $rule['model'] ) . '" aria-label="' . esc_attr__( 'Model', 'performant-warranty-registration' ) . '" /></td>';
			echo '<td><input type="number" min="1" max="120" step="1" class="small-text" name="perfwarranty_terms[rules][' . (int) $i . '][months]" value="' . esc_attr( $rule['months'] ) . '" aria-label="' . esc_attr__( 'Months', 'performant-warranty-registration' ) . '" /></td></tr>';
		}
		echo '</tbody></table>';
	}
}
