<?php
/**
 * Admin Ajax connection tests.
 *
 * @package AiWooCartRecovery
 */

namespace AiWooCartRecovery\Admin;

use AiWooCartRecovery\Database;
use AiWooCartRecovery\Integrations\EmailProvider;
use AiWooCartRecovery\OrderTracker;
use AiWooCartRecovery\RecoveryScheduler;
use AiWooCartRecovery\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Admin Ajax for the cart list, dashboard, logs, and the email connection test.
 */
class AdminAjax {

	/**
	 * Register Ajax actions.
	 */
	public function init(): void {
		add_action( 'wp_ajax_sbcr_test_connection', array( $this, 'test' ) );
		add_action( 'wp_ajax_sbcr_sync_due_carts', array( $this, 'sync_due_carts' ) );
		add_action( 'wp_ajax_sbcr_watch_carts', array( $this, 'watch_carts' ) );
		add_action( 'wp_ajax_sbcr_list_carts', array( $this, 'list_carts' ) );
		add_action( 'wp_ajax_sbcr_list_logs', array( $this, 'list_logs' ) );
		add_action( 'wp_ajax_sbcr_dashboard', array( $this, 'dashboard' ) );
	}

	/**
	 * Replace the dashboard figures for the selected date range.
	 */
	public function dashboard(): void {
		if ( ! Support::can_manage() ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do that.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) ), 403 );
		}
		check_ajax_referer( 'sbcr_ajax', 'nonce' );

		$range = isset( $_POST['range'] ) ? sanitize_key( wp_unslash( $_POST['range'] ) ) : '30';
		if ( ! in_array( $range, array( 'today', '7', '30', '90', 'custom' ), true ) ) {
			$range = '30';
		}
		$_GET['range'] = $range;
		$_GET['start'] = isset( $_POST['start'] ) ? sanitize_text_field( wp_unslash( $_POST['start'] ) ) : '';
		$_GET['end']   = isset( $_POST['end'] ) ? sanitize_text_field( wp_unslash( $_POST['end'] ) ) : '';

		wp_send_json_success(
			array(
				'html' => ( new Dashboard() )->ajax_html(),
			)
		);
	}

	/**
	 * Replace the cart table for a status, search, sort, page, or page size.
	 *
	 * The abandoned-carts screen stays open. Only the rows and pager change.
	 */
	public function list_carts(): void {
		if ( ! Support::can_manage() ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do that.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) ), 403 );
		}
		check_ajax_referer( 'sbcr_ajax', 'nonce' );

		$status  = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '';
		$search  = isset( $_POST['search'] ) ? sanitize_text_field( wp_unslash( $_POST['search'] ) ) : '';
		$orderby = isset( $_POST['orderby'] ) ? sanitize_key( wp_unslash( $_POST['orderby'] ) ) : 'id';
		$order   = isset( $_POST['order'] ) ? sanitize_key( wp_unslash( $_POST['order'] ) ) : 'desc';
		$paged   = isset( $_POST['paged'] ) ? max( 1, absint( wp_unslash( $_POST['paged'] ) ) ) : 1;
		$per     = isset( $_POST['per_page'] ) ? absint( wp_unslash( $_POST['per_page'] ) ) : 25;
		if ( ! in_array( $per, CartsListTable::page_sizes(), true ) ) {
			$per = 25;
		}
		if ( '' !== $status && ! in_array( $status, Support::cart_statuses(), true ) ) {
			$status = '';
		}

		$_GET['status']     = $status;
		$_GET['orderby']    = $orderby;
		$_GET['order']      = 'asc' === $order ? 'asc' : 'desc';
		$_GET['paged']      = $paged;
		$_GET['per_page']   = $per;
		$_REQUEST['s']      = $search;
		$_REQUEST['paged']  = $paged;
		$_REQUEST['status'] = $status;

		$table = new CartsListTable();
		$table->prepare_items();
		wp_send_json_success( $table->ajax_markup() );
	}

	/**
	 * Replace the log table for a search, sort, page, or page size.
	 */
	public function list_logs(): void {
		if ( ! Support::can_manage() ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do that.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) ), 403 );
		}
		check_ajax_referer( 'sbcr_ajax', 'nonce' );

		$search  = isset( $_POST['search'] ) ? sanitize_text_field( wp_unslash( $_POST['search'] ) ) : '';
		$orderby = isset( $_POST['orderby'] ) ? sanitize_key( wp_unslash( $_POST['orderby'] ) ) : 'created_at';
		$order   = isset( $_POST['order'] ) ? sanitize_key( wp_unslash( $_POST['order'] ) ) : 'desc';
		$paged   = isset( $_POST['paged'] ) ? max( 1, absint( wp_unslash( $_POST['paged'] ) ) ) : 1;
		$per     = isset( $_POST['per_page'] ) ? absint( wp_unslash( $_POST['per_page'] ) ) : 25;
		if ( ! in_array( $per, LogsListTable::page_sizes(), true ) ) {
			$per = 25;
		}

		$_GET['orderby']   = $orderby;
		$_GET['order']     = 'asc' === $order ? 'asc' : 'desc';
		$_GET['paged']     = $paged;
		$_GET['per_page']  = $per;
		$_REQUEST['s']     = $search;
		$_REQUEST['paged'] = $paged;

		$table = new LogsListTable();
		$table->prepare_items();
		wp_send_json_success( $table->ajax_markup() );
	}

	/**
	 * Refresh rows whose clock is still running.
	 *
	 * An order stops the cart as Recovered. Removing the products stops it as
	 * Cancelled. Adding a product returns it to Active. A new cart is inserted
	 * at the top of the open list. The list does not need a reload.
	 */
	public function watch_carts(): void {
		if ( ! Support::can_manage() ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do that.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) ), 403 );
		}
		check_ajax_referer( 'sbcr_ajax', 'nonce' );

		$ids     = isset( $_POST['carts'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['carts'] ) ) : array();
		$ids     = array_slice( array_values( array_filter( $ids ) ), 0, 100 );
		$status  = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '';
		$search  = isset( $_POST['search'] ) ? sanitize_text_field( wp_unslash( $_POST['search'] ) ) : '';
		$per     = isset( $_POST['per_page'] ) ? absint( wp_unslash( $_POST['per_page'] ) ) : 25;
		$orderby = isset( $_POST['orderby'] ) ? sanitize_key( wp_unslash( $_POST['orderby'] ) ) : 'id';
		$order   = isset( $_POST['order'] ) ? sanitize_key( wp_unslash( $_POST['order'] ) ) : 'desc';
		$since   = isset( $_POST['since'] ) ? absint( wp_unslash( $_POST['since'] ) ) : 0;
		$empty   = isset( $_POST['empty'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['empty'] ) );
		$paged   = isset( $_POST['paged'] ) ? absint( wp_unslash( $_POST['paged'] ) ) : 1;
		$table  = new CartsListTable();
		$result = Database::query_carts(
			array(
				'status'   => $status,
				'search'   => $search,
				'paged'    => 1,
				'per_page' => 1,
			)
		);

		wp_send_json_success(
			array(
				'carts'       => $this->cart_rows( $ids, false ),
				'rows'        => $this->fresh_rows( $table, $status, $search, $since, $empty, $paged ),
				'views'       => $table->live_views_html( $status, $search, $per, $orderby, $order ),
				'total'       => $result['total'],
				'total_label' => sprintf(
					/* translators: %s: number of carts in the current list */
					_n( '%s item', '%s items', $result['total'], 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
					number_format_i18n( $result['total'] )
				),
			)
		);
	}

	/**
	 * Run finished timers for the carts on the current list and return their new cells.
	 */
	public function sync_due_carts(): void {
		if ( ! Support::can_manage() ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do that.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) ), 403 );
		}
		check_ajax_referer( 'sbcr_ajax', 'nonce' );

		$ids = isset( $_POST['carts'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['carts'] ) ) : array();
		$ids = array_slice( array_values( array_filter( $ids ) ), 0, 20 );
		if ( empty( $ids ) ) {
			wp_send_json_success( array( 'carts' => array() ) );
		}

		wp_send_json_success( array( 'carts' => $this->cart_rows( $ids, true ) ) );
	}

	/**
	 * Current list cells for the requested carts.
	 *
	 * @param int[] $ids Cart IDs.
	 * @param bool  $run_due Whether a finished countdown should send the next email.
	 * @return array<string, array<string, string>>
	 */
	private function cart_rows( array $ids, bool $run_due ): array {
		if ( $run_due ) {
			foreach ( $ids as $cart_id ) {
				RecoveryScheduler::run_due( $cart_id );
			}
		}

		$closed    = array( 'recovered', 'cancelled', 'excluded', 'unrecovered' );
		$campaigns = Database::get_active_campaigns();
		$sent      = Database::sent_campaign_times_for_carts( $ids );
		$rows      = array();
		foreach ( $ids as $cart_id ) {
			$cart = Database::get_cart( $cart_id );
			if ( ! $cart ) {
				continue;
			}
			$status = (string) $cart['cart_status'];
			if ( in_array( $status, array( 'active', 'pending', 'abandoned', 'recovery_started' ), true ) && ( OrderTracker::cart_has_paid_order( $cart_id ) || OrderTracker::cart_has_open_order( $cart_id ) ) ) {
				OrderTracker::mark_placed_from_cart( $cart_id );
				$cart = Database::get_cart( $cart_id );
				if ( ! $cart ) {
					continue;
				}
				$status = (string) $cart['cart_status'];
			}
			if ( in_array( $status, $closed, true ) ) {
				RecoveryScheduler::cancel_cart( $cart_id );
			}
			$sent_at = $sent[ $cart_id ] ?? array();
			$name = trim( (string) $cart['customer_name'] );
			$rows[ (string) $cart_id ] = array(
				'status'    => CartsListTable::status_html( $status ),
				'next'      => CartsListTable::next_html( $cart, array_keys( $sent_at ), $campaigns, $sent_at ),
				'customer'  => '<a class="aiwc-customer-link" href="' . esc_url( admin_url( 'admin.php?page=aiwc-carts&cart_id=' . $cart_id ) ) . '">' . esc_html( '' !== $name ? $name : __( 'Guest', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) ) . '</a>',
				'email'     => '' !== (string) $cart['customer_email'] ? esc_html( (string) $cart['customer_email'] ) : '—',
				'products'  => CartsListTable::products_html( $cart ),
				'total'     => CartsListTable::total_html( $cart ),
				'activity'  => esc_html( Support::format_gmt( (string) $cart['last_activity_at'] ) ),
				'attempts'  => (string) count( Database::recovery_logs_for_cart( $cart_id ) ),
				'abandoned' => Support::format_gmt( (string) $cart['abandoned_at'] ),
			);
		}

		return $rows;
	}

	/**
	 * New carts that belong at the top of the list the admin is viewing.
	 *
	 * @param CartsListTable $table List renderer.
	 * @param string         $status Current status filter.
	 * @param string         $search Current search.
	 * @param int            $since  Newest cart ID already on the page.
	 * @param bool           $empty  Whether the list is currently empty.
	 * @param int            $paged  Current page number.
	 * @return array<int, array{id: int, html: string}>
	 */
	private function fresh_rows( CartsListTable $table, string $status, string $search, int $since, bool $empty, int $paged ): array {
		if ( $paged > 1 || ( $since < 1 && ! $empty ) ) {
			return array();
		}
		if ( '' !== $status && ! in_array( $status, Support::cart_statuses(), true ) ) {
			return array();
		}

		$carts = Database::carts_created_after( $since, $status, $search, 10 );
		if ( empty( $carts ) ) {
			return array();
		}

		$ids = array();
		foreach ( $carts as $cart ) {
			$ids[] = (int) $cart['id'];
		}
		$table->set_campaign_context( Database::get_active_campaigns(), Database::sent_campaign_times_for_carts( $ids ) );

		$rows = array();
		foreach ( $carts as $cart ) {
			$rows[] = array(
				'id'   => (int) $cart['id'],
				'html' => $table->markup_row( $cart ),
			);
		}

		return $rows;
	}

	/**
	 * Run one connection test.
	 */
	public function test(): void {
		if ( ! Support::can_manage() ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do that.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) ), 403 );
		}
		check_ajax_referer( 'sbcr_ajax', 'nonce' );
		if ( Support::too_many( 'admin-test-' . get_current_user_id(), 8, 10 * MINUTE_IN_SECONDS ) ) {
			wp_send_json_error( array( 'message' => __( 'Too many connection tests. Wait a few minutes.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) ) );
		}

		$service = isset( $_POST['service'] ) ? sanitize_key( wp_unslash( $_POST['service'] ) ) : '';
		if ( 'email' === $service ) {
			$to     = (string) get_option( 'admin_email' );
			$result = ( new EmailProvider() )->send(
				$to,
				__( 'Cart recovery test', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
				'<p>' . esc_html__( 'This is a test email from SaleBridge.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</p>'
			);
			$result = array(
				'ok'      => ! empty( $result['ok'] ),
				'message' => ! empty( $result['ok'] )
					? sprintf(
						/* translators: %s: email address */
						__( 'Test email handed to wp_mail() for %s.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
						$to
					)
					: __( 'wp_mail() did not accept the test email.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
			);
		} else {
			wp_send_json_error( array( 'message' => __( 'Unknown connection test.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) ) );
		}

		if ( empty( $result['ok'] ) ) {
			wp_send_json_error( array( 'message' => (string) $result['message'] ) );
		}
		wp_send_json_success( array( 'message' => (string) $result['message'] ) );
	}
}
