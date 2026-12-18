<?php
/**
 * Decides whether a cart is abandoned.
 *
 * The scheduled callback always reloads the cart. A checkout that updated the
 * cart more recently than the delay is left alone and checked again later.
 *
 * @package AiWooCartRecovery
 */

namespace AiWooCartRecovery;

defined( 'ABSPATH' ) || exit;

/**
 * Abandonment check handler.
 */
class AbandonmentDetector {

	/**
	 * Check one cart.
	 *
	 * @param int $cart_id Cart ID.
	 */
	public function check( int $cart_id ): void {
		if ( ! Settings::is_yes( 'enabled' ) ) {
			return;
		}

		$cart = Database::get_cart( $cart_id );
		if ( ! $cart ) {
			return;
		}

		$contents = CartManager::contents( $cart );
		$decision = AbandonmentRules::decide(
			array(
				'status'            => (string) $cart['cart_status'],
				'item_count'        => count( $contents['items'] ),
				'activity_marker'   => (string) $cart['last_activity_at'],
				'last_activity_gmt' => (string) $cart['last_activity_at'],
			),
			time(),
			Settings::abandonment_seconds(),
			OrderTracker::cart_has_paid_order( $cart_id ),
			OrderTracker::cart_has_open_order( $cart_id )
		);

		if ( 'paid' === $decision ) {
			OrderTracker::mark_paid_from_cart( $cart_id );
			return;
		}

		if ( 'expire' === $decision ) {
			CartManager::transition( $cart_id, 'cancelled' );
			RecoveryScheduler::cancel_cart( $cart_id );
			return;
		}

		if ( 'wait' === $decision ) {
			$activity = strtotime( (string) $cart['last_activity_at'] . ' UTC' );
			$when     = ( false === $activity ? time() : $activity ) + Settings::abandonment_seconds();
			RecoveryScheduler::schedule_check( $cart_id, $when );
			return;
		}

		if ( 'abandon' !== $decision ) {
			return;
		}

		CartManager::transition( $cart_id, 'abandoned' );
		Database::insert_event( $cart_id, 'cart_abandoned', array() );
		RecoveryScheduler::schedule_process( $cart_id );
	}
}
