<?php
/**
 * Carts list table.
 *
 * @package AiWooCartRecovery
 */

namespace AiWooCartRecovery\Admin;

use AiWooCartRecovery\CartManager;
use AiWooCartRecovery\Database;
use AiWooCartRecovery\RecoveryScheduler;
use AiWooCartRecovery\Support;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Filterable, searchable cart table with bulk delete.
 */
class CartsListTable extends \WP_List_Table {

	/**
	 * Active campaigns used to label the next recovery email.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $campaigns = array();

	/**
	 * Send time of each campaign, keyed by cart ID and campaign ID.
	 *
	 * @var array<int, array<int, int>>
	 */
	private array $sent_times = array();

	/**
	 * When true, status views use the values below instead of the request.
	 */
	private bool $views_overridden = false;

	/**
	 * Status filter used while building live view links.
	 */
	private string $views_status = '';

	/**
	 * Search used while building live view links.
	 */
	private string $views_search = '';

	/**
	 * Page size used while building live view links.
	 */
	private int $views_per_page = 25;

	/**
	 * Sort field used while building live view links.
	 */
	private string $views_orderby = 'id';

	/**
	 * Sort direction used while building live view links.
	 */
	private string $views_order = 'desc';

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'cart',
				'plural'   => 'carts',
				'ajax'     => false,
			)
		);
	}

	/**
	 * Columns.
	 *
	 * @return array<string, string>
	 */
	public function get_columns(): array {
		return array(
			'cb'        => '<input type="checkbox" />',
			'id'        => __( 'Cart', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
			'customer'  => __( 'Customer', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
			'email'     => __( 'Email', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
			'products'  => __( 'Products', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
			'total'     => __( 'Value', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
			'activity'  => __( 'Last activity', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
			'next'      => __( 'Next activity', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
			'abandoned' => __( 'Abandoned', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
			'status'    => __( 'Status', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
			'attempts'  => __( 'Attempts', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
		);
	}

	/**
	 * Sortable columns. The key is the column id and the value is the query field.
	 *
	 * @return array<string, array<int, string|bool>>
	 */
	protected function get_sortable_columns(): array {
		return array(
			'id'        => array( 'id', true ),
			'customer'  => array( 'customer_name', false ),
			'email'     => array( 'customer_email', false ),
			'total'     => array( 'cart_total', false ),
			'activity'  => array( 'last_activity_at', true ),
			'abandoned' => array( 'abandoned_at', true ),
			'status'    => array( 'cart_status', false ),
		);
	}

	/**
	 * Bulk actions.
	 *
	 * @return array<string, string>
	 */
	public function get_bulk_actions(): array {
		return array(
			'delete' => __( 'Delete', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
		);
	}

	/**
	 * Status filter links with counts.
	 *
	 * @return array<string, string>
	 */
	protected function get_views(): array {
		$counts = Database::status_counts();
		$total  = array_sum( $counts );
		if ( $this->views_overridden ) {
			$current = $this->views_status;
			$search  = $this->views_search;
		} else {
			$current = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$search  = isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
		$base = admin_url( 'admin.php?page=aiwc-carts' );
		if ( '' !== $search ) {
			$base = add_query_arg( 's', $search, $base );
		}
		$base = add_query_arg(
			array(
				'per_page' => $this->views_overridden ? $this->views_per_page : $this->per_page(),
				'orderby'  => $this->views_overridden ? $this->views_orderby : $this->orderby(),
				'order'    => $this->views_overridden ? $this->views_order : $this->order(),
			),
			$base
		);

		$views = array(
			'all' => $this->view_link( $base, '', __( 'All', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), $total, '' === $current ),
		);
		foreach ( Support::cart_statuses() as $status ) {
			$count = (int) ( $counts[ $status ] ?? 0 );
			if ( 0 === $count && $status !== $current ) {
				continue;
			}
			$views[ $status ] = $this->view_link(
				$base,
				$status,
				ucwords( str_replace( '_', ' ', $status ) ),
				$count,
				$current === $status
			);
		}
		return $views;
	}

	/**
	 * One filter link.
	 *
	 * @param string $base Base URL.
	 * @param string $status Status, or empty for all.
	 * @param string $label Label.
	 * @param int    $count Count.
	 * @param bool   $current Whether this filter is selected.
	 */
	private function view_link( string $base, string $status, string $label, int $count, bool $current ): string {
		$url  = '' === $status ? remove_query_arg( 'status', $base ) : add_query_arg( 'status', $status, $base );
		$data = '' === $status ? 'all' : $status;
		return '<a href="' . esc_url( $url ) . '" class="' . ( $current ? 'current' : '' ) . '" data-aiwc-status="' . esc_attr( $data ) . '">' . esc_html( $label ) . ' <span class="count">(' . esc_html( (string) $count ) . ')</span></a>';
	}

	/**
	 * Load the current page and apply a bulk delete.
	 */
	public function prepare_items(): void {
		$this->process_bulk_delete();

		$per_page     = $this->per_page();
		$current_page = $this->get_pagenum();
		$status       = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$search       = isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$orderby      = $this->orderby();
		$order        = $this->order();
		$result       = Database::query_carts(
			array(
				'status'   => $status,
				'search'   => $search,
				'paged'    => $current_page,
				'per_page' => $per_page,
				'orderby'  => $orderby,
				'order'    => $order,
			)
		);

		$this->items = $result['rows'];
		$cart_ids    = array();
		foreach ( $result['rows'] as $row ) {
			$cart_ids[] = (int) $row['id'];
		}
		$this->campaigns  = Database::get_active_campaigns();
		$this->sent_times = Database::sent_campaign_times_for_carts( $cart_ids );
		$this->set_pagination_args(
			array(
				'total_items' => $result['total'],
				'per_page'    => $per_page,
			)
		);
		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns() );
	}

	/**
	 * Delete the checked carts.
	 */
	private function process_bulk_delete(): void {
		$action = $this->current_action();
		if ( 'delete' !== $action ) {
			return;
		}
		if ( ! Support::can_manage() ) {
			return;
		}
		check_admin_referer( 'bulk-carts' );
		$ids = isset( $_REQUEST['cart'] ) ? array_map( 'absint', (array) wp_unslash( $_REQUEST['cart'] ) ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$ids = array_filter( $ids );
		foreach ( $ids as $id ) {
			RecoveryScheduler::cancel_cart( $id );
			Database::delete_cart( $id );
		}
		if ( ! empty( $ids ) ) {
			Admin::flash(
				'success',
				sprintf(
					/* translators: %d: number of carts */
					_n( '%d cart deleted.', '%d carts deleted.', count( $ids ), 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
					count( $ids )
				)
			);
			wp_safe_redirect( admin_url( 'admin.php?page=aiwc-carts' ) );
			exit;
		}
	}

	/**
	 * Checkbox column.
	 *
	 * @param array<string, mixed> $item Row.
	 */
	public function column_cb( $item ): string {
		return sprintf( '<input type="checkbox" name="cart[]" value="%d" />', (int) $item['id'] );
	}

	/**
	 * Default column.
	 *
	 * @param array<string, mixed> $item Row.
	 * @param string               $column Column.
	 */
	public function column_default( $item, $column_name ): string {
		if ( 'customer' === $column_name ) {
			$name = trim( (string) $item['customer_name'] );
			$label = '' !== $name ? $name : __( 'Guest', 'salebridge-abandoned-cart-recovery-for-woocommerce' );
			$url   = admin_url( 'admin.php?page=aiwc-carts&cart_id=' . (int) $item['id'] );
			return '<a class="aiwc-customer-link" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
		}
		if ( 'email' === $column_name ) {
			return '' !== (string) $item['customer_email'] ? esc_html( (string) $item['customer_email'] ) : '—';
		}
		if ( 'total' === $column_name ) {
			return self::total_html( $item );
		}
		if ( 'activity' === $column_name ) {
			return esc_html( Support::format_gmt( (string) $item['last_activity_at'] ) );
		}
		if ( 'next' === $column_name ) {
			$sent_at = $this->sent_times[ (int) $item['id'] ] ?? array();
			return self::next_html( $item, array_keys( $sent_at ), $this->campaigns, $sent_at );
		}
		if ( 'abandoned' === $column_name ) {
			return esc_html( Support::format_gmt( (string) $item['abandoned_at'] ) );
		}
		if ( 'status' === $column_name ) {
			return self::status_html( (string) $item['cart_status'] );
		}
		if ( 'products' === $column_name ) {
			return self::products_html( $item );
		}
		if ( 'attempts' === $column_name ) {
			return esc_html( (string) count( Database::recovery_logs_for_cart( (int) $item['id'] ) ) );
		}
		return '';
	}

	/**
	 * Product names in the cart.
	 *
	 * @param array<string, mixed> $item Cart row.
	 */
	public static function products_html( array $item ): string {
		$names = array();
		foreach ( CartManager::contents( $item )['items'] as $product ) {
			$names[] = (string) ( $product['name'] ?? '' );
		}
		$text = implode( ', ', array_filter( $names ) );
		return '' !== $text ? esc_html( $text ) : '—';
	}

	/**
	 * Cart value. A recovered coupon order shows the original price struck through.
	 *
	 * @param array<string, mixed> $item Cart row.
	 */
	public static function total_html( array $item ): string {
		$order_id = (int) ( $item['recovery_order_id'] ?? 0 );
		if ( $order_id > 0 && function_exists( 'wc_get_order' ) ) {
			$order = wc_get_order( $order_id );
			if ( $order instanceof \WC_Order ) {
				$prices = Support::coupon_price_html( $order );
				if ( '' !== $prices ) {
					return $prices;
				}
			}
		}
		return Support::price( $item['cart_total'], (string) $item['currency'] );
	}

	/**
	 * Status pill used by the list and by the live timer update.
	 *
	 * @param string $status Cart status.
	 */
	public static function status_html( string $status ): string {
		$label = ucwords( str_replace( '_', ' ', $status ) );
		return '<span class="aiwc-status aiwc-status-' . esc_attr( $status ) . '">' . esc_html( $label ) . '</span>';
	}

	/**
	 * Live countdown to the next abandonment check or recovery email.
	 *
	 * @param array<string, mixed>             $item Row.
	 * @param int[]                            $sent_campaign_ids Campaigns already sent.
	 * @param array<int, array<string, mixed>> $campaigns Active campaigns.
	 * @param array<int, int>                  $sent_at Campaign ID to UTC unix send time.
	 */
	public static function next_html( array $item, array $sent_campaign_ids, array $campaigns, array $sent_at = array() ): string {
		$next = RecoveryScheduler::next_activity( $item, $sent_campaign_ids, $campaigns, $sent_at );
		if ( ! $next ) {
			return '—';
		}

		if ( (int) $next['at'] < 1 ) {
			return '<div class="aiwc-next"><span class="aiwc-next-label">' . esc_html( (string) $next['label'] ) . '</span></div>';
		}

		$remaining = max( 0, (int) $next['at'] - time() );
		$class     = 'aiwc-next' . ( 0 === $remaining ? ' is-due' : '' );
		return '<div class="' . esc_attr( $class ) . '" data-cart="' . esc_attr( (string) (int) $item['id'] ) . '" data-at="' . esc_attr( (string) $next['at'] ) . '">'
			. '<span class="aiwc-next-label">' . esc_html( (string) $next['label'] ) . '</span>'
			. '<time class="aiwc-countdown">' . esc_html( self::countdown_text( $remaining ) ) . '</time>'
			. '</div>';
	}

	/**
	 * Hours can pass 24 so a 48 hour delay still reads as 48:00:00.
	 *
	 * @param int $seconds Seconds remaining.
	 */
	private static function countdown_text( int $seconds ): string {
		$hours   = intdiv( $seconds, HOUR_IN_SECONDS );
		$minutes = intdiv( $seconds % HOUR_IN_SECONDS, MINUTE_IN_SECONDS );
		$secs    = $seconds % MINUTE_IN_SECONDS;
		return sprintf( '%02d:%02d:%02d', $hours, $minutes, $secs );
	}

	/**
	 * Give the live list the campaign data it needs before rendering a new row.
	 *
	 * @param array<int, array<string, mixed>> $campaigns Active campaigns.
	 * @param array<int, array<int, int>>      $sent_times Cart ID to campaign send times.
	 */
	public function set_campaign_context( array $campaigns, array $sent_times ): void {
		$this->campaigns  = $campaigns;
		$this->sent_times = $sent_times;
	}

	/**
	 * One table row, including the checkbox and the countdown.
	 *
	 * @param array<string, mixed> $item Cart row.
	 */
	public function markup_row( array $item ): string {
		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns(), 'id' );
		ob_start();
		$this->single_row( $item );
		return (string) ob_get_clean();
	}

	/**
	 * Status tabs for the open list, using the filter the admin is already viewing.
	 *
	 * @param string $status Current status filter.
	 * @param string $search Current search.
	 * @param int    $per_page Current page size.
	 * @param string $orderby Current sort field.
	 * @param string $order Current sort direction.
	 */
	public function live_views_html( string $status, string $search, int $per_page = 25, string $orderby = 'id', string $order = 'desc' ): string {
		$this->views_overridden = true;
		$this->views_status     = sanitize_key( $status );
		$this->views_search     = sanitize_text_field( $search );
		$this->views_per_page   = in_array( $per_page, self::page_sizes(), true ) ? $per_page : 25;
		$this->views_orderby    = sanitize_key( $orderby );
		$this->views_order      = 'asc' === $order ? 'asc' : 'desc';
		$views                  = $this->get_views();
		$this->views_overridden = false;

		if ( empty( $views ) ) {
			return '';
		}

		$parts = array();
		foreach ( $views as $class => $view ) {
			$parts[] = "\t<li class='" . esc_attr( (string) $class ) . "'>" . $view;
		}

		return "<ul class='subsubsub'>\n" . implode( " |</li>\n", $parts ) . "</li>\n</ul>";
	}

	/**
	 * Row markup. The cart id lets the open list recognise a row it already shows.
	 *
	 * @param array<string, mixed> $item Cart row.
	 */
	public function single_row( $item ) {
		echo '<tr data-cart-id="' . esc_attr( (string) (int) ( $item['id'] ?? 0 ) ) . '">';
		$this->single_row_columns( $item );
		echo '</tr>';
	}

	/**
	 * Cart link and row actions.
	 *
	 * @param array<string, mixed> $item Row.
	 */
	public function column_id( $item ): string {
		$url     = admin_url( 'admin.php?page=aiwc-carts&cart_id=' . (int) $item['id'] );
		$delete  = wp_nonce_url( admin_url( 'admin-post.php?action=aiwc_delete_cart&cart_id=' . (int) $item['id'] ), 'aiwc_delete_cart_' . (int) $item['id'] );
		$actions = array(
			'view'   => '<a href="' . esc_url( $url ) . '">' . esc_html__( 'View', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</a>',
			'delete' => '<a href="' . esc_url( $delete ) . '" class="aiwc-delete-row">' . esc_html__( 'Delete', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</a>',
		);
		return '<a href="' . esc_url( $url ) . '"><strong>#' . esc_html( (string) $item['id'] ) . '</strong></a>' . $this->row_actions( $actions );
	}

	/**
	 * Empty list message.
	 */
	public function no_items(): void {
		esc_html_e( 'No carts match this view.', 'salebridge-abandoned-cart-recovery-for-woocommerce' );
	}

	/**
	 * Allowed page sizes for the list.
	 *
	 * @return int[]
	 */
	public static function page_sizes(): array {
		return array( 5, 25, 100 );
	}

	/**
	 * Rows requested for this list. Unknown values fall back to 25.
	 */
	public function per_page(): int {
		$requested = isset( $_GET['per_page'] ) ? absint( wp_unslash( $_GET['per_page'] ) ) : 25; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return in_array( $requested, self::page_sizes(), true ) ? $requested : 25;
	}

	/**
	 * Current sort field.
	 */
	private function orderby(): string {
		$orderby = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : 'id'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$allowed = array( 'id', 'customer_name', 'customer_email', 'cart_total', 'last_activity_at', 'abandoned_at', 'cart_status' );
		return in_array( $orderby, $allowed, true ) ? $orderby : 'id';
	}

	/**
	 * Current sort direction.
	 */
	private function order(): string {
		$order = isset( $_GET['order'] ) ? sanitize_key( wp_unslash( $_GET['order'] ) ) : 'desc'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return 'asc' === $order ? 'asc' : 'desc';
	}

	/**
	 * Bulk tools above the table. Page controls only below it.
	 *
	 * @param string $which top or bottom.
	 */
	protected function display_tablenav( $which ): void {
		if ( 'top' === $which ) {
			wp_nonce_field( 'bulk-' . $this->_args['plural'] );
		}
		echo '<div class="tablenav ' . esc_attr( $which ) . ' aiwc-list-nav">';
		if ( 'top' === $which ) {
			echo '<div class="alignleft actions bulkactions">';
			$this->bulk_actions( $which );
			echo '</div>';
			$this->extra_tablenav( $which );
		}
		$this->pagination( $which );
		echo '<br class="clear" /></div>';
	}

	/**
	 * Table with sortable headings only at the top.
	 */
	public function display() {
		$singular = $this->_args['singular'];
		$this->display_tablenav( 'top' );
		if ( isset( $this->screen ) ) {
			$this->screen->render_screen_reader_content( 'heading_list' );
		}
		echo '<table class="wp-list-table ' . esc_attr( implode( ' ', $this->get_table_classes() ) ) . '">';
		$this->print_table_description();
		echo '<thead><tr>';
		$this->print_column_headers();
		echo '</tr></thead>';
		echo '<tbody id="the-list"';
		if ( $singular ) {
			echo ' data-wp-lists="list:' . esc_attr( $singular ) . '"';
		}
		echo '>';
		$this->display_rows_or_placeholder();
		echo '</tbody></table>';
		$this->display_tablenav( 'bottom' );
	}

	/**
	 * Data-table pager: range, page size, and page numbers.
	 *
	 * @param string $which top or bottom.
	 */
	protected function pagination( $which ): void {
		$total   = (int) ( $this->_pagination_args['total_items'] ?? 0 );
		$per     = $this->per_page();
		$pages   = max( 1, (int) ceil( $total / max( 1, $per ) ) );
		$current = min( $pages, max( 1, $this->get_pagenum() ) );
		$from    = $total > 0 ? ( ( $current - 1 ) * $per ) + 1 : 0;
		$to      = $total > 0 ? min( $total, $current * $per ) : 0;

		if ( 'top' === $which ) {
			echo '<div class="aiwc-pager-tools">';
			echo '<span class="displaying-num aiwc-pager-summary">';
			if ( $total < 1 ) {
				esc_html_e( 'Showing 0 carts', 'salebridge-abandoned-cart-recovery-for-woocommerce' );
			} else {
				echo esc_html(
					sprintf(
						/* translators: 1: first row, 2: last row, 3: total rows */
						__( 'Showing %1$s to %2$s of %3$s carts', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
						number_format_i18n( $from ),
						number_format_i18n( $to ),
						number_format_i18n( $total )
					)
				);
			}
			echo '</span>';
			echo '<label class="aiwc-length">' . esc_html__( 'Show', 'salebridge-abandoned-cart-recovery-for-woocommerce' );
			echo ' <select class="aiwc-per-page" aria-label="' . esc_attr__( 'Rows per page', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '">';
			foreach ( self::page_sizes() as $size ) {
				echo '<option value="' . esc_attr( (string) $size ) . '" ' . selected( $per, $size, false ) . '>' . esc_html( (string) $size ) . '</option>';
			}
			echo '</select> ' . esc_html__( 'rows', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</label>';
			echo '</div>';
			return;
		}

		echo '<div class="aiwc-pager tablenav-pages">';
		echo '<nav class="aiwc-pages" aria-label="' . esc_attr__( 'Cart pages', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '">';
		$this->page_control( '«', 1, $current <= 1, __( 'First page', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) );
		$this->page_control( '‹', max( 1, $current - 1 ), $current <= 1, __( 'Previous page', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) );
		$end   = min( $pages, max( $current + 2, 5 ) );
		$start = max( 1, $end - 4 );
		$end   = min( $pages, $start + 4 );
		for ( $page = $start; $page <= $end; $page++ ) {
			$this->page_control( (string) $page, $page, false, '', $page === $current );
		}
		$this->page_control( '›', min( $pages, $current + 1 ), $current >= $pages, __( 'Next page', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) );
		$this->page_control( '»', $pages, $current >= $pages, __( 'Last page', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) );
		echo '</nav></div>';
	}

	/**
	 * One page button.
	 *
	 * @param string $label Visible label.
	 * @param int    $page Target page.
	 * @param bool   $disabled Whether the control is inactive.
	 * @param string $name Accessible name for arrow controls.
	 * @param bool   $current Whether this is the open page.
	 */
	private function page_control( string $label, int $page, bool $disabled, string $name = '', bool $current = false ): void {
		$class = 'aiwc-page' . ( $current ? ' is-current' : '' ) . ( $disabled ? ' is-disabled' : '' );
		if ( $disabled ) {
			echo '<span class="' . esc_attr( $class ) . '"' . ( '' !== $name ? ' aria-hidden="true"' : '' ) . '>' . esc_html( $label ) . '</span>';
			return;
		}
		echo '<a class="' . esc_attr( $class ) . '" data-page="' . esc_attr( (string) $page ) . '" href="' . esc_url( $this->page_url( $page ) ) . '"';
		if ( $current ) {
			echo ' aria-current="page"';
		}
		if ( '' !== $name ) {
			echo ' aria-label="' . esc_attr( $name ) . '"';
		}
		echo '>' . esc_html( $label ) . '</a>';
	}

	/**
	 * Rows, column headings, and pager for an Ajax refresh of the open list.
	 *
	 * @return array{rows: string, head: string, tools: string, pager: string, views: string, total: int}
	 */
	public function ajax_markup(): array {
		ob_start();
		$this->display_rows_or_placeholder();
		$rows = (string) ob_get_clean();

		$target = wp_parse_url( $this->page_url( max( 1, $this->get_pagenum() ) ) );
		if ( is_array( $target ) && ! empty( $target['path'] ) ) {
			$_SERVER['REQUEST_URI'] = $target['path'] . ( isset( $target['query'] ) ? '?' . $target['query'] : '' );
		}
		ob_start();
		$this->print_column_headers();
		$head = (string) ob_get_clean();

		ob_start();
		$this->pagination( 'top' );
		$tools = (string) ob_get_clean();
		ob_start();
		$this->pagination( 'bottom' );
		$pager = (string) ob_get_clean();

		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$search = isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		return array(
			'rows'  => $rows,
			'head'  => $head,
			'tools' => $tools,
			'pager' => $pager,
			'views' => $this->live_views_html( $status, $search, $this->per_page(), $this->orderby(), $this->order() ),
			'total' => (int) ( $this->_pagination_args['total_items'] ?? 0 ),
		);
	}

	/**
	 * List URL for a page, keeping the current filter, search, and sort.
	 *
	 * @param int $page Page number.
	 */
	private function page_url( int $page ): string {
		$args = array(
			'page'     => 'aiwc-carts',
			'per_page' => $this->per_page(),
			'orderby'  => $this->orderby(),
			'order'    => $this->order(),
			'paged'    => max( 1, $page ),
		);
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$search = isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' !== $status ) {
			$args['status'] = $status;
		}
		if ( '' !== $search ) {
			$args['s'] = $search;
		}
		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}

	/**
	 * Clear-list control beside the bulk actions.
	 *
	 * @param string $which top or bottom.
	 */
	protected function extra_tablenav( $which ): void {
		if ( 'top' !== $which ) {
			return;
		}
		$url = wp_nonce_url( admin_url( 'admin-post.php?action=aiwc_clear_carts' ), 'aiwc_clear_carts' );
		echo '<div class="alignleft actions aiwc-clear-action">';
		echo '<a class="button aiwc-clear-list" href="' . esc_url( $url ) . '">' . esc_html__( 'Clear list', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</a>';
		echo '</div>';
	}
}
