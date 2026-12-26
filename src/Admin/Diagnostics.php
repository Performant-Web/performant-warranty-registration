<?php
/**
 * Copy diagnostics (CORE C8): the support text for our screen and Site Health → Info. Nothing personal, nothing sent.
 *
 * @package Performant\WarrantyRegistration
 */

namespace Performant\WarrantyRegistration\Admin;

use Performant\WarrantyRegistration\Core\Settings;
use Performant\WarrantyRegistration\Links\DealerLocator;
use Performant\WarrantyRegistration\Mail\Receipt;
use Performant\WarrantyRegistration\Registration\Repository;
use Performant\WarrantyRegistration\Registration\Table;
use Performant\WarrantyRegistration\Spam\Guard;
use Performant\WarrantyRegistration\Status\Header;

/**
 * Builds the text from what the site already knows. Never reads a registration field or an address.
 */
final class Diagnostics {

	private const SCRIPT         = 'perfwarranty-admin';
	private const PLUGIN_HEADERS = array(
		'n' => 'Plugin Name',
		'v' => 'Version',
	);

	/**
	 * Hook the Site Health section.
	 */
	public static function register(): void {
		add_filter( 'debug_information', array( self::class, 'debug_information' ) );
	}

	/**
	 * The diagnostics as plain text, one "Label: value" per line.
	 */
	public static function text(): string {
		$lines = array();
		foreach ( self::facts() as $label => $value ) {
			$lines[] = $label . ': ' . $value;
		}
		return implode( "\n", $lines );
	}

	/**
	 * Our section for Site Health → Info.
	 *
	 * @param array<string,mixed> $info Sections so far.
	 * @return array<string,mixed>
	 */
	public static function debug_information( array $info ): array {
		$fields = array();
		foreach ( self::facts() as $label => $value ) {
			$fields[ sanitize_key( $label ) ] = array(
				'label' => $label,
				'value' => $value,
			);
		}
		$info['performant-warranty-registration'] = array(
			'label'  => __( 'Performant Warranty Registration', 'performant-warranty-registration' ),
			'fields' => $fields,
		);
		return $info;
	}

	/**
	 * Draw the read-only text and the copy button, and load the small script.
	 */
	public static function render(): void {
		wp_enqueue_script( self::SCRIPT, plugins_url( 'assets/js/admin.js', PERFWARRANTY_FILE ), array( 'wp-a11y' ), PERFWARRANTY_VERSION, true );
		wp_localize_script( self::SCRIPT, 'perfwarrantyAdmin', array( 'copied' => __( 'Copied.', 'performant-warranty-registration' ) ) );
		echo '<h2>' . esc_html__( 'Copy diagnostics', 'performant-warranty-registration' ) . '</h2>';
		echo '<p>' . esc_html__( 'Paste this when you ask for help. It has no registrant details and no email addresses, and nothing is sent anywhere.', 'performant-warranty-registration' ) . '</p>';
		echo '<p><label class="screen-reader-text" for="perfwarranty-diagnostics">' . esc_html__( 'Diagnostics', 'performant-warranty-registration' ) . '</label>';
		echo '<textarea id="perfwarranty-diagnostics" class="large-text code" rows="12" readonly>' . esc_textarea( self::text() ) . '</textarea></p>';
		echo '<p><button type="button" class="button" id="perfwarranty-copy" data-target="perfwarranty-diagnostics">' . esc_html__( 'Copy diagnostics', 'performant-warranty-registration' ) . '</button></p>';
	}

	/**
	 * Label => value, in the order shown.
	 *
	 * @return array<string,string>
	 */
	private static function facts(): array {
		return array_merge( self::environment(), self::settings(), self::data(), self::mail_and_cron(), self::site() );
	}

	/**
	 * Versions and the site's shape.
	 *
	 * @return array<string,string>
	 */
	private static function environment(): array {
		global $wpdb;
		$home = (array) wp_parse_url( home_url() );
		$out  = array(
			'WordPress'        => get_bloginfo( 'version' ),
			'PHP'              => PHP_VERSION,
			'Database server'  => (string) $wpdb->db_server_info(),
			'Web server'       => isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : 'unknown',
			'Plugin version'   => PERFWARRANTY_VERSION,
			'Database version' => (string) get_option( 'perfwarranty_db_version', 'none' ),
			'Multisite'        => is_multisite() ? 'yes' : 'no',
			'Home'             => ( $home['scheme'] ?? '' ) . '://' . ( $home['host'] ?? '' ),
			'WooCommerce'      => defined( 'WC_VERSION' ) ? (string) WC_VERSION : 'not active',
			'Dealer Locator'   => post_type_exists( DealerLocator::POST_TYPE ) ? 'active' : 'not active',
		);
		if ( post_type_exists( DealerLocator::POST_TYPE ) ) {
			$dealers             = DealerLocator::choices();
			$out['Dealer count'] = null === $dealers ? 'over ' . DealerLocator::MAX . ' or none' : (string) count( $dealers );
		}
		return $out;
	}

