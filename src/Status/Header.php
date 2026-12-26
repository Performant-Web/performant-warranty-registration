<?php
/**
 * The green, amber or red header of the main screen (SPEC §9 component 16, §12 F8, F2, F4).
 *
 * @package Performant\WarrantyRegistration
 */

namespace Performant\WarrantyRegistration\Status;

use Performant\WarrantyRegistration\Admin\DetailScreen;
use Performant\WarrantyRegistration\Admin\ListScreen;
use Performant\WarrantyRegistration\Form\Block;
use Performant\WarrantyRegistration\Form\Shortcode;
use Performant\WarrantyRegistration\Mail\Receipt;
use Performant\WarrantyRegistration\Registration\Repository;
use Performant\WarrantyRegistration\Registration\Table;
use Performant\WarrantyRegistration\Spam\Guard;

/**
 * Says what is wrong, how to fix it and where to read more. Red stops the screen; amber and green show counts.
 */
final class Header {

	private const CAP   = 'manage_options';
	private const GUIDE = 'https://performantweb.com/guides/warranty-registration/';

	/**
	 * Hook the two admin-post actions.
	 */
	public static function register(): void {
		add_action( 'admin_post_perfwarranty_repair', array( self::class, 'handle_repair' ) );
		add_action( 'admin_post_perfwarranty_dismiss_mail_error', array( self::class, 'handle_dismiss' ) );
	}

	/**
	 * What needs attention, worst first.
	 *
	 * @return array<int,array{level:string,cause:string,fix:string,anchor:string,action:string}>
	 */
	public static function checks(): array {
		$cause = Table::check();
		if ( null !== $cause ) {
			return array(
				array(
					'level'  => 'red',
					'cause'  => $cause,
					'fix'    => __( 'Press Repair to create or update the table. If it fails again, copy diagnostics and ask for help.', 'performant-warranty-registration' ),
					'anchor' => 'table',
					'action' => 'repair',
				),
			);
		}
		$turned = Guard::turned_away();
		$out    = array();
		$mail   = get_option( Receipt::ERROR_OPTION );
		if ( is_array( $mail ) ) {
			$out[] = array(
				'level'  => 'amber',
				'cause'  => sprintf(
					/* translators: 1: which email, 2: site time, 3: the error. */
					__( 'An email failed: %1$s at %2$s: %3$s.', 'performant-warranty-registration' ),
					(string) ( $mail['which'] ?? '' ),
					DetailScreen::when( (string) ( $mail['time_gmt'] ?? '' ) ),
					rtrim( (string) ( $mail['error'] ?? '' ), '.' )
				),
				'fix'    => __( "Check the site's mail settings or an SMTP plugin, then send a test.", 'performant-warranty-registration' ),
				'anchor' => 'email',
				'action' => 'dismiss',
			);
		}
		if ( $turned['cap'] > 0 || Repository::is_full() ) {
			$out[] = array(
				'level'  => 'amber',
				'cause'  => sprintf(
					/* translators: %s: the row cap. */
					__( 'The registrations list is full (%s rows). New registrations are refused.', 'performant-warranty-registration' ),
					number_format_i18n( Table::cap() )
				),
				'fix'    => __( 'Delete or export old registrations, or raise the cap with the perfwarranty_row_cap filter.', 'performant-warranty-registration' ),
				'anchor' => 'cap',
				'action' => '',
			);
		}
		if ( $turned['site'] > 0 ) {
			$out[] = array(
				'level'  => 'amber',
				'cause'  => sprintf(
					/* translators: 1: the hourly limit, 2: how many were turned away. */
					__( 'The site-wide limit of %1$s registrations an hour was reached; %2$s were turned away.', 'performant-warranty-registration' ),
					number_format_i18n( (int) apply_filters( 'perfwarranty_rate_limit_site', 200 ) ),
					number_format_i18n( $turned['site'] )
				),
				'fix'    => __( 'If these are real customers, raise it with perfwarranty_rate_limit_site.', 'performant-warranty-registration' ),
				'anchor' => 'limit',
				'action' => '',
			);
		}
		return $out;
	}

	/**
	 * Draw the header.
	 *
	 * @return bool False when red: the rest of the screen must not be drawn.
	 */
	public static function render(): bool {
		$checks = self::checks();
		self::notice();
		if ( array() === $checks ) {
			echo '<div class="notice notice-success inline" role="status"><p>' . esc_html__( 'Everything is working.', 'performant-warranty-registration' ) . '</p>';
			self::counts();
			echo '</div>';
			self::placement();
			return true;
		}
		$red = 'red' === $checks[0]['level'];
		echo '<div class="notice ' . ( $red ? 'notice-error' : 'notice-warning' ) . ' inline" role="status">';
		foreach ( $checks as $check ) {
			echo '<p>' . esc_html( $check['cause'] ) . ' ' . esc_html( $check['fix'] ) . ' <a href="' . esc_url( self::GUIDE . '#' . $check['anchor'] ) . '" target="_blank" rel="noopener">' . esc_html__( 'Learn more', 'performant-warranty-registration' ) . '</a></p>';
			if ( '' !== $check['action'] ) {
				self::button( $check['action'] );
			}
		}
		if ( ! $red ) {
			self::counts();
		}
		echo '</div>';
		if ( ! $red ) {
			self::placement();
		}
		return ! $red;
	}

