<?php
/**
 * Test-only lab (SPEC §12): mail capture and a full-page-cache stand-in.
 * tests/ never ships (.distignore). Names use `wrlab_`, outside the plugin's `perfwarranty_` prefix,
 * so neither the leftover scan nor the uninstall ever sees them. Nothing here makes an HTTP request.
 *
 * Mail: `pre_wp_mail` sends nothing and records each call in the option `wrlab_mail`. The option
 * `wrlab_mail_mode` is `capture` (default, wp_mail() returns true) or `fail` (the call is recorded,
 * `wp_mail_failed` fires and wp_mail() returns false).
 *
 * Page cache: when the option `wrlab_page_cache` is '1', the first anonymous GET of a front-end page
 * is stored once and replayed byte for byte to every later visitor, as a full-page cache does.
 *
 * @package Performant\WarrantyRegistration
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- `wrlab_` is deliberate, see above.

/** Hook the lab in. Safe to call again. */
function wrlab_register(): void {
	add_filter( 'pre_wp_mail', 'wrlab_mail_capture', 1, 2 );
	add_action( 'template_redirect', 'wrlab_cache_serve', 0 );
	add_filter( 'perfwarranty_rate_limit_visitor', 'wrlab_rate_limit_visitor' );
}

/**
 * The visitor limit from the option `wrlab_rate_limit_visitor`, when set.
 *
 * @param int $limit The plugin's limit.
 */
function wrlab_rate_limit_visitor( $limit ) {
	$set = (int) get_option( 'wrlab_rate_limit_visitor', 0 );
	return $set > 0 ? $set : $limit;
}

/**
 * The pre_wp_mail filter.
 *
 * @param mixed                $pre  Unused.
 * @param array<string, mixed> $atts The wp_mail() arguments.
 * @return bool
 */
function wrlab_mail_capture( $pre, $atts ): bool {
	unset( $pre );
	$sent   = wrlab_mail_sent();
	$sent[] = array(
		'to'          => $atts['to'] ?? '',
		'subject'     => $atts['subject'] ?? '',
		'message'     => $atts['message'] ?? '',
		'headers'     => $atts['headers'] ?? '',
		'attachments' => $atts['attachments'] ?? array(),
		'time'        => microtime( true ),
	);
	update_option( 'wrlab_mail', $sent, false );

	if ( 'fail' === get_option( 'wrlab_mail_mode', 'capture' ) ) {
		do_action( 'wp_mail_failed', new WP_Error( 'wp_mail_failed', 'Lab: the mail server refused the message.', $atts ) );
		return false;
	}
	return true;
}

/** @return array<int, array<string, mixed>> Every captured call, oldest first. */
function wrlab_mail_sent(): array {
	$sent = get_option( 'wrlab_mail', array() );
	return is_array( $sent ) ? $sent : array();
}

/** Forget the captured mail. */
function wrlab_mail_reset(): void {
	update_option( 'wrlab_mail', array(), false );
}

/** @param string $mode `capture` or `fail`. */
function wrlab_mail_mode( string $mode ): void {
	update_option( 'wrlab_mail_mode', 'fail' === $mode ? 'fail' : 'capture', false );
}

/** Whether a full-page cache would serve this request: an anonymous GET of a front-end page. */
function wrlab_cache_applies(): bool {
	$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
	if ( 'GET' !== $method || is_user_logged_in() ) {
		return false;
	}
	foreach ( array_keys( $_COOKIE ) as $name ) {
		if ( str_starts_with( (string) $name, 'wordpress_logged_in_' ) ) {
			return false;
		}
	}
	$uri = wrlab_request_uri();
	if ( str_contains( $uri, 'rest_route=' ) || str_contains( $uri, 'preview=' ) || str_contains( $uri, 'feed=' ) ) {
		return false;
	}
	$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
	return ! preg_match( '#/(wp-admin|wp-json|feed)(/|$)|/(admin-post|admin-ajax|wp-cron)\.php$#', $path );
}

/** The request URI as sent. */
function wrlab_request_uri(): string {
	return isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
}

/** @param string $uri Request URI. */
function wrlab_cache_option( string $uri ): string {
	return 'wrlab_cache_' . md5( $uri );
}

/**
 * @param string $uri  Request URI.
 * @param string $html The finished page.
 */
function wrlab_cache_store( string $uri, string $html ): void {
	update_option( wrlab_cache_option( $uri ), $html, false );
}

/** @param string $uri Request URI. */
function wrlab_cache_get( string $uri ): ?string {
	$copy = get_option( wrlab_cache_option( $uri ), null );
	return is_string( $copy ) ? $copy : null;
}

/** Drop every stored copy. */
function wrlab_cache_clear(): void {
	global $wpdb;
	$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'wrlab_cache_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	foreach ( $names as $name ) {
		delete_option( $name ); // Also drops the object-cache entry.
	}
}

/** The template_redirect hook: replay a stored copy, or store this one. */
function wrlab_cache_serve(): void {
	if ( '1' !== (string) get_option( 'wrlab_page_cache', '' ) || ! wrlab_cache_applies() ) {
		return;
	}
	$uri  = wrlab_request_uri();
	$copy = wrlab_cache_get( $uri );
	if ( null !== $copy ) {
		header( 'X-Wrlab-Cache: hit' );
		echo $copy; // phpcs:ignore WordPress.Security.EscapeOutput -- A stored page, replayed as it was.
		exit;
	}
	header( 'X-Wrlab-Cache: miss' );
	ob_start(
		static function ( string $html ) use ( $uri ): string {
			if ( 200 === http_response_code() ) {
				wrlab_cache_store( $uri, $html );
			}
			return $html;
		}
	);
}

wrlab_register();
