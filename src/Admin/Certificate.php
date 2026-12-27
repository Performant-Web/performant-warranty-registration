<?php
/**
 * The printable certificate page for one registration (SPEC §8 F10, §9 component 19).
 *
 * @package Performant\WarrantyRegistration
 */

namespace Performant\WarrantyRegistration\Admin;

use DateTimeImmutable;
use Performant\WarrantyRegistration\Registration\Repository;
use Performant\WarrantyRegistration\Warranty\Terms;

/**
 * An admin-only page, printed by admin-post.php. It loads no script, font or image, sends nothing and stores nothing.
 */
final class Certificate {

	private const CAP = 'manage_options';

	/**
	 * Hook the action, for administrators and for logged-out visitors (who get a 403, not admin-post's 400).
	 */
	public static function register(): void {
		add_action( 'admin_post_perfwarranty_certificate', array( self::class, 'handle' ) );
		add_action( 'admin_post_nopriv_perfwarranty_certificate', array( self::class, 'deny' ) );
	}

	/**
	 * The address of one registration's certificate.
	 *
	 * @param int $id Row id.
	 */
	public static function url( int $id ): string {
		return add_query_arg(
			array(
				'action'   => 'perfwarranty_certificate',
				'id'       => $id,
				'_wpnonce' => wp_create_nonce( 'perfwarranty_certificate_' . $id ),
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * Answer 403 and stop.
	 */
	public static function deny(): void {
		wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'performant-warranty-registration' ), '', array( 'response' => 403 ) );
	}

	/**
	 * Print the page and stop (admin-post action).
	 */
	public static function handle(): void {
		$html = self::build();
		nocache_headers();
		header( 'Content-Type: text/html; charset=' . get_option( 'blog_charset' ) );
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
		exit;
	}

	/**
	 * Check the request, in order, and return the page; wp_die() ends a refused one.
	 */
	public static function build(): string {
		if ( ! current_user_can( self::CAP ) ) {
			self::deny();
		}
		$id = isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the id names the nonce, which is checked next.
		check_admin_referer( 'perfwarranty_certificate_' . $id );
		$row = Repository::find( $id );
		if ( null === $row ) {
			wp_die(
				esc_html__( 'Registration not found', 'performant-warranty-registration' ),
				'',
				array(
					'response'  => 404,
					'back_link' => true,
				)
			);
		}
		return self::page( $row );
	}

	/**
	 * The whole document.
	 *
	 * @param array<string,mixed> $row Registration.
	 */
	private static function page( array $row ): string {
		$lines = array(
			__( 'Model', 'performant-warranty-registration' )             => (string) $row['model'],
			__( 'Serial number', 'performant-warranty-registration' )     => (string) $row['serial'],
			__( 'Purchase date', 'performant-warranty-registration' )     => self::day( (string) $row['purchase_date'] ),
			__( 'Dealer', 'performant-warranty-registration' )            => (string) ( $row['dealer_name'] ?? '' ),
			__( 'Registered to', 'performant-warranty-registration' )     => (string) $row['name'],
			__( 'Registration date', 'performant-warranty-registration' ) => self::registered( (string) $row['created_gmt'] ),
		);
		$terms = Terms::for_row( $row );
		if ( null !== $terms ) {
			$lines[ __( 'Warranty expires', 'performant-warranty-registration' ) ] = self::day( $terms['expiry'] );
		}

		$title = __( 'Warranty certificate', 'performant-warranty-registration' );
		$dir   = is_rtl() ? ' dir="rtl"' : '';
		$out   = '<!DOCTYPE html><html lang="' . esc_attr( get_bloginfo( 'language' ) ) . '"' . $dir . '><head><meta charset="utf-8">';
		$out  .= '<meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">';
		$out  .= '<title>' . esc_html( $title ) . '</title><style>' . self::css() . '</style></head><body><main>';
		$out  .= '<p class="site">' . esc_html( get_bloginfo( 'name' ) ) . '</p><h1>' . esc_html( $title ) . '</h1><dl>';
		foreach ( $lines as $label => $value ) {
			$out .= '<dt>' . esc_html( $label ) . '</dt><dd>' . esc_html( '' === $value ? '—' : $value ) . '</dd>';
		}
		$out .= '</dl><p class="noprint">' . esc_html__( "Use your browser's Print command to print it or save it as a PDF.", 'performant-warranty-registration' ) . '</p>';
		return $out . '</main></body></html>';
	}

	/**
	 * A calendar date in the site's format, without a timezone shift.
	 *
	 * @param string $ymd Y-m-d.
	 */
	private static function day( string $ymd ): string {
		$date = DateTimeImmutable::createFromFormat( '!Y-m-d H:i', $ymd . ' 12:00', wp_timezone() );
		return false === $date ? $ymd : (string) wp_date( get_option( 'date_format' ), $date->getTimestamp() );
	}

	/**
	 * A GMT time as a date in the site's zone and format.
	 *
	 * @param string $gmt Y-m-d H:i:s in UTC.
	 */
	private static function registered( string $gmt ): string {
		$stamp = strtotime( $gmt . ' UTC' );
		return false === $stamp ? '' : (string) wp_date( get_option( 'date_format' ), $stamp );
	}

	/**
	 * Our one stylesheet.
	 */
	private static function css(): string {
		return 'body{font-family:sans-serif;color:#000;background:#fff;margin:0}main{max-width:40rem;margin:2rem auto;padding:2rem;border:2px solid #000}'
			. 'h1{margin:.25em 0 1em}.site{margin:0;font-size:1.25rem}dt{font-weight:700;margin-top:1em}dd{margin:.25em 0 0;overflow-wrap:anywhere}'
			. '.noprint{margin-top:2em;color:#444}@media print{main{border:0;margin:0}.noprint{display:none}}';
	}
}
