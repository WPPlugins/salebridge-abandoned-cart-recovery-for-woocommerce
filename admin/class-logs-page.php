<?php
/**
 * Log screen.
 *
 * @package AiWooCartRecovery
 */

namespace AiWooCartRecovery\Admin;

use AiWooCartRecovery\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Operational log viewer.
 */
class LogsPage {

	/**
	 * Render logs.
	 */
	public function render(): void {
		if ( ! Support::can_manage() ) {
			return;
		}
		echo '<div class="wrap aiwc-wrap aiwc-logs">';
		echo '<header class="aiwc-sales-top"><div><p class="aiwc-eyebrow">' . esc_html__( 'Cart recovery', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</p>';
		echo '<h1 class="aiwc-sales-title">' . esc_html__( 'Logs', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</h1></div></header>';
		echo '<p class="aiwc-lead">' . esc_html__( 'Secrets, email addresses, and phone numbers are removed before a message is stored.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</p>';
		$table = new LogsListTable();
		$table->prepare_items();
		echo '<form id="aiwc-clear-logs" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'aiwc_clear_logs' );
		echo '<input type="hidden" name="action" value="aiwc_clear_logs" />';
		echo '</form>';
		echo '<form method="get" id="aiwc-logs-filter" class="aiwc-list-card">';
		echo '<input type="hidden" name="page" value="aiwc-logs" />';
		echo '<div class="aiwc-list-toolbar">';
		echo '<button type="submit" class="button aiwc-clear-logs" form="aiwc-clear-logs">' . esc_html__( 'Clear logs', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</button>';
		echo '<p class="aiwc-search-always">';
		echo '<label class="screen-reader-text" for="aiwc-log-search">' . esc_html__( 'Search logs', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</label>';
		echo '<input type="search" id="aiwc-log-search" name="s" value="' . esc_attr( isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) : '' ) . '" placeholder="' . esc_attr__( 'Message, component, or record', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '" />'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		submit_button( __( 'Search', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), 'secondary', '', false );
		echo '</p></div>';
		echo '<div class="aiwc-list-body">';
		$table->display();
		echo '<div class="aiwc-list-loader" aria-hidden="true"><span class="aiwc-spinner"></span></div>';
		echo '</div></form></div>';
	}
}
