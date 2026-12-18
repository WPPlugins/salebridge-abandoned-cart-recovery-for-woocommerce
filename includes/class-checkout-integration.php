<?php
/**
 * Classic shortcode checkout.
 *
 * These hooks do not run for the Checkout block. Block checkout is handled
 * separately by CheckoutBlocksIntegration.
 *
 * @package AiWooCartRecovery
 */

namespace AiWooCartRecovery;

defined( 'ABSPATH' ) || exit;

/**
 * Captures contact details during classic checkout.
 */
class CheckoutIntegration {

	/**
	 * Register classic checkout hooks.
	 */
	public function init(): void {
		// Fires from the update_order_review Ajax call while the shopper is typing.
		add_action( 'woocommerce_checkout_update_order_review', array( $this, 'capture_review' ) );
		// Still receives the posted fields when validation fails, so a failed attempt is not lost.
		add_action( 'woocommerce_after_checkout_validation', array( $this, 'capture_validation' ), 10, 2 );
	}

	/**
	 * Capture the serialised checkout form.
	 *
	 * @param string $posted_data Query-string from update_order_review.
	 */
	public function capture_review( $posted_data ): void {
		$data = array();
		parse_str( (string) $posted_data, $data );
		if ( ! is_array( $data ) ) {
			return;
		}
		$this->capture( $data );
	}

	/**
	 * Capture checkout fields after validation, including a failed attempt.
	 *
	 * @param array<string, mixed> $data Posted checkout data.
	 * @param \WP_Error            $errors Validation errors.
	 */
	public function capture_validation( $data, $errors ): void {
		unset( $errors );
		if ( ! is_array( $data ) ) {
			return;
		}
		$this->capture( $data );
	}

	/**
	 * Persist the posted identity.
	 *
	 * @param array<string, mixed> $data Checkout fields.
	 */
	private function capture( array $data ): void {
		try {
			$identity = CustomerIdentifier::from_checkout_array( wp_unslash( $data ) );
			CartManager::sync( 'classic-checkout', $identity, 'checkout' );
		} catch ( \Throwable $throwable ) {
			Logger::error( 'classic-checkout', 'capture_failed', $throwable->getMessage() );
		}
	}
}
