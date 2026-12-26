<?php
/**
 * The settings on the main screen, above the list (SPEC §9 component 11, F4).
 *
 * @package Performant\WarrantyRegistration
 */

namespace Performant\WarrantyRegistration\Admin;

use Performant\WarrantyRegistration\Core\Settings;
use Performant\WarrantyRegistration\Mail\OwnerNotice;
use Performant\WarrantyRegistration\Registration\Validator;
use WP_Error;

/**
 * Draws the settings form and saves it through Core\Settings. No separate settings page.
 */
final class SettingsPanel {

	public const ACTION = 'perfwarranty_save_settings';
	private const CAP   = 'manage_options';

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
		$args   = array( 'settings-saved' => '1' );
		if ( $result instanceof WP_Error ) {
			self::remember_error( $result );
			$args = array( 'settings-error' => '1' );
		}
		wp_safe_redirect( add_query_arg( $args, ListScreen::url() ), 303 );
		exit;
	}

	/**
	 * Keep the failed save and the typed input for this user's next screen, for 60 s.
	 *
	 * @param WP_Error $result The save error, with the field in its data.
	 */
	public static function remember_error( WP_Error $result ): void {
		set_transient(
			self::error_key(),
			array(
				'field'   => (string) ( $result->get_error_data()['field'] ?? '' ),
				'message' => $result->get_error_message(),
				'input'   => self::posted(),
			),
			60
		);
	}

	/**
	 * Check the capability and the nonce (403 otherwise), then save the posted fields.
	 *
	 * @return true|WP_Error
	 */
	public static function save_request() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'performant-warranty-registration' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION );
		$input  = self::posted();
		$result = Settings::save(
			array(
				'receipt'         => $input['receipt'],
				'owner_notice'    => $input['owner_notice'],
				'owner_email'     => $input['owner_email'],
				'hidden_fields'   => $input['hidden_fields'],
				'privacy_text'    => $input['privacy_text'],
				'success_message' => $input['success_message'],
			)
		);
		if ( true === $result ) {
			Settings::set_keep_data( '1' === $input['keep_data'] );
		}
		return $result;
	}

	/**
	 * The posted values in the shape Settings::save() takes. Unticked boxes arrive as absent.
	 *
	 * @return array<string,mixed>
	 */
	private static function posted(): array {
		$post  = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- callers check the nonce first; every value is cleaned below.
		$text  = static fn( string $key ): string => isset( $post[ $key ] ) && is_string( $post[ $key ] ) ? sanitize_text_field( wp_unslash( $post[ $key ] ) ) : '';
		$shown = isset( $post['shown'] ) && is_array( $post['shown'] ) ? array_map( 'sanitize_key', array_map( 'strval', wp_unslash( $post['shown'] ) ) ) : array();
		$hide  = array_values( array_diff( Validator::HIDEABLE, $shown ) );
		if ( ! self::has_orders() && in_array( 'order_ref', Settings::hidden_fields(), true ) ) {
			// The row isn't offered without WooCommerce, so leave its state as it was.
			$hide = array_values( array_unique( array_merge( $hide, array( 'order_ref' ) ) ) );
		} elseif ( ! self::has_orders() ) {
			$hide = array_values( array_diff( $hide, array( 'order_ref' ) ) );
		}
		return array(
			'receipt'         => isset( $post['receipt'] ) ? '1' : '0',
			'owner_notice'    => isset( $post['owner_notice'] ) ? '1' : '0',
			'owner_email'     => $text( 'owner_email' ),
			'hidden_fields'   => $hide,
			'privacy_text'    => $text( 'privacy_text' ),
			'success_message' => $text( 'success_message' ),
			'keep_data'       => isset( $post['keep_data'] ) ? '1' : '0',
		);
	}

	/**
	 * Whether WooCommerce is active, so the order number row is offered.
	 */
	private static function has_orders(): bool {
		return class_exists( 'WooCommerce' );
	}

	/**
	 * The transient holding a failed save for this user.
	 */
	private static function error_key(): string {
		return 'perfwarranty_settings_error_' . get_current_user_id();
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
		if ( isset( $_GET['settings-saved'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- shows a notice only.
			echo '<div class="notice notice-success inline"><p>' . esc_html__( 'Settings saved.', 'performant-warranty-registration' ) . '</p></div>';
		}
		$values = Settings::all() + array( 'keep_data' => Settings::keep_data() );
		if ( $error ) {
			$in                        = $error['input'];
			$values['receipt']         = '1' === $in['receipt'];
			$values['owner_notice']    = '1' === $in['owner_notice'];
			$values['owner_email']     = $in['owner_email'];
			$values['hidden_fields']   = $in['hidden_fields'];
			$values['privacy_text']    = $in['privacy_text'];
			$values['success_message'] = $in['success_message'];
			$values['keep_data']       = '1' === $in['keep_data'];
		}
		$errors = $error ? array( $error['field'] => $error['message'] ) : array();

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="perfwarranty-settings">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" />';
		wp_nonce_field( self::ACTION );
		self::emails( $values, $errors );
		self::form_section( $values, $errors );
		self::data_section( $values );
		submit_button( __( 'Save changes', 'performant-warranty-registration' ) );
		echo '</form><hr />';
	}

	/**
	 * A checkbox row's control.
	 *
	 * @param string $name    Field name.
	 * @param string $id      Element id.
	 * @param string $label   Label.
	 * @param bool   $checked Ticked.
	 * @param string $value   Value.
	 */
	private static function checkbox( string $name, string $id, string $label, bool $checked, string $value = '1' ): string {
		return '<label for="' . esc_attr( $id ) . '"><input type="checkbox" name="' . esc_attr( $name ) . '" id="' . esc_attr( $id ) . '" value="' . esc_attr( $value ) . '"' . checked( $checked, true, false ) . ' /> ' . esc_html( $label ) . '</label>';
	}

	/**
	 * A text input row.
	 *
	 * @param string               $name   Field name.
	 * @param string               $label  Label.
	 * @param string               $value  Value.
	 * @param array<string,string> $errors Messages by field.
	 * @param string               $type   Input type.
	 */
	private static function text_row( string $name, string $label, string $value, array $errors, string $type = 'text' ): void {
		$id = 'perfwarranty-' . $name;
		echo '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label></th><td>';
		echo '<input type="' . esc_attr( $type ) . '" class="regular-text" name="' . esc_attr( $name ) . '" id="' . esc_attr( $id ) . '" value="' . esc_attr( $value ) . '" />';
		if ( isset( $errors[ $name ] ) ) {
			echo '<div class="notice notice-error inline"><p class="description perfwarranty-field-error" role="alert"><span class="dashicons dashicons-warning" aria-hidden="true"></span> ' . esc_html( $errors[ $name ] ) . '</p></div>';
		}
		echo '</td></tr>';
	}

	/**
	 * One section.
	 *
	 * @param array<string,mixed>  $values Current values.
	 * @param array<string,string> $errors Messages by field.
	 */
	private static function emails( array $values, array $errors ): void {
		$preview = OwnerNotice::preview();
		echo '<h2>' . esc_html__( 'Emails', 'performant-warranty-registration' ) . '</h2><table class="form-table" role="presentation">';
		echo '<tr><th scope="row">' . esc_html__( 'Customer', 'performant-warranty-registration' ) . '</th><td>' . self::checkbox( 'receipt', 'perfwarranty-receipt', __( 'Send a receipt to the customer', 'performant-warranty-registration' ), (bool) $values['receipt'] ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in checkbox().
		echo '<tr><th scope="row">' . esc_html__( 'Owner', 'performant-warranty-registration' ) . '</th><td>' . self::checkbox( 'owner_notice', 'perfwarranty-owner_notice', __( 'Email me each new registration', 'performant-warranty-registration' ), (bool) $values['owner_notice'] ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in checkbox().
		self::text_row( 'owner_email', __( 'Send it to', 'performant-warranty-registration' ), (string) $values['owner_email'], $errors, 'email' );
		echo '<tr><th scope="row">' . esc_html__( 'Preview', 'performant-warranty-registration' ) . '</th><td><details><summary>' . esc_html__( 'What the email says', 'performant-warranty-registration' ) . '</summary>';
		echo '<pre>' . esc_html( $preview['subject'] . "\n\n" . $preview['body'] ) . '</pre></details></td></tr></table>';
	}

	/**
	 * One section.
	 *
	 * @param array<string,mixed>  $values Current values.
	 * @param array<string,string> $errors Messages by field.
	 */
	private static function form_section( array $values, array $errors ): void {
		$labels = array(
			'dealer'    => __( 'Dealer', 'performant-warranty-registration' ),
			'phone'     => __( 'Phone', 'performant-warranty-registration' ),
			'order_ref' => __( 'Order number', 'performant-warranty-registration' ),
		);
		echo '<h2>' . esc_html__( 'Form', 'performant-warranty-registration' ) . '</h2><table class="form-table" role="presentation">';
		echo '<tr><th scope="row">' . esc_html__( 'Fields to show', 'performant-warranty-registration' ) . '</th><td>';
		foreach ( $labels as $name => $label ) {
			if ( 'order_ref' === $name && ! self::has_orders() ) {
				continue;
			}
			echo '<p>' . self::checkbox( 'shown[]', 'perfwarranty-shown-' . $name, $label, ! in_array( $name, (array) $values['hidden_fields'], true ), $name ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in checkbox().
		}
		echo '</td></tr>';
		self::text_row( 'privacy_text', __( 'Privacy checkbox text', 'performant-warranty-registration' ), (string) $values['privacy_text'], $errors );
		self::text_row( 'success_message', __( 'Message after registering', 'performant-warranty-registration' ), (string) $values['success_message'], $errors );
		echo '</table>';
	}

	/**
	 * The data section.
	 *
	 * @param array<string,mixed> $values Current values.
	 */
	private static function data_section( array $values ): void {
		echo '<h2>' . esc_html__( 'Data', 'performant-warranty-registration' ) . '</h2><table class="form-table" role="presentation"><tr><th scope="row">' . esc_html__( 'On uninstall', 'performant-warranty-registration' ) . '</th><td>';
		echo self::checkbox( 'keep_data', 'perfwarranty-keep_data', __( 'Keep registrations and settings when the plugin is deleted', 'performant-warranty-registration' ), (bool) $values['keep_data'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in checkbox().
		echo '</td></tr></table>';
	}
}
