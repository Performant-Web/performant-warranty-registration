<?php
/**
 * The form markup and its hidden messages (SPEC §9 component 4, F1).
 *
 * @package Performant\WarrantyRegistration
 */

namespace Performant\WarrantyRegistration\Form;

use Performant\WarrantyRegistration\Core\Settings;
use Performant\WarrantyRegistration\Links\Orders;
use Performant\WarrantyRegistration\Links\DealerLocator;
use Performant\WarrantyRegistration\Registration\Validator;

/**
 * Prints the registration form. The output for a page is the same for every visitor: no nonce, no
 * timestamp, nothing from the current user, so a full-page cache can store it (F1, P5). Messages are
 * in the markup, hidden; CSS `:target` shows one after the no-JavaScript redirect.
 */
final class Renderer {

	/** The honeypot's name: no word autofill or a password manager maps to a field (F2). */
	public const HONEYPOT = 'perfwarranty_extra';

	public const STYLE = 'perfwarranty-form';

	public const SCRIPT = 'perfwarranty-form';

	/** Fields the form never prints in the loop; the order number goes after the dealer, only with WooCommerce (F6). */
	private const LEFT_OUT = array( 'order_ref', 'ack' );

	private const OPTIONAL = array( 'phone', 'order_ref' );

	private const TYPES = array(
		'purchase_date' => 'date',
		'email'         => 'email',
		'phone'         => 'tel',
	);

	private const AUTOCOMPLETE = array(
		'serial' => 'off',
		'name'   => 'name',
		'email'  => 'email',
		'phone'  => 'tel',
	);

	/**
	 * Forms printed so far in this request.
	 *
	 * @var int
	 */
	private static int $instance = 0;

