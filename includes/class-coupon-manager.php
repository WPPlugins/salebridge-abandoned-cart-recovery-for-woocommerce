<?php
/**
 * Unique WooCommerce coupons.
 *
 * A coupon is created only when the administrator has enabled coupons and the
 * deterministic policy allows the amount.
 *
 * @package AiWooCartRecovery
 */

namespace AiWooCartRecovery;

defined( 'ABSPATH' ) || exit;

/**
 * Creates a single-use coupon for one recovery message.
 */
class CouponManager {

	/**
	 * Create a coupon when policy allows it.
	 *
	 * @param array<string, mixed> $cart Cart row.
	 * @param array<string, mixed> $campaign Campaign row.
	 * @param array<string, mixed> $message Recovery message.
	 * @return string Coupon code, or an empty string.
	 */
	public function maybe_create( array $cart, array $campaign, array $message ): string {
		if ( ! function_exists( 'wc_get_coupon_id_by_code' ) || ! class_exists( '\WC_Coupon' ) ) {
			return '';
		}
		if ( ! is_email( (string) $cart['customer_email'] ) ) {
			return '';
		}

		$existing = $this->existing_code( (int) $cart['id'], (int) ( $campaign['id'] ?? 0 ) );
		if ( '' !== $existing ) {
			return $existing;
		}

		$decision = CouponPolicy::resolve(
			array(
				'admin_enabled'    => Settings::is_yes( 'coupon_enabled' ),
				'campaign_enabled' => ! empty( $campaign['coupon_enabled'] ),
				'ai_enabled'       => false,
				'ai_recommended'   => ! empty( $message['coupon_recommended'] ),
				'type'             => (string) Settings::get( 'coupon_type', 'percent' ),
				'amount'           => (float) Settings::get( 'coupon_amount', 0 ),
				'max_discount'     => (float) Settings::get( 'coupon_max_discount', 0 ),
				'min_cart'         => (float) Settings::get( 'coupon_min_amount', 0 ),
				'cart_total'       => (float) $cart['cart_total'],
				'ai_percentage'    => (float) ( $message['coupon_percentage'] ?? 0 ),
			)
		);
		if ( null === $decision ) {
			return '';
		}

		try {
			$code   = $this->unique_code();
			$coupon = new \WC_Coupon();
			$coupon->set_code( $code );
			$coupon->set_discount_type( $decision['discount_type'] );
			$coupon->set_amount( $decision['amount'] );
			$coupon->set_individual_use( Settings::is_yes( 'coupon_individual_use' ) );
			$coupon->set_usage_limit( max( 1, absint( Settings::get( 'coupon_usage_limit', 1 ) ) ) );
			$coupon->set_usage_limit_per_user( 1 );
			$coupon->set_email_restrictions( array( sanitize_email( (string) $cart['customer_email'] ) ) );
			$coupon->set_description( 'Abandoned cart recovery ' . absint( $cart['id'] ) );
			$days = max( 1, absint( Settings::get( 'coupon_expiry_days', 7 ) ) );
			$coupon->set_date_expires( time() + ( $days * DAY_IN_SECONDS ) );
			if ( (float) Settings::get( 'coupon_min_amount', 0 ) > 0 ) {
				$coupon->set_minimum_amount( (string) Settings::get( 'coupon_min_amount', 0 ) );
			}
			if ( 'percent' === $decision['discount_type'] && $decision['maximum_amount'] > 0 ) {
				$coupon->set_maximum_amount( (string) $decision['maximum_amount'] );
			}
			$product_ids = array_filter( array_map( 'absint', explode( ',', (string) Settings::get( 'coupon_product_ids', '' ) ) ) );
			if ( ! empty( $product_ids ) ) {
				$coupon->set_product_ids( $product_ids );
			}
			$coupon->save();
			return $coupon->get_code();
		} catch ( \Throwable $throwable ) {
			Logger::error( 'coupon', 'create_failed', $throwable->getMessage(), (int) $cart['id'] );
			return '';
		}
	}

	/**
	 * Reuse a coupon already issued for this cart and campaign when it is still valid.
	 *
	 * @param int $cart_id Cart ID.
	 * @param int $campaign_id Campaign ID.
	 */
	private function existing_code( int $cart_id, int $campaign_id ): string {
		foreach ( Database::recovery_logs_for_cart( $cart_id ) as $log ) {
			if ( (int) $log['campaign_id'] !== $campaign_id || '' === (string) $log['coupon_code'] ) {
				continue;
			}
			$coupon_id = wc_get_coupon_id_by_code( (string) $log['coupon_code'] );
			if ( $coupon_id < 1 ) {
				continue;
			}
			$coupon = new \WC_Coupon( $coupon_id );
			$expiry = $coupon->get_date_expires();
			if ( $expiry && $expiry->getTimestamp() < time() ) {
				continue;
			}
			return $coupon->get_code();
		}
		return '';
	}

	/**
	 * Generate a code that does not already exist.
	 */
	private function unique_code(): string {
		for ( $attempt = 0; $attempt < 5; $attempt++ ) {
			$code = 'AIWC-' . strtoupper( substr( bin2hex( random_bytes( 4 ) ), 0, 8 ) );
			if ( 0 === (int) wc_get_coupon_id_by_code( $code ) ) {
				return $code;
			}
		}
		return 'AIWC-' . strtoupper( bin2hex( random_bytes( 6 ) ) );
	}
}
