<?php
/**
 * One registration: every field, its duplicates, the status control and delete (SPEC §9 component 12, §12 F3, F5).
 *
 * @package Performant\WarrantyRegistration
 */

namespace Performant\WarrantyRegistration\Admin;

use Performant\WarrantyRegistration\Links\Orders;
use Performant\WarrantyRegistration\Registration\Repository;
use Performant\WarrantyRegistration\Registration\Validator;
use Performant\WarrantyRegistration\Warranty\Terms;

/**
 * Drawn inside our page by ListScreen when `registration` is in the query string. The two actions
 * run through admin-post.php, check the capability and a per-row nonce, and answer with a 303.
 */
final class DetailScreen {

	private const CAP = 'manage_options';

	/**
	 * Hook the two actions.
	 */
	public static function register(): void {
		add_action( 'admin_post_perfwarranty_set_status', array( self::class, 'handle_set_status' ) );
		add_action( 'admin_post_perfwarranty_delete', array( self::class, 'handle_delete' ) );
	}

	/**
	 * The address of one registration.
	 *
	 * @param int $id Row id.
	 */
	public static function url( int $id ): string {
		return add_query_arg( 'registration', $id, ListScreen::url() );
	}

	/**
	 * Draw the detail, the delete confirmation or the not-found text.
	 *
	 * @param int  $id      Row id.
	 * @param bool $confirm Show the delete confirmation instead of the detail.
	 */
	public static function render( int $id, bool $confirm = false ): void {
		$row = Repository::find( $id );
		if ( null === $row ) {
			echo '<p>' . esc_html__( "This registration doesn't exist or was deleted.", 'performant-warranty-registration' ) . '</p>';
			echo '<p><a href="' . esc_url( ListScreen::url() ) . '">' . esc_html__( 'Back to the list', 'performant-warranty-registration' ) . '</a></p>';
			return;
		}
		self::notice();
		if ( $confirm ) {
			self::confirm( $id );
			return;
		}
		echo '<p><a href="' . esc_url( ListScreen::url() ) . '">&larr; ' . esc_html__( 'Back to the list', 'performant-warranty-registration' ) . '</a></p>';
		self::fields( $row );
		if ( 'needs_review' === $row['status'] ) {
			self::duplicates( $id );
		}
		self::status_form( $row );
		echo '<p><a class="button" href="' . esc_url( Certificate::url( $id ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Print certificate', 'performant-warranty-registration' ) . '</a></p>';
		echo '<p><a class="button button-link-delete" href="' . esc_url( add_query_arg( 'delete', 1, self::url( $id ) ) ) . '">' . esc_html__( 'Delete', 'performant-warranty-registration' ) . '</a></p>';
	}

	/**
	 * Change the status (admin-post action).
	 */
	public static function handle_set_status(): void {
		$id = self::posted_id();
		self::require_cap();
		check_admin_referer( 'perfwarranty_status_' . $id );
		$status = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '';
		$notice = Repository::set_status( $id, $status ) ? 'status' : 'status_failed';
		self::redirect( add_query_arg( 'notice', $notice, self::url( $id ) ) );
	}

	/**
	 * Delete the row (admin-post action).
	 */
	public static function handle_delete(): void {
		$id = self::posted_id();
		self::require_cap();
		check_admin_referer( 'perfwarranty_delete_' . $id );
		$deleted = Repository::delete( array( $id ) );
		self::redirect( add_query_arg( 'deleted', $deleted, ListScreen::url() ) );
	}

	/**
	 * Send the browser on with a 303 and stop.
	 *
	 * @param string $url Where to.
	 */
	private static function redirect( string $url ): void {
		wp_safe_redirect( $url, 303 );
		exit;
	}

	/**
	 * The posted row id.
	 */
	private static function posted_id(): int {
		return isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the id names the nonce, which the caller checks next.
	}

	/**
	 * Refuse anyone but an administrator.
	 */
	private static function require_cap(): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'performant-warranty-registration' ), '', array( 'response' => 403 ) );
		}
	}

	/**
	 * "Status updated." or the refusal, after an action.
	 */
	private static function notice(): void {
		$notice = isset( $_GET['notice'] ) ? sanitize_key( wp_unslash( $_GET['notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- shows fixed text only.
		if ( 'status' === $notice ) {
			echo '<div class="notice notice-success inline"><p>' . esc_html__( 'Status updated.', 'performant-warranty-registration' ) . '</p></div>';
		} elseif ( 'status_failed' === $notice ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html__( "That status can't be set.", 'performant-warranty-registration' ) . '</p></div>';
		}
	}

	/**
	 * Every stored field, then the dates.
	 *
	 * @param array<string,mixed> $row Registration.
	 */
	private static function fields( array $row ): void {
		$items = array();
		foreach ( array( 'model', 'serial', 'purchase_date', 'dealer', 'name', 'email', 'phone', 'order_ref' ) as $field ) {
			$key             = 'dealer' === $field ? 'dealer_name' : $field;
			$items[ $field ] = array( Validator::label( $field ), (string) ( $row[ $key ] ?? '' ) );
		}
		if ( Terms::any() ) {
			$terms           = Terms::for_row( $row );
			$items['expiry'] = array(
				__( 'Warranty expires', 'performant-warranty-registration' ),
				null === $terms ? __( 'No warranty length set', 'performant-warranty-registration' ) : $terms['expiry'] . ' ' . Terms::label( $terms['state'] ),
			);
		}
		$items['status']     = array( __( 'Status', 'performant-warranty-registration' ), self::status_label( (string) $row['status'] ) );
		$items['status_gmt'] = array( __( 'Status changed', 'performant-warranty-registration' ), self::when( (string) $row['status_gmt'] ) );
		$items['created']    = array( __( 'Registered', 'performant-warranty-registration' ), self::when( (string) $row['created_gmt'] ) );
		$items['ack']        = array( __( 'Privacy box ticked', 'performant-warranty-registration' ), self::when( (string) $row['ack_gmt'] ) );

		// Looked up here, for the admin only; the visitor's request never reads an order (F6).
		$items['order_ref'][2] = Orders::edit_url( (string) ( $row['order_ref'] ?? '' ) );

		echo '<table class="widefat striped"><tbody>';
		foreach ( $items as $item ) {
			$value = '' === $item[1] ? '—' : $item[1];
			$url   = $item[2] ?? '';
			$cell  = '' === $url ? esc_html( $value ) : '<a href="' . esc_url( $url ) . '">' . esc_html( $value ) . '</a>';
			echo '<tr><th scope="row">' . esc_html( $item[0] ) . '</th><td>' . $cell . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
		}
		echo '</tbody></table>';
	}

	/**
	 * The other rows with the same serial and model.
	 *
	 * @param int $id Row id.
	 */
	private static function duplicates( int $id ): void {
		echo '<h2>' . esc_html__( 'Same serial as', 'performant-warranty-registration' ) . '</h2><ul>';
		foreach ( Repository::duplicates_of( $id ) as $other ) {
			echo '<li><a href="' . esc_url( self::url( (int) $other['id'] ) ) . '">' . esc_html( $other['model'] . ', ' . $other['name'] . ', ' . self::when( (string) $other['created_gmt'] ) ) . '</a></li>';
		}
		echo '</ul>';
	}

	/**
	 * The status select and its button.
	 *
	 * @param array<string,mixed> $row Registration.
	 */
	private static function status_form( array $row ): void {
		$id = (int) $row['id'];
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'perfwarranty_status_' . $id );
		echo '<input type="hidden" name="action" value="perfwarranty_set_status" /><input type="hidden" name="id" value="' . (int) $id . '" />';
		echo '<p><label for="perfwarranty-status">' . esc_html__( 'Status', 'performant-warranty-registration' ) . '</label> <select id="perfwarranty-status" name="status">';
		foreach ( Repository::statuses() as $status ) {
			echo '<option value="' . esc_attr( $status ) . '"' . selected( $row['status'], $status, false ) . '>' . esc_html( self::status_label( $status ) ) . '</option>';
		}
		echo '</select> <button type="submit" class="button">' . esc_html__( 'Update', 'performant-warranty-registration' ) . '</button></p></form>';
	}

	/**
	 * The "are you sure" step.
	 *
	 * @param int $id Row id.
	 */
	private static function confirm( int $id ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'perfwarranty_delete_' . $id );
		echo '<input type="hidden" name="action" value="perfwarranty_delete" /><input type="hidden" name="id" value="' . (int) $id . '" />';
		echo '<p>' . esc_html__( "Delete this registration? This can't be undone.", 'performant-warranty-registration' ) . '</p>';
		echo '<button type="submit" class="button button-primary">' . esc_html__( 'Delete', 'performant-warranty-registration' ) . '</button> ';
		echo '<a class="button" href="' . esc_url( self::url( $id ) ) . '">' . esc_html__( 'Cancel', 'performant-warranty-registration' ) . '</a></form>';
	}

	/**
	 * A status as a label; a status added by the filter shows as stored.
	 *
	 * @param string $status Status.
	 */
	public static function status_label( string $status ): string {
		$labels = array(
			'registered'   => __( 'Registered', 'performant-warranty-registration' ),
			'needs_review' => __( 'Needs review', 'performant-warranty-registration' ),
			'void'         => __( 'Void', 'performant-warranty-registration' ),
		);
		return $labels[ $status ] ?? $status;
	}

	/**
	 * A GMT time in the site's zone and formats.
	 *
	 * @param string $gmt Y-m-d H:i:s in UTC.
	 */
	public static function when( string $gmt ): string {
		$stamp = strtotime( $gmt . ' UTC' );
		return false === $stamp ? '' : (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $stamp );
	}
}
