<?php
/**
 * The registrations list table (SPEC §9 component 11, CORE C3).
 *
 * @package Performant\WarrantyRegistration
 */

namespace Performant\WarrantyRegistration\Admin;

use Performant\WarrantyRegistration\Links\Orders;
use Performant\WarrantyRegistration\Registration\Repository;
use Performant\WarrantyRegistration\Warranty\Terms;
use WP_List_Table;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Columns, paging, status views and the bulk action. Every value is escaped on output.
 */
final class ListTable extends WP_List_Table {

	public const PER_PAGE = 25;

	/**
	 * The duplicate ids per row, filled for the page being shown.
	 *
	 * @var array<int,int[]>
	 */
	private array $duplicates = array();

	/**
	 * The order numbers on the page that match a WooCommerce order.
	 *
	 * @var int[]
	 */
	private array $linked_orders = array();

	/**
	 * Set the table's names.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'registration',
				'plural'   => 'registrations',
				'ajax'     => false,
			)
		);
	}

	/**
	 * The status in the request, when it is one we know.
	 */
	public static function current_status(): string {
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a read-only filter.
		return in_array( $status, Repository::statuses(), true ) ? $status : '';
	}

	/**
	 * The search term in the request.
	 */
	public static function current_search(): string {
		return isset( $_GET['s'] ) ? trim( sanitize_text_field( wp_unslash( $_GET['s'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a read-only filter.
	}

	/**
	 * The column headings.
	 *
	 * @return array<string,string>
	 */
	public function get_columns(): array {
		$columns = array(
			'cb'            => '<input type="checkbox" />',
			'model'         => __( 'Model', 'performant-warranty-registration' ),
			'serial'        => __( 'Serial', 'performant-warranty-registration' ),
			'name'          => __( 'Name', 'performant-warranty-registration' ),
			'email'         => __( 'Email', 'performant-warranty-registration' ),
			'dealer_name'   => __( 'Dealer', 'performant-warranty-registration' ),
			'purchase_date' => __( 'Purchase date', 'performant-warranty-registration' ),
			'status'        => __( 'Status', 'performant-warranty-registration' ),
			'created_gmt'   => __( 'Registered', 'performant-warranty-registration' ),
		);
		if ( Terms::any() ) {
			$at      = array_search( 'purchase_date', array_keys( $columns ), true ) + 1;
			$columns = array_slice( $columns, 0, $at, true )
				+ array( 'expiry' => __( 'Warranty expires', 'performant-warranty-registration' ) )
				+ array_slice( $columns, $at, null, true );
		}
		return $columns;
	}

	/**
	 * Only the registration date sorts: it is the indexed id (SPEC §10).
	 *
	 * @return array<string,array<int,mixed>>
	 */
	protected function get_sortable_columns(): array {
		return array( 'created_gmt' => array( 'created_gmt', true ) );
	}

	/**
	 * The one bulk action.
	 *
	 * @return array<string,string>
	 */
	protected function get_bulk_actions(): array {
		return array( 'delete' => __( 'Delete', 'performant-warranty-registration' ) );
	}

	/**
	 * The status views with their counts.
	 *
	 * @return array<string,string>
	 */
	protected function get_views(): array {
		$counts  = Repository::status_counts();
		$current = self::current_status();
		$labels  = array(
			''             => __( 'All', 'performant-warranty-registration' ),
			'registered'   => __( 'Registered', 'performant-warranty-registration' ),
			'needs_review' => __( 'Needs review', 'performant-warranty-registration' ),
			'void'         => __( 'Void', 'performant-warranty-registration' ),
		);
		$views   = array();
		foreach ( $labels as $status => $label ) {
			$total = '' === $status ? array_sum( $counts ) : ( $counts[ $status ] ?? 0 );
			$url   = '' === $status ? ListScreen::url() : add_query_arg( 'status', $status, ListScreen::url() );
			$key   = '' === $status ? 'all' : $status;

			$views[ $key ] = sprintf(
				'<a href="%s"%s>%s <span class="count">(%d)</span></a>',
				esc_url( $url ),
				$status === $current ? ' class="current" aria-current="page"' : '',
				esc_html( $label ),
				$total
			);
		}
		return $views;
	}

	/**
	 * Load the page of rows and the paging.
	 */
	public function prepare_items(): void {
		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns() );

		$status = self::current_status();
		$search = self::current_search();
		$order  = isset( $_GET['order'] ) && 'asc' === sanitize_key( wp_unslash( $_GET['order'] ) ) ? 'asc' : 'desc'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a read-only sort.
		$page   = $this->get_pagenum();

		if ( '' === $search ) {
			$counts = Repository::status_counts();
			$total  = '' === $status ? array_sum( $counts ) : ( $counts[ $status ] ?? 0 );
		} else {
			$total = Repository::count_matching(
				array(
					'status' => $status,
					'search' => $search,
				)
			);
		}

		$this->items = Repository::search(
			array(
				'status'   => $status,
				'search'   => $search,
				'order'    => $order,
				'per_page' => self::PER_PAGE,
				'page'     => $page,
			)
		);

		$this->linked_orders = Orders::existing(
			array_map( static fn( array $row ): string => (string) ( $row['order_ref'] ?? '' ), $this->items )
		);

		$review = array_filter(
			$this->items,
			static fn( array $row ): bool => 'needs_review' === $row['status']
		);
		if ( array() !== $review ) {
			$this->duplicates = Repository::duplicate_map( $review );
		}

		$this->set_pagination_args(
			array(
				'total_items' => $total,
				'per_page'    => self::PER_PAGE,
			)
		);
	}

	/**
	 * The empty states.
	 */
	public function no_items(): void {
		if ( '' !== self::current_search() ) {
			esc_html_e( 'No registrations match your search.', 'performant-warranty-registration' );
			return;
		}
		echo '<strong>' . esc_html__( 'No registrations yet.', 'performant-warranty-registration' ) . '</strong> ';
		echo wp_kses(
			__( 'Add the Warranty registration block, or the shortcode <code>[performant_warranty_form]</code>, to a page.', 'performant-warranty-registration' ),
			array( 'code' => array() )
		);
	}

	/**
	 * The checkbox.
	 *
	 * @param array<string,mixed> $item Row.
	 */
	protected function column_cb( $item ): string {
		return '<input type="checkbox" name="ids[]" value="' . (int) $item['id'] . '" />';
	}

	/**
	 * The model, linking to the detail screen.
	 *
	 * @param array<string,mixed> $item Row.
	 */
	protected function column_model( $item ): string {
		return '<strong><a href="' . esc_url( add_query_arg( 'registration', (int) $item['id'], ListScreen::url() ) ) . '">' . esc_html( (string) $item['model'] ) . '</a></strong>';
	}

	/**
	 * The serial and, for a row needing review, the rows it matches.
	 *
	 * @param array<string,mixed> $item Row.
	 */
	protected function column_serial( $item ): string {
		$html = esc_html( (string) $item['serial'] );
		foreach ( $this->duplicates[ $item['id'] ] ?? array() as $other ) {
			/* translators: %d: id of the other registration. */
			$html .= '<br /><small>' . esc_html( sprintf( __( 'Same serial as #%d', 'performant-warranty-registration' ), $other ) ) . '</small>';
		}
		return $html;
	}

	/**
	 * The dealer and, when its order number names a WooCommerce order, "Order found".
	 *
	 * @param array<string,mixed> $item Row.
	 */
	protected function column_dealer_name( $item ): string {
		$html = esc_html( (string) ( $item['dealer_name'] ?? '' ) );
		if ( in_array( Orders::number( (string) ( $item['order_ref'] ?? '' ) ), $this->linked_orders, true ) ) {
			$html .= '<br /><small>' . esc_html__( 'Order found', 'performant-warranty-registration' ) . '</small>';
		}
		return $html;
	}

	/**
	 * The status as a label.
	 *
	 * @param array<string,mixed> $item Row.
	 */
	protected function column_status( $item ): string {
		$labels = array(
			'registered'   => __( 'Registered', 'performant-warranty-registration' ),
			'needs_review' => __( 'Needs review', 'performant-warranty-registration' ),
			'void'         => __( 'Void', 'performant-warranty-registration' ),
		);
		return esc_html( $labels[ $item['status'] ] ?? (string) $item['status'] );
	}

	/**
	 * The expiry date and its state; a dash when no length applies. Worked out here, not stored.
	 *
	 * @param array<string,mixed> $item Row.
	 */
	protected function column_expiry( $item ): string {
		$terms = Terms::for_row( $item );
		if ( null === $terms ) {
			return '—';
		}
		return esc_html( $terms['expiry'] . ' ' . Terms::label( $terms['state'] ) );
	}

	/**
	 * The registration time in the site's zone and formats.
	 *
	 * @param array<string,mixed> $item Row.
	 */
	protected function column_created_gmt( $item ): string {
		$stamp = strtotime( $item['created_gmt'] . ' UTC' );
		$text  = false === $stamp ? '' : (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $stamp );
		return esc_html( $text );
	}

	/**
	 * Every other column is plain text.
	 *
	 * @param array<string,mixed> $item        Row.
	 * @param string              $column_name Column.
	 */
	protected function column_default( $item, $column_name ): string {
		return esc_html( (string) ( $item[ $column_name ] ?? '' ) );
	}
}
