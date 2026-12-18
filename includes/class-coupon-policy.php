<?php
/**
 * Deterministic coupon eligibility.
 *
 * This class decides whether a coupon is created and which amount is allowed.
 *
 * @package AiWooCartRecovery
 */

namespace AiWooCartRecovery;

defined( 'ABSPATH' ) || exit;

/**
 * Coupon decision policy.
 */
class CouponPolicy {

	/**
	 * Resolve the coupon that may be created.
	 *
	 * Expected keys:
	 * - admin_enabled (bool)
	 * - campaign_enabled (bool)
	 * - ai_enabled (bool)
	 * - ai_recommended (bool)
	 * - type (percent|fixed)
	 * - amount (float) Admin percentage or fixed amount.
	 * - max_discount (float) Optional monetary cap. 0 means no cap.
	 * - min_cart (float)
	 * - cart_total (float)
	 * - ai_percentage (float)
	 *
	 * @param array<string, mixed> $config Policy input.
	 * @return array{discount_type: string, amount: float, maximum_amount: float}|null
	 */
	public static function resolve( array $config ): ?array {
		$admin_enabled    = ! empty( $config['admin_enabled'] );
		$campaign_enabled = ! empty( $config['campaign_enabled'] );
		if ( ! $admin_enabled || ! $campaign_enabled ) {
			return null;
		}

		$cart_total = max( 0, (float) ( $config['cart_total'] ?? 0 ) );
		$min_cart   = max( 0, (float) ( $config['min_cart'] ?? 0 ) );
		if ( $cart_total <= 0 || $cart_total < $min_cart ) {
			return null;
		}

		$ai_enabled = ! empty( $config['ai_enabled'] );
		if ( $ai_enabled && empty( $config['ai_recommended'] ) ) {
			return null;
		}

		$type          = ( isset( $config['type'] ) && 'fixed' === $config['type'] ) ? 'fixed' : 'percent';
		$configured    = max( 0, (float) ( $config['amount'] ?? 0 ) );
		$max_discount  = max( 0, (float) ( $config['max_discount'] ?? 0 ) );
		$ai_percentage = max( 0, (float) ( $config['ai_percentage'] ?? 0 ) );

		if ( 'percent' === $type ) {
			$percent = $ai_enabled ? $ai_percentage : $configured;
			if ( $configured > 0 ) {
				$percent = min( $percent, $configured );
			}
			$percent = min( 100, max( 0, $percent ) );
			if ( $percent <= 0 ) {
				return null;
			}

			return array(
				'discount_type'  => 'percent',
				'amount'         => round( $percent, 2 ),
				'maximum_amount' => $max_discount,
			);
		}

		$amount = $configured;
		if ( $max_discount > 0 ) {
			$amount = min( $amount, $max_discount );
		}
		$amount = min( $amount, $cart_total );
		if ( $amount <= 0 ) {
			return null;
		}

		return array(
			'discount_type'  => 'fixed_cart',
			'amount'         => round( $amount, 2 ),
			'maximum_amount' => 0.0,
		);
	}
}