	/**
	 * Register the stylesheet; it is enqueued only when a form is printed (§10).
	 */
	public static function register_style(): void {
		wp_register_style( self::STYLE, plugins_url( 'assets/css/form.css', PERFWARRANTY_FILE ), array(), PERFWARRANTY_VERSION );
		$script = plugins_url( 'assets/js/form.js', PERFWARRANTY_FILE );
		wp_register_script(
			self::SCRIPT,
			'' === $script ? false : $script,
			array(),
			PERFWARRANTY_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}

	/**
	 * The id suffix of the n-th form on a page: none for the first, so F1's anchors hold (§15 question 2).
	 *
	 * @param int $instance 1 for the first form.
	 */
	public static function suffix( int $instance ): string {
		return $instance > 1 ? '-' . $instance : '';
	}

	/**
	 * Forget the forms printed so far (tests).
	 */
	public static function reset(): void {
		self::$instance = 0;
	}

	/**
	 * The form's markup.
	 */
	public static function render(): string {
		++self::$instance;
		wp_enqueue_style( self::STYLE );
		wp_enqueue_script( self::SCRIPT );

		$settings = Settings::all();
		$sfx      = self::suffix( self::$instance );

		return sprintf(
			'<div class="perfwarranty" id="perfwarranty%1$s">%2$s<form class="perfwarranty-form" method="post" action="%3$s" data-perfwarranty-rest="%4$s">%5$s%6$s%7$s%8$s<button type="submit">%9$s</button></form></div>',
			esc_attr( $sfx ),
			self::messages( (string) $settings['success_message'], $sfx ),
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_url( rest_url( 'performant-warranty/v1/registrations' ) ),
			self::hidden_inputs(),
			self::fields( (array) $settings['hidden_fields'], $sfx ),
			self::honeypot(),
			self::ack( (string) $settings['privacy_text'], $sfx ),
			esc_html__( 'Register', 'performant-warranty-registration' )
		);
	}

	/**
	 * The success, error and try-later messages.
	 *
	 * @param string $success The owner's success message.
	 * @param string $sfx     Id suffix.
	 */
	private static function messages( string $success, string $sfx ): string {
		$messages = array(
			'done'  => array( 'status', $success ),
			'error' => array( 'alert', __( 'Your registration was not saved. Check the form and try again.', 'performant-warranty-registration' ) ),
			'later' => array( 'alert', __( 'Too many registrations right now. Please try again later.', 'performant-warranty-registration' ) ),
		);
		$html     = '';
		foreach ( $messages as $key => list( $role, $text ) ) {
			$html .= sprintf(
				'<div class="perfwarranty-message" id="%1$s" role="%2$s" tabindex="-1" hidden>%3$s</div>',
				esc_attr( 'perfwarranty-' . $key . $sfx ),
				esc_attr( $role ),
				esc_html( $text )
			);
		}
		return $html;
	}

	/**
	 * The action, instance and return address.
	 */
	private static function hidden_inputs(): string {
		$inputs = array(
			'action'                => 'perfwarranty_submit',
			'perfwarranty_instance' => (string) self::$instance,
			'perfwarranty_return'   => self::return_url(),
		);
		$html   = '';
		foreach ( $inputs as $name => $value ) {
			$html .= sprintf( '<input type="hidden" name="%1$s" value="%2$s">', esc_attr( $name ), esc_attr( $value ) );
		}
		return $html;
	}

	/**
	 * This page's address, the same for every visitor; Form\Submit validates it.
	 */
	private static function return_url(): string {
		if ( is_singular() ) {
			return (string) get_permalink( get_queried_object_id() );
		}
		$wp      = $GLOBALS['wp'] ?? null;
		$request = $wp instanceof \WP ? (string) $wp->request : '';
		return home_url( user_trailingslashit( $request ) );
	}

	/**
	 * The shown fields in Validator order, each with its label and hint.
	 *
	 * @param string[] $hidden Fields the owner hid.
	 * @param string   $sfx    Id suffix.
	 */
	private static function fields( array $hidden, string $sfx ): string {
		$html = '';
		foreach ( Validator::FIELDS as $field ) {
			if ( ! in_array( $field, self::LEFT_OUT, true ) && ! in_array( $field, $hidden, true ) ) {
				$html .= self::field( $field, $sfx );
			}
			if ( 'dealer' === $field && Orders::available() && ! in_array( 'order_ref', $hidden, true ) ) {
				$html .= self::field( 'order_ref', $sfx );
			}
		}
		return $html;
	}

	/**
	 * One field: label, input, hint.
	 *
	 * @param string $field Name from Validator::FIELDS.
	 * @param string $sfx   Id suffix.
	 */
	private static function field( string $field, string $sfx ): string {
		$id    = 'perfwarranty-' . $field . $sfx;
		$label = Validator::label( $field );
		$deals = 'dealer' === $field ? DealerLocator::choices() : null;
		if ( null !== $deals ) {
			return self::dealer_choice( $deals, $id, $sfx );
		}
		if ( in_array( $field, self::OPTIONAL, true ) ) {
			/* translators: %s: the field's label, e.g. Phone. */
			$label = sprintf( __( '%s (optional)', 'performant-warranty-registration' ), $label );
		}

		$attrs = '';
		if ( isset( Validator::LIMITS[ $field ] ) ) {
			$attrs .= sprintf( ' maxlength="%d"', Validator::LIMITS[ $field ] );
		}
		if ( 'purchase_date' === $field ) {
			// No max: a cached page may outlive the day; the server checks the date (F1).
			$attrs .= ' min="1990-01-01"';
		}
		if ( isset( self::AUTOCOMPLETE[ $field ] ) ) {
			$attrs .= sprintf( ' autocomplete="%s"', esc_attr( self::AUTOCOMPLETE[ $field ] ) );
		}
		if ( ! in_array( $field, self::OPTIONAL, true ) ) {
			$attrs .= ' required';
		}

		return sprintf(
			'<p class="perfwarranty-field"><label for="%1$s">%2$s</label><input type="%3$s" id="%1$s" name="%4$s"%5$s></p>%6$s',
			esc_attr( $id ),
			esc_html( $label ),
			esc_attr( self::TYPES[ $field ] ?? 'text' ),
			esc_attr( $field ),
			$attrs,
			self::hint( $field, $sfx )
		);
	}

	/**
	 * The dealer as a choice of Dealer Locator's dealers plus Other, with a text box for Other. The
	 * text box is always in the markup and CSS shows it for Other, so it works without JavaScript (F6).
	 *
	 * @param array<int,string> $dealers id => name, sorted.
	 * @param string            $id      The text box's id.
	 * @param string            $sfx     Id suffix.
	 */
	private static function dealer_choice( array $dealers, string $id, string $sfx ): string {
		$select_id = 'perfwarranty-dealer_id' . $sfx;
		$options   = '';
		foreach ( $dealers as $dealer_id => $name ) {
			$options .= sprintf( '<option value="%d">%s</option>', $dealer_id, esc_html( $name ) );
		}
		$options .= sprintf( '<option value="">%s</option>', esc_html__( 'Other', 'performant-warranty-registration' ) );

		return sprintf(
			'<p class="perfwarranty-field perfwarranty-dealer"><label for="%1$s">%2$s</label><select id="%1$s" name="dealer_id">%3$s</select></p><p class="perfwarranty-field perfwarranty-dealer-other"><label for="%4$s">%5$s</label><input type="text" id="%4$s" name="dealer" maxlength="%6$d" autocomplete="off"></p>%7$s',
			esc_attr( $select_id ),
			esc_html( Validator::label( 'dealer' ) ),
			$options,
			esc_attr( $id ),
			esc_html__( 'Dealer name', 'performant-warranty-registration' ),
			Validator::LIMITS['dealer'],
			self::hint( 'dealer', $sfx )
		);
	}

	/**
	 * A field's hidden hint, shown by the script or after a failed post.
	 *
	 * @param string $field Field.
	 * @param string $sfx   Id suffix.
	 */
	private static function hint( string $field, string $sfx ): string {
		$hints = array(
			'model'         => __( 'Enter the model (at most 120 characters).', 'performant-warranty-registration' ),
			'serial'        => __( 'Enter the serial number (at most 80 characters).', 'performant-warranty-registration' ),
			'purchase_date' => __( 'Enter the purchase date: a real date, not in the future and not before 1 January 1990.', 'performant-warranty-registration' ),
			'dealer'        => __( 'Enter the dealer (at most 160 characters).', 'performant-warranty-registration' ),
			'name'          => __( 'Enter your name (at most 120 characters).', 'performant-warranty-registration' ),
			'email'         => __( 'Enter a valid email address (at most 190 characters).', 'performant-warranty-registration' ),
			'phone'         => __( 'The phone number can have at most 40 characters.', 'performant-warranty-registration' ),
			'order_ref'     => __( 'The order number can have at most 40 characters.', 'performant-warranty-registration' ),
			'ack'           => __( 'Tick the box to agree that your details are stored.', 'performant-warranty-registration' ),
		);
		return sprintf(
			'<div class="perfwarranty-message" id="%1$s" hidden>%2$s</div>',
			esc_attr( 'perfwarranty-error-' . $field . $sfx ),
			esc_html( $hints[ $field ] ?? '' )
		);
	}

	/**
	 * The honeypot, off-screen rather than display:none, and skipped by password managers (F2).
	 */
	private static function honeypot(): string {
		return sprintf(
			'<div class="perfwarranty-hp" aria-hidden="true"><label>%1$s <input type="text" name="%2$s" value="" tabindex="-1" autocomplete="off" data-1p-ignore data-lpignore="true" data-bwignore data-form-type="other"></label></div>',
			esc_html__( 'Leave this field empty', 'performant-warranty-registration' ),
			esc_attr( self::HONEYPOT )
		);
	}

	/**
	 * The required privacy checkbox with the owner's wording.
	 *
	 * @param string $text Privacy text.
	 * @param string $sfx  Id suffix.
	 */
	private static function ack( string $text, string $sfx ): string {
		$id = 'perfwarranty-ack' . $sfx;
		return sprintf(
			'<p class="perfwarranty-field perfwarranty-ack"><input type="checkbox" id="%1$s" name="ack" value="1" required> <label for="%1$s">%2$s</label></p>%3$s',
			esc_attr( $id ),
			esc_html( $text ),
			self::hint( 'ack', $sfx )
		);
	}
}
