<?php
/**
 * Tools → Warranty Registrations: the page, its menu and the bulk delete (SPEC §9 component 11, §12 F5).
 *
 * @package Performant\WarrantyRegistration
 */

namespace Performant\WarrantyRegistration\Admin;

use Performant\WarrantyRegistration\Export\Csv;
use Performant\WarrantyRegistration\Lifecycle;
use Performant\WarrantyRegistration\Registration\Repository;
use Performant\WarrantyRegistration\Status\Header;
use Performant\WarrantyRegistration\Status\Insights;

/**
 * One submenu under Tools, for administrators. Nothing loads on any other screen.
 */
final class ListScreen {

	public const SLUG        = 'performant-warranty-registration';
	private const CAP        = 'manage_options';
	private const NONCE      = 'perfwarranty_bulk_delete';
	private const BULK_NONCE = 'bulk-registrations';

	/**
	 * Add the submenu and hook the page's load.
	 */
	public static function register_menu(): void {
		$hook = add_management_page(
			__( 'Warranty Registrations', 'performant-warranty-registration' ),
			__( 'Warranty Registrations', 'performant-warranty-registration' ),
			self::CAP,
			self::SLUG,
			array( self::class, 'render' )
		);
		if ( is_string( $hook ) ) {
			add_action( 'load-' . $hook, array( self::class, 'load' ) );
		}
	}

	/**
	 * The screen's address.
	 */
	public static function url(): string {
		return admin_url( 'tools.php?page=' . self::SLUG );
	}

	/**
	 * Runs before output: carries out a confirmed delete and goes back to the list.
	 */
	public static function load(): void {
		Lifecycle::maybe_upgrade();
		if ( ! self::is_post() || ! isset( $_POST['perfwarranty_confirm'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- only a presence check; delete_confirmed() verifies the nonce.
			return;
		}
		$deleted = self::delete_confirmed();
		wp_safe_redirect( add_query_arg( 'deleted', $deleted, self::url() ) );
		exit;
	}

	/**
	 * Delete the posted ids after checking the capability and the nonce.
	 *
	 * @return int Rows deleted.
	 */
	public static function delete_confirmed(): int {
		self::require_cap();
		check_admin_referer( self::NONCE );
		return Repository::delete( self::posted_ids() );
	}

	/**
	 * Draw the page: the confirmation when a delete was asked for, else the list.
	 */
	public static function render(): void {
		self::require_cap();
		echo '<div class="wrap"><h1 class="wp-heading-inline">' . esc_html__( 'Warranty Registrations', 'performant-warranty-registration' ) . '</h1><hr class="wp-header-end" />';

		if ( ! Header::render() ) {
			echo '</div>';
			return;
		}
		$registration = isset( $_GET['registration'] ) ? absint( $_GET['registration'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- opens a read-only view.
		if ( $registration > 0 ) {
			DetailScreen::render( $registration, isset( $_GET['delete'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only shows the confirmation; the delete action checks its nonce.
			echo '</div>';
			return;
		}
		Insights::render();
		$ids = self::requested_delete();
		if ( array() !== $ids ) {
			self::confirm( $ids );
		} else {
			self::list();
		}
		echo '</div>';
	}

	/**
	 * The ids of a bulk delete asked for but not yet confirmed.
	 *
	 * @return int[]
	 */
	private static function requested_delete(): array {
		if ( ! self::is_post() || isset( $_POST['perfwarranty_confirm'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is checked below, before any id is used.
			return array();
		}
		$action = isset( $_POST['action'] ) ? sanitize_key( wp_unslash( $_POST['action'] ) ) : '';
		if ( 'delete' !== $action && isset( $_POST['action2'] ) ) {
			$action = sanitize_key( wp_unslash( $_POST['action2'] ) );
		}
		if ( 'delete' !== $action ) {
			return array();
		}
		check_admin_referer( self::BULK_NONCE );
		return self::posted_ids();
	}

	/**
	 * The positive integer ids in the request.
	 *
	 * @return int[]
	 */
	private static function posted_ids(): array {
		$raw = isset( $_POST['ids'] ) && is_array( $_POST['ids'] ) ? wp_unslash( $_POST['ids'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every value is cast to int below; callers check the nonce.
		return array_values( array_filter( array_map( 'absint', $raw ) ) );
	}

	/**
	 * Whether this is a POST request.
	 */
	private static function is_post(): bool {
		return isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) );
	}

	/**
	 * Refuse anyone but an administrator, with WordPress's own 403.
	 */
	private static function require_cap(): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'performant-warranty-registration' ), '', array( 'response' => 403 ) );
		}
	}

	/**
	 * The "are you sure" step.
	 *
	 * @param int[] $ids Ids to delete.
	 */
	private static function confirm( array $ids ): void {
		echo '<form method="post" action="' . esc_url( self::url() ) . '">';
		wp_nonce_field( self::NONCE );
		foreach ( $ids as $id ) {
			echo '<input type="hidden" name="ids[]" value="' . (int) $id . '" />';
		}
		echo '<p>' . esc_html(
			sprintf(
				/* translators: %d: number of registrations. */
				_n( "Delete %d registration? This can't be undone.", "Delete %d registrations? This can't be undone.", count( $ids ), 'performant-warranty-registration' ),
				count( $ids )
			)
		) . '</p>';
		echo '<button type="submit" name="perfwarranty_confirm" value="delete" class="button button-primary">' . esc_html__( 'Delete', 'performant-warranty-registration' ) . '</button> ';
		echo '<a class="button" href="' . esc_url( self::url() ) . '">' . esc_html__( 'Cancel', 'performant-warranty-registration' ) . '</a>';
		echo '</form>';
	}

	/**
	 * The list with its views, search and bulk action.
	 */
	private static function list(): void {
		if ( isset( $_GET['deleted'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- shows a count only.
			$count = absint( $_GET['deleted'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="notice notice-success inline"><p>' . esc_html(
				sprintf(
					/* translators: %d: number of registrations. */
					_n( '%d registration deleted.', '%d registrations deleted.', $count, 'performant-warranty-registration' ),
					$count
				)
			) . '</p></div>';
		}
		SettingsPanel::render();
		TermsForm::render();
		$table = new ListTable();
		$table->prepare_items();
		$table->views();
		echo '<p><a class="button" href="' . esc_url( Csv::url( ListTable::current_status(), ListTable::current_search() ) ) . '">' . esc_html__( 'Export CSV', 'performant-warranty-registration' ) . '</a></p>';
		echo '<form method="get"><input type="hidden" name="page" value="' . esc_attr( self::SLUG ) . '" />';
		if ( '' !== ListTable::current_status() ) {
			echo '<input type="hidden" name="status" value="' . esc_attr( ListTable::current_status() ) . '" />';
		}
		$table->search_box( __( 'Search registrations', 'performant-warranty-registration' ), 'perfwarranty-search' );
		echo '</form><form method="post" action="' . esc_url( self::url() ) . '">';
		$table->display();
		echo '</form>';
		Diagnostics::render();
	}
}
