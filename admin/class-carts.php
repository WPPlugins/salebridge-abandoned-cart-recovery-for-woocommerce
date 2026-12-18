<?php
/**
 * Abandoned carts screen.
 *
 * @package AiWooCartRecovery
 */

namespace AiWooCartRecovery\Admin;

use AiWooCartRecovery\CartManager;
use AiWooCartRecovery\Database;
use AiWooCartRecovery\EmailManager;
use AiWooCartRecovery\RecoveryLink;
use AiWooCartRecovery\RecoveryScheduler;
use AiWooCartRecovery\Support;
defined( 'ABSPATH' ) || exit;

/**
 * Cart list and detail.
 */
class Carts {

	/**
	 * Render the list or one cart.
	 */
	public function render(): void {
		if ( ! Support::can_manage() ) {
			return;
		}
		$cart_id = isset( $_GET['cart_id'] ) ? absint( $_GET['cart_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		echo '<div class="wrap aiwc-wrap aiwc-carts">';
		if ( $cart_id > 0 ) {
			echo '<h1>' . esc_html__( 'Abandoned carts', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</h1>';
			$this->detail( $cart_id );
		} else {
			echo '<header class="aiwc-sales-top">';
			echo '<div><p class="aiwc-eyebrow">' . esc_html__( 'Cart recovery', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</p>';
			echo '<h1 class="aiwc-sales-title">' . esc_html__( 'Abandoned carts', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</h1></div>';
			echo '</header>';
			$table = new CartsListTable();
			$table->prepare_items();
			echo '<form method="get" id="aiwc-carts-filter" class="aiwc-list-card">';
			echo '<input type="hidden" name="page" value="aiwc-carts" />';
			if ( isset( $_GET['status'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				echo '<input type="hidden" name="status" value="' . esc_attr( sanitize_key( wp_unslash( $_GET['status'] ) ) ) . '" />'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			}
			wp_nonce_field( 'bulk-carts' );
			echo '<div class="aiwc-list-toolbar">';
			$table->views();
			echo '<p class="search-box aiwc-search-always">';
			echo '<label class="screen-reader-text" for="aiwc-cart-search">' . esc_html__( 'Search carts', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</label>';
			echo '<input type="search" id="aiwc-cart-search" name="s" value="' . esc_attr( isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) : '' ) . '" placeholder="' . esc_attr__( 'Customer, email, or cart ID', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '" />'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			submit_button( __( 'Search', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), 'secondary', '', false );
			echo '</p></div>';
			echo '<div class="aiwc-list-body">';
			$table->display();
			echo '<div class="aiwc-list-loader" aria-hidden="true"><span class="aiwc-spinner"></span></div>';
			echo '</div></form>';
		}
		echo '</div>';
	}

	/**
	 * Handle a cart action. Returns an error message, or an empty string.
	 *
	 * @param int    $cart_id Cart ID.
	 * @param string $op Action.
	 */
	public function handle( int $cart_id, string $op ): string {
		$cart = Database::get_cart( $cart_id );
		if ( ! $cart ) {
			return __( 'Cart not found.', 'salebridge-abandoned-cart-recovery-for-woocommerce' );
		}
		if ( 'exclude' === $op ) {
			CartManager::transition( $cart_id, 'excluded' );
			RecoveryScheduler::cancel_cart( $cart_id );
			return '';
		}
		if ( 'email' === $op ) {
			$result = ( new EmailManager() )->send_manual( $cart_id );
			return '' === $result ? '' : $this->reason( $result );
		}
		if ( 'link' === $op ) {
			$log_id = Database::begin_manual(
				$cart_id,
				array(
					'channel'   => 'email',
					'recipient' => (string) $cart['customer_email'],
				)
			);
			if ( $log_id < 1 ) {
				return __( 'A recovery link is already being created.', 'salebridge-abandoned-cart-recovery-for-woocommerce' );
			}
			$url = ( new RecoveryLink() )->url_for_log( $log_id );
			Database::update_recovery_log( $log_id, array( 'status' => 'pending' ) );
			Database::release_manual_lock( $cart_id, 'email' );
			set_transient( 'sbcr_link_' . get_current_user_id(), $url, 120 );
			return '';
		}
		return __( 'Unknown action.', 'salebridge-abandoned-cart-recovery-for-woocommerce' );
	}

	/**
	 * Cart detail.
	 *
	 * @param int $cart_id Cart ID.
	 */
	private function detail( int $cart_id ): void {
		$cart = Database::get_cart( $cart_id );
		if ( ! $cart ) {
			echo '<p>' . esc_html__( 'Cart not found.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</p>';
			return;
		}
		$contents = CartManager::contents( $cart );
		echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=aiwc-carts' ) ) . '">' . esc_html__( 'Back to carts', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</a></p>';
		echo '<table class="widefat striped aiwc-detail"><tbody>';
		$this->row( __( 'Cart', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), (string) $cart['id'] );
		$this->row( __( 'Status', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), (string) $cart['cart_status'] );
		$this->row( __( 'Customer', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), (string) $cart['customer_name'] );
		$this->row( __( 'Email', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), (string) $cart['customer_email'] );
		$this->row( __( 'Phone', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), (string) $cart['customer_phone'] );
		echo '<tr><th>' . esc_html__( 'Total', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</th><td>' . wp_kses_post( CartsListTable::total_html( $cart ) ) . '</td></tr>';
		$this->row( __( 'Last activity', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), Support::format_gmt( (string) $cart['last_activity_at'] ) );
		$this->row( __( 'Abandoned', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), Support::format_gmt( (string) $cart['abandoned_at'] ) );
		$this->row( __( 'Recovered order', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), (string) ( (int) $cart['recovery_order_id'] > 0 ? $cart['recovery_order_id'] : '—' ) );
		echo '</tbody></table>';

		echo '<h2>' . esc_html__( 'Products', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</h2><ul>';
		foreach ( $contents['items'] as $item ) {
			echo '<li>' . esc_html( (string) ( $item['name'] ?? '' ) ) . ' × ' . esc_html( (string) absint( $item['quantity'] ?? 1 ) ) . '</li>';
		}
		echo '</ul>';

		echo '<h2>' . esc_html__( 'Actions', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</h2>';
		$this->action_form( $cart_id, 'email', __( 'Send recovery email', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) );
		$this->action_form( $cart_id, 'exclude', __( 'Exclude cart', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) );
		$this->action_form( $cart_id, 'link', __( 'Create recovery link', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) );
		$link = get_transient( 'sbcr_link_' . get_current_user_id() );
		if ( is_string( $link ) && '' !== $link ) {
			delete_transient( 'sbcr_link_' . get_current_user_id() );
			echo '<p><strong>' . esc_html__( 'Recovery link', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</strong><br /><code>' . esc_html( $link ) . '</code></p>';
		}

		echo '<h2>' . esc_html__( 'Recovery attempts', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</h2>';
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Channel', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</th><th>' . esc_html__( 'Status', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</th><th>' . esc_html__( 'Sent', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</th><th>' . esc_html__( 'Error', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</th></tr></thead><tbody>';
		$logs = Database::recovery_logs_for_cart( $cart_id );
		if ( empty( $logs ) ) {
			echo '<tr><td colspan="4">' . esc_html__( 'No recovery attempts yet.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</td></tr>';
		}
		foreach ( $logs as $log ) {
			echo '<tr><td>' . esc_html( (string) $log['channel'] ) . '</td><td>' . esc_html( (string) $log['status'] ) . '</td><td>' . esc_html( Support::format_gmt( (string) $log['sent_at'] ) ) . '</td><td>' . esc_html( (string) $log['error_message'] ) . '</td></tr>';
		}
		echo '</tbody></table>';

		echo '<h2>' . esc_html__( 'Events', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</h2><ul class="aiwc-events">';
		foreach ( Database::get_events( $cart_id ) as $event ) {
			echo '<li><code>' . esc_html( (string) $event['event_type'] ) . '</code> ' . esc_html( Support::format_gmt( (string) $event['created_at'] ) ) . '</li>';
		}
		echo '</ul>';
	}

	/**
	 * One action button.
	 *
	 * @param int    $cart_id Cart ID.
	 * @param string $op Action.
	 * @param string $label Label.
	 */
	private function action_form( int $cart_id, string $op, string $label ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="aiwc-inline">';
		wp_nonce_field( 'aiwc_cart_action' );
		echo '<input type="hidden" name="action" value="aiwc_cart_action" />';
		echo '<input type="hidden" name="cart_id" value="' . esc_attr( (string) $cart_id ) . '" />';
		echo '<input type="hidden" name="op" value="' . esc_attr( $op ) . '" />';
		if ( 'link' === $op ) {
			echo '<input type="hidden" name="redirect_link" value="1" />';
		}
		submit_button( $label, 'secondary', 'submit', false );
		echo '</form> ';
	}

	/**
	 * Detail row.
	 *
	 * @param string $label Label.
	 * @param string $value Value.
	 */
	private function row( string $label, string $value ): void {
		echo '<tr><th>' . esc_html( $label ) . '</th><td>' . esc_html( $value ) . '</td></tr>';
	}

	/**
	 * Human-readable skip reason.
	 *
	 * @param string $code Reason code.
	 */
	private function reason( string $code ): string {
		$messages = array(
			'no_email'         => __( 'This cart has no email address.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
			'no_phone'         => __( 'This cart has no usable phone number.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
			'unsubscribed'     => __( 'This customer has unsubscribed.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
			'order_exists'        => __( 'An order already exists for this cart.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
			'send_failed'         => __( 'The message could not be sent. Check the log.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
			'already_sending'     => __( 'A send is already in progress.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
		);
		return $messages[ $code ] ?? $code;
	}
}
