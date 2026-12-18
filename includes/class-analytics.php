<?php
/**
 * Dashboard figures.
 *
 * A cart counts as recovered when checkout closed it, including an order that
 * is still on hold. Failed, cancelled, and fully refunded orders add no value.
 * The recovery rate uses only carts that were abandoned before they were recovered.
 *
 * @package AiWooCartRecovery
 */

namespace AiWooCartRecovery;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Custom plugin tables via Database::table().

/**
 * Aggregates cart and message metrics for a UTC date range.
 */
class Analytics {

	/**
	 * Summary cards and channel counts.
	 *
	 * @param array{start: string, end: string, key?: string} $range Range.
	 * @return array<string, mixed>
	 */
	public static function summary( array $range ): array {
		$start = (string) $range['start'];
		$end   = (string) $range['end'];

		$tracked   = Database::count_where( 'carts', 'created_at >= %s AND created_at <= %s', array( $start, $end ) );
		$abandoned = Database::count_where( 'carts', 'abandoned_at >= %s AND abandoned_at <= %s', array( $start, $end ) );
		$potential = self::sum_carts( "abandoned_at >= %s AND abandoned_at <= %s AND cart_status IN ('abandoned','recovery_started')", array( $start, $end ) );
		$recovered = Database::count_where( 'carts', "cart_status = 'recovered' AND recovered_at >= %s AND recovered_at <= %s", array( $start, $end ) );
		$from_abandoned = Database::count_where( 'carts', "cart_status = 'recovered' AND abandoned_at IS NOT NULL AND recovered_at >= %s AND recovered_at <= %s", array( $start, $end ) );
		$unrecovered    = Database::count_where( 'carts', "cart_status = 'unrecovered' AND updated_at >= %s AND updated_at <= %s", array( $start, $end ) );
		$cancelled      = Database::count_where( 'carts', "cart_status = 'cancelled' AND updated_at >= %s AND updated_at <= %s", array( $start, $end ) );

		$recovered_ids = self::recovered_order_ids( $start, $end );
		$revenue       = 0.0;
		if ( function_exists( 'wc_get_orders' ) && ! empty( $recovered_ids ) ) {
			foreach ( array_chunk( $recovered_ids, 50 ) as $chunk ) {
				try {
					$orders = wc_get_orders(
						array(
							'id'     => $chunk,
							'limit'  => count( $chunk ),
							'status' => 'any',
							'return' => 'objects',
						)
					);
				} catch ( \Throwable $throwable ) {
					$orders = array();
				}
				$seen = array();
				foreach ( (array) $orders as $order ) {
					if ( ! $order instanceof \WC_Order || isset( $seen[ $order->get_id() ] ) ) {
						continue;
					}
					$seen[ $order->get_id() ] = true;
					if ( ! OrderTracker::order_closes_cart( $order ) ) {
						continue;
					}
					$revenue += OrderTracker::net_total( $order );
				}
			}
		}

		return array(
			'tracked'      => $tracked,
			'abandoned'    => $abandoned,
			'recovered'    => $recovered,
			'unrecovered'  => $unrecovered,
			'cancelled'    => $cancelled,
			'rate'         => $abandoned > 0 ? round( ( $from_abandoned / $abandoned ) * 100, 1 ) : 0,
			'potential'    => $potential,
			'revenue'      => $revenue,
			'emails'     => self::channel_counts( 'email', $start, $end ),
			'currency'   => function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : '',
		);
	}