	/**
	 * Whether a published post holds the form, as the block or the shortcode (SPEC F8).
	 *
	 * Bounded: the 200 most recently changed published posts of public types, one query.
	 */
	public static function form_placed(): bool {
		$posts = get_posts(
			array(
				'post_type'              => array_values( get_post_types( array( 'public' => true ) ) ),
				'post_status'            => 'publish',
				'orderby'                => 'modified',
				'order'                  => 'DESC',
				'posts_per_page'         => 200, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- the bound is the point (SPEC F8).
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);
		foreach ( $posts as $post ) {
			if ( has_block( Block::NAME, $post ) || has_shortcode( $post->post_content, Shortcode::TAG ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The amber line when the form is on no published page. Never red, never hides the list.
	 */
	private static function placement(): void {
		if ( self::form_placed() ) {
			return;
		}
		echo '<div class="notice notice-warning inline" role="status"><p>' . esc_html__( "The registration form isn't on any published page yet (checked the 200 most recently changed).", 'performant-warranty-registration' ) . ' ' . esc_html__( 'Add the Warranty registration block to a page, or paste this shortcode:', 'performant-warranty-registration' ) . ' <input type="text" readonly size="28" onfocus="this.select()" value="[' . esc_attr( Shortcode::TAG ) . ']" /> <a href="' . esc_url( self::GUIDE . '#add-the-form' ) . '" target="_blank" rel="noopener">' . esc_html__( 'Learn more', 'performant-warranty-registration' ) . '</a></p></div>';
	}

	/**
	 * Repair the table (admin-post action).
	 */
	public static function handle_repair(): void {
		self::guard( 'perfwarranty_repair' );
		$result  = Table::repair();
		$message = true === $result ? __( 'Table repaired.', 'performant-warranty-registration' ) : $result->get_error_message();
		self::back( true === $result ? 'ok' : 'error', $message );
	}

	/**
	 * Delete the recorded mail error (admin-post action).
	 */
	public static function handle_dismiss(): void {
		self::guard( 'perfwarranty_dismiss_mail_error' );
		delete_option( Receipt::ERROR_OPTION );
		self::back( 'ok', __( 'Mail error dismissed.', 'performant-warranty-registration' ) );
	}

	/**
	 * Refuse anyone but an administrator with a good nonce.
	 *
	 * @param string $action Nonce action.
	 */
	private static function guard( string $action ): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'performant-warranty-registration' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( $action );
	}

	/**
	 * Go back to the screen with a result, 303.
	 *
	 * @param string $kind    'ok' or 'error'.
	 * @param string $message What happened.
	 */
	private static function back( string $kind, string $message ): void {
		wp_safe_redirect(
			add_query_arg(
				array(
					'perfwarranty_result' => $kind,
					'perfwarranty_msg'    => rawurlencode( $message ),
				),
				ListScreen::url()
			),
			303
		);
		exit;
	}

	/**
	 * The result of the last action, from the address.
	 */
	private static function notice(): void {
		if ( ! isset( $_GET['perfwarranty_msg'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- shows text only, escaped.
			return;
		}
		$ok  = isset( $_GET['perfwarranty_result'] ) && 'ok' === $_GET['perfwarranty_result']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$msg = sanitize_text_field( wp_unslash( $_GET['perfwarranty_msg'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		echo '<div class="notice ' . ( $ok ? 'notice-success' : 'notice-error' ) . ' inline"><p>' . esc_html( $msg ) . '</p></div>';
	}

	/**
	 * A one-button form for an action.
	 *
	 * @param string $action 'repair' or 'dismiss'.
	 */
	private static function button( string $action ): void {
		$repair = 'repair' === $action;
		$name   = $repair ? 'perfwarranty_repair' : 'perfwarranty_dismiss_mail_error';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( $name ) . '" />';
		wp_nonce_field( $name );
		echo '<button type="submit" class="button' . ( $repair ? ' button-primary' : '' ) . '">' . esc_html( $repair ? __( 'Repair', 'performant-warranty-registration' ) : __( 'Dismiss', 'performant-warranty-registration' ) ) . '</button></form>';
	}

	/**
	 * The one line of counts.
	 */
	private static function counts(): void {
		$today  = get_gmt_from_date( (string) wp_date( 'Y-m-d 00:00:00' ) );
		$month  = get_gmt_from_date( (string) wp_date( 'Y-m-01 00:00:00' ) );
		$c      = Repository::summary_counts( $today, $month );
		$turned = Guard::turned_away();
		$away   = $turned['honeypot'] + $turned['visitor'] + $turned['site'] + $turned['cap'];
		echo '<p>' . esc_html(
			sprintf(
				/* translators: 1: today, 2: this month, 3: total, 4: needing review, 5: turned away this hour. */
				__( 'Today %1$d · This month %2$d · Total %3$d · Needs review %4$d · Turned away this hour %5$d', 'performant-warranty-registration' ),
				$c['today'],
				$c['month'],
				$c['total'],
				$c['needs_review'],
				$away
			)
		) . '</p>';
	}
}
