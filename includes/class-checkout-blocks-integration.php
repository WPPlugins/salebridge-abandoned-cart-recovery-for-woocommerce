<?php
/**
 * Checkout block and Store API integration.
 *
 * WooCommerce 10 creates the draft order when the shopper places the order,
 * not while they are typing. Email and phone are therefore read from the
 * Store API customer update, which runs before that draft exists.
 *
 * Classic checkout hooks are intentionally not used here.
 *
 * @package AiWooCartRecovery
 */

namespace AiWooCartRecovery;

defined( 'ABSPATH' ) || exit;

/**
 * Store API checkout capture.
 */
class CheckoutBlocksIntegration {

	/**
	 * Register Store API hooks.
	 */
	public function init(): void {
		// Cart block / checkout block updates the customer as contact fields change.
		add_action( 'woocommerce_store_api_cart_update_customer_from_request', array( $this, 'capture_customer' ), 10, 2 );
		add_action( 'woocommerce_store_api_checkout_update_customer_from_request', array( $this, 'capture_customer' ), 10, 2 );
	}

	/**
	 * Capture billing details from the Store API customer object.
	 *
	 * Exceptions are swallowed. A throw from the order-meta hook can block Checkout Blocks.
	 *
	 * @param \WC_Customer      $customer Customer being updated.
	 * @param \WP_REST_Request  $request Request.
	 */
	public function capture_customer( $customer, $request ): void {
		try {
			if ( ! $customer instanceof \WC_Customer ) {
				return;
			}
			$additional = array();
			if ( $request instanceof \WP_REST_Request ) {
				$param = $request->get_param( 'additional_fields' );
				if ( is_array( $param ) ) {
					$additional = $param;
				}
			}
			$identity = CustomerIdentifier::from_customer( $customer, $additional );
			CartManager::sync( 'checkout-blocks', $identity, 'checkout' );
		} catch ( \Throwable $throwable ) {
			Logger::error( 'checkout-blocks', 'capture_failed', $throwable->getMessage() );
		}
	}
}