	/**
	 * Daily abandoned and recovered counts for the chart.
	 *
	 * @param array{start: string, end: string} $range Range.
	 * @return array<int, array{label: string, abandoned: int, recovered: int}>
	 */
	public static function trend( array $range ): array {
		global $wpdb;

		$table = Database::table( 'carts' );
		$abandoned = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT DATE(abandoned_at) AS day, COUNT(*) AS total FROM {$table} WHERE abandoned_at >= %s AND abandoned_at <= %s GROUP BY DATE(abandoned_at)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$range['start'],
				$range['end']
			),
			ARRAY_A
		);
		$recovered = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT DATE(recovered_at) AS day, COUNT(*) AS total FROM {$table} WHERE cart_status = 'recovered' AND recovered_at >= %s AND recovered_at <= %s GROUP BY DATE(recovered_at)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$range['start'],
				$range['end']
			),
			ARRAY_A
		);

		$days = array();
		foreach ( (array) $abandoned as $row ) {
			$days[ (string) $row['day'] ]['abandoned'] = (int) $row['total'];
		}
		foreach ( (array) $recovered as $row ) {
			$days[ (string) $row['day'] ]['recovered'] = (int) $row['total'];
		}
		ksort( $days );

		$trend = array();
		foreach ( $days as $day => $counts ) {
			$trend[] = array(
				'label'     => $day,
				'abandoned' => (int) ( $counts['abandoned'] ?? 0 ),
				'recovered' => (int) ( $counts['recovered'] ?? 0 ),
			);
		}
		return $trend;
	}

	/**
	 * Per-campaign send counts.
	 *
	 * @param array{start: string, end: string} $range Range.
	 * @return array<int, array<string, mixed>>
	 */
	public static function campaigns( array $range ): array {
		global $wpdb;

		$logs      = Database::table( 'recovery_logs' );
		$campaigns = Database::table( 'campaigns' );
		$rows      = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT c.id, c.campaign_name, c.channel, l.status, COUNT(*) AS total
				FROM {$logs} l
				INNER JOIN {$campaigns} c ON c.id = l.campaign_id
				WHERE l.created_at >= %s AND l.created_at <= %s
				GROUP BY c.id, c.campaign_name, c.channel, l.status
				ORDER BY c.id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$range['start'],
				$range['end']
			),
			ARRAY_A
		);

		$grouped = array();
		foreach ( (array) $rows as $row ) {
			$id = (int) $row['id'];
			if ( ! isset( $grouped[ $id ] ) ) {
				$grouped[ $id ] = array(
					'name'      => (string) $row['campaign_name'],
					'channel'   => (string) $row['channel'],
					'sent'      => 0,
					'failed'    => 0,
					'clicked'   => 0,
					'converted' => 0,
				);
			}
			$status = (string) $row['status'];
			$total  = (int) $row['total'];
			if ( 'failed' === $status ) {
				$grouped[ $id ]['failed'] += $total;
			}
			if ( 'clicked' === $status ) {
				$grouped[ $id ]['clicked'] += $total;
			}
			if ( 'converted' === $status ) {
				$grouped[ $id ]['converted'] += $total;
			}
			if ( in_array( $status, array( 'sent', 'clicked', 'converted' ), true ) ) {
				$grouped[ $id ]['sent'] += $total;
			}
		}
		return array_values( $grouped );
	}

	/**
	 * Coupon codes that were actually issued.
	 *
	 * @param array{start: string, end: string} $range Range.
	 */
	public static function coupons_issued( array $range ): int {
		return Database::count_where(
			'recovery_logs',
			"created_at >= %s AND created_at <= %s AND coupon_code <> ''",
			array( $range['start'], $range['end'] )
		);
	}

	/**
	 * Recovered carts in the range, newest first.
	 *
	 * @param array{start: string, end: string} $range Range.
	 * @param int                               $limit Maximum rows.
	 * @return array<int, array<string, mixed>>
	 */
	public static function recovered_rows( array $range, int $limit = 10 ): array {
		global $wpdb;

		$table = Database::table( 'carts' );
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE cart_status = 'recovered' AND recovered_at >= %s AND recovered_at <= %s ORDER BY recovered_at DESC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$range['start'],
				$range['end'],
				max( 1, min( 20, $limit ) )
			),
			ARRAY_A
		);
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Order IDs for carts recovered in the range.
	 *
	 * @param string $start Start.
	 * @param string $end End.
	 * @return int[]
	 */
	private static function recovered_order_ids( string $start, string $end ): array {
		global $wpdb;

		$table = Database::table( 'carts' );
		$ids   = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT recovery_order_id FROM {$table} WHERE cart_status = 'recovered' AND recovered_at >= %s AND recovered_at <= %s AND recovery_order_id > 0", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$start,
				$end
			)
		);
		return array_map( 'intval', is_array( $ids ) ? $ids : array() );
	}

	/**
	 * Sum cart totals.
	 *
	 * @param string $where Where clause with placeholders.
	 * @param array  $args Prepare arguments.
	 */
	private static function sum_carts( string $where, array $args ): float {
		global $wpdb;

		$table = Database::table( 'carts' );
		$sql   = "SELECT COALESCE(SUM(cart_total), 0) FROM {$table} WHERE {$where}";
		return (float) $wpdb->get_var( $wpdb->prepare( $sql, $args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * Channel status counts.
	 *
	 * @param string $channel Channel.
	 * @param string $start Start.
	 * @param string $end End.
	 * @return array<string, int>
	 */
	private static function channel_counts( string $channel, string $start, string $end ): array {
		global $wpdb;

		$table = Database::table( 'recovery_logs' );
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT status, COUNT(*) AS total FROM {$table} WHERE channel = %s AND created_at >= %s AND created_at <= %s GROUP BY status", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$channel,
				$start,
				$end
			),
			ARRAY_A
		);
		$counts = array(
			'sent'      => 0,
			'failed'    => 0,
			'clicked'   => 0,
			'converted' => 0,
		);
		foreach ( (array) $rows as $row ) {
			$status = (string) $row['status'];
			$total  = (int) $row['total'];
			if ( 'failed' === $status ) {
				$counts['failed'] += $total;
			}
			if ( 'clicked' === $status ) {
				$counts['clicked'] += $total;
			}
			if ( 'converted' === $status ) {
				$counts['converted'] += $total;
			}
			if ( in_array( $status, array( 'sent', 'clicked', 'converted' ), true ) ) {
				$counts['sent'] += $total;
			}
		}
		return $counts;
	}

}
