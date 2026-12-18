<?php
/**
 * Pure abandonment decision rules.
 *
 * A scheduled check must re-read the latest activity. A checkout that is still
 * moving, an empty cart, an unpaid placed order, or a paid order each exit
 * before a cart is marked abandoned.
 *
 * @package AiWooCartRecovery
 */

namespace AiWooCartRecovery;

defined( 'ABSPATH' ) || exit;

/**
 * Decides what an abandonment check should do.
 */
class AbandonmentRules {

	/**
	 * Statuses that can still become abandoned.
	 *
	 * @var string[]
	 */
	private const OPENABLE = array( 'active', 'pending' );

	/**
	 * Decide the next action.
	 *
	 * Return values: paid, skip, expire, hold, stale, wait, abandon.
	 *
	 * @param array<string, mixed> $cart Cart snapshot from storage.
	 * @param int                  $now_ts Unix timestamp in UTC.
	 * @param int                  $delay_seconds Configured inactivity delay in seconds.
	 * @param bool                 $paid_order A paid order is already attributed.
	 * @param bool                 $open_unpaid_order An on-hold or pending order exists.
	 */
	public static function decide( array $cart, int $now_ts, int $delay_seconds, bool $paid_order, bool $open_unpaid_order ): string {
		if ( $paid_order ) {
			return 'paid';
		}

		$status = isset( $cart['status'] ) ? (string) $cart['status'] : '';
		if ( ! in_array( $status, self::OPENABLE, true ) ) {
			return 'skip';
		}

		$item_count = isset( $cart['item_count'] ) ? (int) $cart['item_count'] : 0;
		if ( $item_count < 1 ) {
			return 'expire';
		}

		if ( $open_unpaid_order ) {
			return 'hold';
		}

		$marker   = isset( $cart['activity_marker'] ) ? (string) $cart['activity_marker'] : '';
		$activity = isset( $cart['last_activity_gmt'] ) ? (string) $cart['last_activity_gmt'] : '';
		if ( '' === $activity || $marker !== $activity ) {
			return 'stale';
		}

		$activity_ts = strtotime( $activity . ' UTC' );
		if ( false === $activity_ts ) {
			return 'skip';
		}

		$delay_seconds = max( 1, $delay_seconds );
		if ( ( $activity_ts + $delay_seconds ) > $now_ts ) {
			return 'wait';
		}

		return 'abandon';
	}
}
