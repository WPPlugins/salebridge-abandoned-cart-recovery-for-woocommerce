<?php
/**
 * Storefront cart hooks.
 *
 * Tracking is done with WooCommerce cart hooks, including the ones fired by
 * the Store API when a block cart changes. The browser script does not collect
 * a cart by itself.
 *
 * @package AiWooCartRecovery
 */

namespace AiWooCartRecovery;

defined( 'ABSPATH' ) || exit;

/**
 * Listens for cart changes.
 */
class CartTracker {

	/**
	 * Register cart hooks.
	 */
	public function init(): void {
		add_action( 'woocommerce_add_to_cart', array( $this, 'on_add' ), 20, 6 );
		add_action( 'woocommerce_cart_updated', array( $this, 'on_updated' ), 20 );
		add_action( 'woocommerce_cart_item_removed', array( $this, 'on_removed' ), 20 );
		add_action( 'woocommerce_cart_item_restored', array( $this, 'on_updated' ), 20 );
		add_action( 'woocommerce_cart_emptied', array( $this, 'on_emptied' ), 20 );
		// WooCommerce empties the session on logout at priority 10. Mark that before it runs.
		add_action( 'wp_logout', array( $this, 'on_logout' ), 1 );
		add_action( 'woocommerce_cart_loaded_from_session', array( $this, 'on_cart_loaded' ), 5 );
		// Cart edits are handled later in this request. Do not keep the login-resume flag on for those.
		add_action( 'wp_loaded', array( $this, 'end_resume' ), 11 );
		// Save the empty cart after WooCommerce has finished this request.
		add_action( 'shutdown', array( CartManager::class, 'persist_closed_session' ), 0 );
	}

	/**
	 * A product was added.
	 *
	 * The signature matches woocommerce_add_to_cart in current WooCommerce.
	 * The cart record is written from the live cart, not from these arguments,
	 * so a later hook change cannot persist a partial line.
	 *
	 * @param string $cart_item_key Cart item key.
	 * @param int    $product_id Product ID.
	 * @param int    $quantity Quantity.
	 * @param int    $variation_id Variation ID.
	 * @param array  $variation Variation attributes.
	 * @param array  $cart_item_data Extra cart data.
	 */
	public function on_add( $cart_item_key, $product_id, $quantity, $variation_id, $variation, $cart_item_data ): void {
		unset( $cart_item_key, $product_id, $quantity, $variation_id, $variation, $cart_item_data );
		if ( ! $this->should_track() ) {
			return;
		}
		CartManager::mark_adding( true );
		$id = CartManager::sync( 'cart', array(), 'shop' );
		CartManager::mark_adding( false );
		if ( $id > 0 ) {
			Database::insert_event( $id, 'product_added', array() );
		}
	}

	/**
	 * Quantities or totals changed.
	 */
	public function on_updated(): void {
		if ( ! $this->should_track() ) {
			return;
		}
		CartManager::sync( 'cart', array(), 'shop' );
	}

	/**
	 * A line was removed.
	 */
	public function on_removed(): void {
		if ( ! $this->should_track() ) {
			return;
		}
		$id = CartManager::sync( 'cart', array(), 'shop' );
		if ( $id > 0 ) {
			Database::insert_event( $id, 'product_removed', array() );
		}
	}

	/**
	 * The cart was emptied.
	 */
	public function on_emptied(): void {
		if ( ! $this->should_track() ) {
			return;
		}
		CartManager::sync( 'cart', array(), 'shop' );
	}

	/**
	 * Logout clears the browser cart. Do not treat that as the shopper emptying it.
	 */
	public function on_logout(): void {
		CartManager::ignore_empty( true );
	}

	/**
	 * Link the session to the saved cart when WooCommerce already has products.
	 * An empty cart is left empty. The plugin must not put deleted products back.
	 */
	public function on_cart_loaded(): void {
		if ( ! is_user_logged_in() || ! function_exists( 'WC' ) || ! WC()->cart || WC()->cart->is_empty() ) {
			return;
		}
		CartManager::mark_resuming( true );
		CartManager::restore_open_cart( get_current_user_id() );
	}

	/**
	 * Allow quantity and product changes in this request to update the saved cart.
	 */
	public function end_resume(): void {
		CartManager::mark_resuming( false );
	}

	/**
	 * Skip wp-admin screens. Ajax and Store API requests still track.
	 */
	private function should_track(): bool {
		if ( CartManager::is_suspended() ) {
			return false;
		}
		if ( is_admin() && ! wp_doing_ajax() && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return false;
		}
		return true;
	}
}