	/**
	 * The owner's choices and the limits after their filters; never an address.
	 *
	 * @return array<string,string>
	 */
	private static function settings(): array {
		$yes    = static fn( $on ): string => $on ? 'on' : 'off';
		$hidden = Settings::hidden_fields();
		$proxy  = (string) apply_filters( 'perfwarranty_trusted_proxy_header', '' );
		return array(
			'Receipt email'        => $yes( Settings::get( 'receipt' ) ),
			'Owner notice'         => $yes( Settings::get( 'owner_notice' ) ),
			'Hidden fields'        => array() === $hidden ? 'none' : implode( ', ', $hidden ),
			'Keep data'            => Settings::keep_data() ? 'yes' : 'no',
			'Row cap'              => (string) Table::cap(),
			'Visitor limit'        => (string) max( 1, (int) apply_filters( 'perfwarranty_rate_limit_visitor', 5 ) ),
			'Site limit'           => (string) Guard::site_limit(),
			'Trusted proxy header' => '' === $proxy ? 'none' : $proxy,
		);
	}

	/**
	 * The table, the counts and what was turned away.
	 *
	 * @return array<string,string>
	 */
	private static function data(): array {
		$problem = Table::check();
		$out     = array( 'Table' => $problem ?? 'OK' );
		if ( null === $problem ) {
			$counts = Repository::status_counts();
			$parts  = array();
			foreach ( $counts as $status => $n ) {
				$parts[] = $status . ' ' . $n;
			}
			$out['Rows']           = (string) array_sum( $counts );
			$out['Rows by status'] = array() === $parts ? 'none' : implode( ', ', $parts );
		}
		$turned                       = Guard::turned_away();
		$out['Turned away this hour'] = sprintf( 'spam trap %d, visitor limit %d, site limit %d, row cap %d', $turned['honeypot'], $turned['visitor'], $turned['site'], $turned['cap'] );
		return $out;
	}

	/**
	 * The last mail error and our scheduled events.
	 *
	 * @return array<string,string>
	 */
	private static function mail_and_cron(): array {
		$mail  = get_option( Receipt::ERROR_OPTION );
		$names = array();
		foreach ( (array) _get_cron_array() as $events ) {
			foreach ( array_keys( (array) $events ) as $hook ) {
				if ( 0 === strpos( (string) $hook, 'perfwarranty_' ) ) {
					$names[ $hook ] = $hook;
				}
			}
		}
		return array(
			'Last mail error'  => is_array( $mail )
				? sprintf( '%s at %s GMT: %s', (string) ( $mail['which'] ?? '' ), (string) ( $mail['time_gmt'] ?? '' ), Receipt::one_line( (string) ( $mail['error'] ?? '' ) ) )
				: 'none',
			'Scheduled events' => array() === $names ? 'none' : implode( ', ', $names ),
		);
	}

	/**
	 * Plugins, theme and the problems the status header shows.
	 *
	 * @return array<string,string>
	 */
	private static function site(): array {
		$plugins  = self::active_plugins();
		$theme    = wp_get_theme();
		$problems = array();
		foreach ( Header::checks() as $check ) {
			$problems[] = $check['cause'] . ' ' . $check['fix'];
		}
		return array(
			'Active plugins'    => array() === $plugins ? 'none' : implode( '; ', $plugins ),
			'Theme'             => $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ),
			'Problems detected' => array() === $problems ? 'none' : implode( ' | ', $problems ),
		);
	}

	/**
	 * This site's plugins, then on multisite the network-active ones it does not already list.
	 *
	 * @return string[]
	 */
	private static function active_plugins(): array {
		$local   = (array) get_option( 'active_plugins', array() );
		$plugins = array_map( static fn( $file ): string => self::plugin_label( (string) $file ), $local );
		if ( is_multisite() ) {
			$network = array_diff( array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ), $local );
			foreach ( $network as $file ) {
				$plugins[] = self::plugin_label( (string) $file ) . ' (network)';
			}
		}
		return $plugins;
	}

	/**
	 * "Name Version" from the plugin header, or the file name when the header cannot be read.
	 *
	 * @param string $file Plugin file, relative to the plugins directory.
	 */
	private static function plugin_label( string $file ): string {
		$path = WP_PLUGIN_DIR . '/' . $file;
		$data = is_readable( $path ) ? get_file_data( $path, self::PLUGIN_HEADERS ) : array();
		return ( $data['n'] ?? '' ) ? $data['n'] . ' ' . ( $data['v'] ?? '' ) : $file;
	}
}
