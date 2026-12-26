<?php
/**
 * Honeypot, rate limits and the row cap (SPEC §9 component 8, F2).
 *
 * @package Performant\WarrantyRegistration
 */

namespace Performant\WarrantyRegistration\Spam;

use Performant\WarrantyRegistration\Form\Renderer;
use Performant\WarrantyRegistration\Registration\Repository;

/**
 * Counts registrations in a fixed one-hour window, in transients keyed by a hash. No address, cookie
 * or browser storage is kept (Must never 4, 7).
 */
final class Guard {

	private const TURNED_AWAY = 'perfwarranty_turned_away';
	private const SITE_KEY    = 'perfwarranty_rl_site';

	/** The default site-wide hourly limit (SPEC F2); the filter can change it, never below 1. */
	public const SITE_DEFAULT = 200;

	/**
	 * Decide whether a submission goes on.
	 *
	 * @param array<string,mixed> $raw The posted values, before any field is dropped.
	 * @return string|null Null to go on, else 'honeypot', 'cap', 'site' or 'visitor'.
	 */
	public static function check( array $raw ): ?string {
		$trap = $raw[ Renderer::HONEYPOT ] ?? '';
		if ( is_array( $trap ) || '' !== trim( (string) $trap ) ) {
			return self::turn_away( 'honeypot' );
		}
		if ( Repository::is_full() ) {
			return self::turn_away( 'cap' );
		}
		if ( self::window_count( self::SITE_KEY ) >= self::site_limit() ) {
			return self::turn_away( 'site' );
		}
		if ( self::window_count( self::visitor_transient() ) >= self::limit( 'visitor', 5 ) ) {
			return self::turn_away( 'visitor' );
		}
		return null;
	}

	/**
	 * Count one stored registration against the visitor and the site.
	 */
	public static function count_stored(): void {
		self::bump( self::SITE_KEY );
		self::bump( self::visitor_transient() );
	}

	/**
	 * What was turned away in the current hour.
	 *
	 * @return array{honeypot:int,visitor:int,site:int,cap:int}
	 */
	public static function turned_away(): array {
		$data = get_transient( self::TURNED_AWAY );
		$out  = array(
			'honeypot' => 0,
			'visitor'  => 0,
			'site'     => 0,
			'cap'      => 0,
		);
		if ( ! is_array( $data ) || ( $data['hour'] ?? '' ) !== gmdate( 'Y-m-d H' ) ) {
			return $out;
		}
		foreach ( $out as $reason => $zero ) {
			$out[ $reason ] = (int) ( $data[ $reason ] ?? 0 );
		}
		return $out;
	}

	/**
	 * A keyed hash of the visitor's address. The address itself is never stored.
	 */
	public static function visitor_key(): string {
		return hash_hmac( 'sha256', self::address(), wp_salt( 'nonce' ) );
	}

	/**
	 * The transient that counts this visitor.
	 */
	private static function visitor_transient(): string {
		return 'perfwarranty_rl_' . substr( self::visitor_key(), 0, 32 );
	}

	/**
	 * A $_SERVER value as a trimmed string, '' when absent.
	 *
	 * @param string $key The $_SERVER key.
	 */
	private static function server_value( string $key ): string {
		return isset( $_SERVER[ $key ] ) && is_string( $_SERVER[ $key ] ) ? trim( sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) ) ) : '';
	}

	/**
	 * The visitor's address: REMOTE_ADDR, or the first valid one in the trusted proxy header.
	 */
	private static function address(): string {
		$remote = self::server_value( 'REMOTE_ADDR' );
		/**
		 * Name a $_SERVER key (such as HTTP_X_FORWARDED_FOR) to trust for the visitor's address.
		 *
		 * @param string $header Empty by default: only REMOTE_ADDR is used.
		 */
		$header = (string) apply_filters( 'perfwarranty_trusted_proxy_header', '' );
		if ( '' === $header || '' === self::server_value( $header ) ) {
			return $remote;
		}
		foreach ( explode( ',', self::server_value( $header ) ) as $candidate ) {
			$candidate = trim( $candidate );
			if ( false !== filter_var( $candidate, FILTER_VALIDATE_IP ) ) {
				return $candidate;
			}
		}
		return $remote;
	}

	/**
	 * The site-wide hourly limit after the site's filter, never below 1. Shown and enforced alike.
	 */
	public static function site_limit(): int {
		return self::limit( 'site', self::SITE_DEFAULT );
	}

	/**
	 * A limit after the site's filter.
	 *
	 * @param string $which   'visitor' or 'site'.
	 * @param int    $fallback The default.
	 */
	private static function limit( string $which, int $fallback ): int {
		/**
		 * Registrations allowed per hour, per visitor or for the whole site.
		 *
		 * @param int $fallback The default limit.
		 */
		return max( 1, (int) apply_filters( 'perfwarranty_rate_limit_' . $which, $fallback ) );
	}

	/**
	 * The count in a counter's current window.
	 *
	 * @param string $name Transient name.
	 */
	private static function window_count( string $name ): int {
		$data = get_transient( $name );
		return is_array( $data ) && (int) ( $data['until'] ?? 0 ) > time() ? (int) ( $data['count'] ?? 0 ) : 0;
	}

	/**
	 * Add one to a counter; a fixed window keeps its first expiry.
	 *
	 * @param string $name Transient name.
	 */
	private static function bump( string $name ): void {
		$data  = get_transient( $name );
		$until = is_array( $data ) ? (int) ( $data['until'] ?? 0 ) : 0;
		if ( $until <= time() ) {
			set_transient(
				$name,
				array(
					'count' => 1,
					'until' => time() + HOUR_IN_SECONDS,
				),
				HOUR_IN_SECONDS
			);
			return;
		}
		set_transient(
			$name,
			array(
				'count' => (int) ( $data['count'] ?? 0 ) + 1,
				'until' => $until,
			),
			max( 1, $until - time() )
		);
	}

	/**
	 * Record a refusal for the current hour.
	 *
	 * @param string $reason 'honeypot', 'cap', 'site' or 'visitor'.
	 */
	private static function turn_away( string $reason ): string {
		$counts            = self::turned_away();
		$counts[ $reason ] = $counts[ $reason ] + 1;
		$counts['hour']    = gmdate( 'Y-m-d H' );
		set_transient( self::TURNED_AWAY, $counts, HOUR_IN_SECONDS );
		return $reason;
	}
}
