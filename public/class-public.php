<?php
/**
 * Storefront assets.
 *
 * Cart contents are tracked by WooCommerce hooks. Checkout reads guest contact fields.
 *
 * @package AiWooCartRecovery
 */

namespace AiWooCartRecovery\Frontend;

use AiWooCartRecovery\CartManager;
use AiWooCartRecovery\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Front-end hooks.
 */
class Storefront {

	/**
	 * Register assets.
	 */
	public function init(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'wp_ajax_nopriv_sbcr_capture_checkout', array( $this, 'capture_checkout' ) );
		add_action( 'wp_ajax_sbcr_capture_checkout', array( $this, 'capture_checkout' ) );
	}

	/**
	 * Read guest checkout fields when the shopper leaves a field or closes the page.
	 */
	public function assets(): void {
		if ( is_user_logged_in() || ! function_exists( 'is_checkout' ) || ! is_checkout() || is_order_received_page() ) {
			return;
		}

		wp_enqueue_script(
			'sbcr-checkout-capture',
			plugins_url( 'public/js/checkout-capture.js', AIWC_PLUGIN_FILE ),
			array(),
			AIWC_VERSION,
			true
		);
		wp_localize_script(
			'sbcr-checkout-capture',
			'sbcrCheckout',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'sbcr_capture_checkout' ),
			)
		);
	}

	/**
	 * Store the guest details posted from checkout.
	 */
	public function capture_checkout(): void {
		check_ajax_referer( 'sbcr_capture_checkout', 'nonce' );
		if ( Support::too_many( 'checkout|' . Support::client_hash(), 40, 10 * MINUTE_IN_SECONDS ) ) {
			wp_send_json_success( array( 'saved' => false ) );
		}
		if ( function_exists( 'wc_load_cart' ) ) {
			wc_load_cart();
		}

		$saved = CartManager::capture_guest_checkout(
			isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '',
			isset( $_POST['first_name'] ) ? sanitize_text_field( wp_unslash( $_POST['first_name'] ) ) : '',
			isset( $_POST['last_name'] ) ? sanitize_text_field( wp_unslash( $_POST['last_name'] ) ) : '',
			isset( $_POST['phone'] ) ? sanitize_text_field( wp_unslash( $_POST['phone'] ) ) : ''
		);
		wp_send_json_success( array( 'saved' => $saved ) );
	}
}
