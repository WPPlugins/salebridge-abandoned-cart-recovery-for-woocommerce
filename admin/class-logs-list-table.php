<?php
/**
 * Log list table.
 *
 * @package AiWooCartRecovery
 */

namespace AiWooCartRecovery\Admin;

use AiWooCartRecovery\Database;
use AiWooCartRecovery\Support;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Searchable, sortable log table.
 */
class LogsListTable extends \WP_List_Table {

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'log',
				'plural'   => 'logs',
				'ajax'     => false,
			)
		);
	}

	/**
	 * Page sizes shared with the abandoned-carts list.
	 *
	 * @return int[]
	 */
	public static function page_sizes(): array {
		return array( 5, 25, 100 );
	}

	/**
	 * Table classes. WordPress "fixed" layout squeezes these columns.
	 *
	 * @return string[]
	 */
	protected function get_table_classes(): array {
		return array( 'widefat', 'striped', 'aiwc-logs-table', $this->_args['plural'] );
	}

	/**
	 * Columns.
	 *
	 * @return array<string, string>
	 */
	public function get_columns(): array {
		return array(
			'created_at' => __( 'Time', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
			'level'      => __( 'Level', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
			'component'  => __( 'Component', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
			'error_type' => __( 'Type', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
			'record_id'  => __( 'Record', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
			'message'    => __( 'Message', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
		);
	}

	/**
	 * Sortable columns.
	 *
	 * @return array<string, array<int, string|bool>>
	 */
	protected function get_sortable_columns(): array {
		return array(
			'created_at' => array( 'created_at', true ),
			'level'      => array( 'level', false ),
			'component'  => array( 'component', false ),
			'error_type' => array( 'error_type', false ),
			'record_id'  => array( 'record_id', false ),
			'message'    => array( 'message', false ),
		);
	}

	/**
	 * Load the current page.
	 */
	public function prepare_items(): void {
		$per_page = $this->per_page();
		$result   = Database::query_logs(
			array(
				'level'     => isset( $_GET['level'] ) ? sanitize_key( wp_unslash( $_GET['level'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				'component' => isset( $_GET['component'] ) ? sanitize_key( wp_unslash( $_GET['component'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				'search'    => isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				'orderby'   => $this->orderby(),
				'order'     => $this->order(),
				'paged'     => $this->get_pagenum(),
				'per_page'  => $per_page,
			)
		);
		$this->items = $result['rows'];
		$this->set_pagination_args(
			array(
				'total_items' => $result['total'],
				'per_page'    => $per_page,
			)
		);
		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns() );
	}

	/**
	 * Column output.
	 *
	 * @param array<string, mixed> $item Row.
	 * @param string               $column Column.
	 */
	public function column_default( $item, $column_name ): string {
		if ( 'created_at' === $column_name ) {
			return $this->time_html( (string) ( $item['created_at'] ?? '' ) );
		}
		if ( 'level' === $column_name ) {
			$level = sanitize_key( (string) ( $item['level'] ?? 'info' ) );
			if ( ! in_array( $level, array( 'info', 'warning', 'error' ), true ) ) {
				$level = 'info';
			}
			return '<span class="aiwc-log-level aiwc-log-' . esc_attr( $level ) . '">' . esc_html( $level ) . '</span>';
		}
		if ( 'component' === $column_name || 'error_type' === $column_name ) {
			$text = trim( (string) ( $item[ $column_name ] ?? '' ) );
			return '' !== $text ? '<span class="aiwc-log-tag">' . esc_html( $text ) . '</span>' : '—';
		}
		if ( 'record_id' === $column_name ) {
			$id = (int) ( $item['record_id'] ?? 0 );
			return $id > 0 ? '<span class="aiwc-log-record">' . esc_html( (string) $id ) . '</span>' : '—';
		}
		if ( 'message' === $column_name ) {
			$text = trim( (string) ( $item['message'] ?? '' ) );
			return '' !== $text ? '<span class="aiwc-log-message">' . esc_html( $text ) . '</span>' : '—';
		}
		if ( isset( $item[ $column_name ] ) && '' !== (string) $item[ $column_name ] ) {
			return esc_html( (string) $item[ $column_name ] );
		}
		return '—';
	}

	/**
	 * Date on the first line, time on the second.
	 *
	 * @param string $gmt Stored GMT datetime.
	 */
	private function time_html( string $gmt ): string {
		$timestamp = strtotime( $gmt . ' UTC' );
		if ( '' === $gmt || '0000-00-00 00:00:00' === $gmt || false === $timestamp ) {
			return '—';
		}
		$date = wp_date( (string) get_option( 'date_format' ), $timestamp );
		$time = wp_date( (string) get_option( 'time_format' ), $timestamp );
		return '<span class="aiwc-log-time"><strong>' . esc_html( $date ) . '</strong><span>' . esc_html( $time ) . '</span></span>';
	}

	/**
	 * Empty state.
	 */
	public function no_items(): void {
		esc_html_e( 'No logs found.', 'salebridge-abandoned-cart-recovery-for-woocommerce' );
	}

	/**
	 * Rows per page.
	 */
	private function per_page(): int {
		$per = isset( $_GET['per_page'] ) ? absint( wp_unslash( $_GET['per_page'] ) ) : 25; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return in_array( $per, self::page_sizes(), true ) ? $per : 25;
	}

	/**
	 * Current sort column.
	 */
	private function orderby(): string {
		$orderby = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : 'created_at'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$allowed = array( 'id', 'created_at', 'level', 'component', 'error_type', 'record_id', 'message' );
		return in_array( $orderby, $allowed, true ) ? $orderby : 'created_at';
	}

	/**
	 * Current sort direction.
	 */
	private function order(): string {
		$order = isset( $_GET['order'] ) ? sanitize_key( wp_unslash( $_GET['order'] ) ) : 'desc'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return 'asc' === $order ? 'asc' : 'desc';
	}

	/**
	 * Summary above the table. Page numbers below it.
	 *
	 * @param string $which top or bottom.
	 */
	protected function display_tablenav( $which ): void {
		echo '<div class="aiwc-list-nav aiwc-list-nav-' . esc_attr( $which ) . '">';
		$this->pagination( $which );
		echo '</div>';
	}

	/**
	 * Sortable headings only at the top.
	 */
	public function display() {
		$singular = $this->_args['singular'];
		$this->display_tablenav( 'top' );
		echo '<table class="wp-list-table ' . esc_attr( implode( ' ', $this->get_table_classes() ) ) . '">';
		echo '<thead><tr>';
		$this->print_column_headers();
		echo '</tr></thead><tbody id="the-list"';
		if ( $singular ) {
			echo ' data-wp-lists="list:' . esc_attr( $singular ) . '"';
		}
		echo '>';
		$this->display_rows_or_placeholder();
		echo '</tbody></table>';
		$this->display_tablenav( 'bottom' );
	}

	/**
	 * Range, page size, and page numbers.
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
				esc_html_e( 'Showing 0 logs', 'salebridge-abandoned-cart-recovery-for-woocommerce' );
			} else {
				echo esc_html(
					sprintf(
						/* translators: 1: first row, 2: last row, 3: total rows */
						__( 'Showing %1$s to %2$s of %3$s logs', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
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
			echo '</select> ' . esc_html__( 'rows', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</label></div>';
			return;
		}

		echo '<div class="aiwc-pager">';
		echo '<nav class="aiwc-pages" aria-label="' . esc_attr__( 'Log pages', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '">';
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
	 * @param string $name Accessible name.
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
	 * Rows, headings, and pager for an Ajax refresh.
	 *
	 * @return array{rows: string, head: string, tools: string, pager: string}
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

		return array(
			'rows'  => $rows,
			'head'  => $head,
			'tools' => $tools,
			'pager' => $pager,
		);
	}

	/**
	 * List URL for one page.
	 *
	 * @param int $page Page number.
	 */
	private function page_url( int $page ): string {
		$args = array(
			'page'     => 'aiwc-logs',
			'per_page' => $this->per_page(),
			'orderby'  => $this->orderby(),
			'order'    => $this->order(),
			'paged'    => max( 1, $page ),
		);
		$search = isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' !== $search ) {
			$args['s'] = $search;
		}
		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}
}
