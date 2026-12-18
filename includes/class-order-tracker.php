<?php
/**
 * Order attribution.
 *
 * Orders are read and updated through WooCommerce CRUD, which works with and
 * without HPOS. Pending, failed, cancelled, and fully refunded orders are not
 * treated as recovered revenue.
 *
 * @package AiWooCartRecovery
 */

namespace AiWooCartRecovery;

defined( 'ABSPATH' ) || exit;

/**
 * Links WooCommerce orders to tracked carts.
 */
class OrderTracker {

	/**
	 * Register checkout and status hooks for both checkout types.
	 */
	public function init(): void {
		// Classic checkout. The order is already created; payment may still be pending.
		add_action( 'woocommerce_checkout_update_order_meta', array( $this, 'on_classic_meta' ), 20, 2 );
		add_action( 'woocommerce_checkout_order_processed', array( $this, 'on_classic_processed' ), 20, 3 );

		// Checkout Blocks. Meta is added on the in-memory order before WooCommerce saves the pending status.
		add_action( 'woocommerce_store_api_checkout_update_order_meta', array( $this, 'on_blocks_meta' ), 20, 1 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'on_blocks_processed' ), 20, 1 );

		add_action( 'woocommerce_order_status_changed', array( $this, 'on_status_changed' ), 20, 4 );
		add_action( 'woocommerce_order_refunded', array( $this, 'on_refunded' ), 20, 2 );
		add_filter( 'woocommerce_order_formatted_line_subtotal', array( $this, 'strike_coupon_line' ), 20, 3 );
	}

	/**
	 * Show the original line price struck through when a recovery coupon reduced it.
	 *
	 * @param string                $subtotal Formatted line price.
	 * @param \WC_Order_Item_Product $item Line item.
	 * @param \WC_Order             $order Order.
	 */
	public function strike_coupon_line( $subtotal, $item, $order ): string {
		$subtotal = (string) $subtotal;
		if ( ! $order instanceof \WC_Order || ! $item instanceof \WC_Order_Item_Product || ! $order->get_meta( '_aiwc_cart_id' ) ) {
			return $subtotal;
		}
		$before = (float) $item->get_subtotal() + (float) $item->get_subtotal_tax();
		$after  = (float) $item->get_total() + (float) $item->get_total_tax();
		if ( $before - $after <= 0.01 ) {
			return $subtotal;
		}
		$currency = $order->get_currency();
		return '<del style="color:#646970;text-decoration:line-through;">' . wc_price( $before, array( 'currency' => $currency ) ) . '</del> ' . wc_price( $after, array( 'currency' => $currency ) );
	}

	/**
	 * Classic checkout meta hook.
	 *
	 * @param int                  $order_id Order ID.
	 * @param array<string, mixed> $data Posted data.
	 */
	public function on_classic_meta( $order_id, $data ): void {
		unset( $data );
		$order = wc_get_order( $order_id );
		if ( $order instanceof \WC_Order ) {
			$this->attach( $order, true );
		}
	}

	/**
	 * Classic checkout after the order is processed.
	 *
	 * @param int                  $order_id Order ID.
	 * @param array<string, mixed> $posted Posted data.
	 * @param \WC_Order            $order Order.
	 */
	public function on_classic_processed( $order_id, $posted, $order ): void {
		unset( $order_id, $posted );
		if ( $order instanceof \WC_Order ) {
			$this->attach( $order, true );
			$this->close_cart( $order );
		}
	}

	/**
	 * Checkout Blocks meta hook. Do not throw: a throw blocks checkout.
	 *
	 * @param \WC_Order $order Order.
	 */
	public function on_blocks_meta( $order ): void {
		try {
			if ( $order instanceof \WC_Order ) {
				$this->attach( $order, true );
			}
		} catch ( \Throwable $throwable ) {
			Logger::error( 'orders', 'blocks_meta', $throwable->getMessage() );
		}
	}

	/**
	 * Checkout Blocks order processed, before the payment result is final.
	 *
	 * @param \WC_Order $order Order.
	 */
	public function on_blocks_processed( $order ): void {
		try {
			if ( $order instanceof \WC_Order ) {
				$this->attach( $order, true );
				$this->close_cart( $order );
			}
		} catch ( \Throwable $throwable ) {
			Logger::error( 'orders', 'blocks_processed', $throwable->getMessage() );
		}
	}

	/**
	 * React to payment, cancellation, and failure.
	 *
	 * @param int       $order_id Order ID.
	 * @param string    $from Previous status.
	 * @param string    $to New status.
	 * @param \WC_Order $order Order.
	 */
	public function on_status_changed( $order_id, $from, $to, $order ): void {
		unset( $from );
		if ( ! $order instanceof \WC_Order ) {
			$order = wc_get_order( $order_id );
		}
		if ( ! $order instanceof \WC_Order ) {
			return;
		}

		$this->attach( $order, true );
		if ( self::order_closes_cart( $order ) ) {
			$this->mark_recovered( $order );
			return;
		}

		if ( in_array( (string) $to, array( 'failed', 'cancelled' ), true ) ) {
			$cart_id = (int) $order->get_meta( '_aiwc_cart_id' );
			if ( $cart_id > 0 ) {
				Database::insert_event( $cart_id, 'payment_failed', array( 'order_id' => $order->get_id(), 'status' => (string) $to ) );
			}
		}
	}

	/**
	 * A refund never increases recovered revenue. Analytics reads the net total.
	 *
	 * @param int $order_id Order ID.
	 * @param int $refund_id Refund ID.
	 */
	public function on_refunded( $order_id, $refund_id ): void {
		unset( $refund_id );
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof \WC_Order ) {
			return;
		}
		$cart_id = (int) $order->get_meta( '_aiwc_cart_id' );
		if ( $cart_id < 1 ) {
			return;
		}
		Database::insert_event(
			$cart_id,
			'order_paid',
			array(
				'order_id' => $order->get_id(),
				'refunded' => true,
				'net'      => (float) $order->get_total() - (float) $order->get_total_refunded(),
			)
		);
		Logger::info( 'orders', 'refund', 'Refund recorded for order ' . $order->get_id(), $cart_id );
	}

	/**
	 * Whether a paid order already exists for this cart.
	 *
	 * @param int $cart_id Cart ID.
	 */
	public static function cart_has_paid_order( int $cart_id ): bool {
		$cart = Database::get_cart( $cart_id );
		return $cart && self::paid_order_for_cart( $cart ) instanceof \WC_Order;
	}

	/**
	 * Whether a pending or on-hold order is still open for this cart.
	 *
	 * An open unpaid order is not an abandoned cart. The shopper has already placed it.
	 *
	 * @param int $cart_id Cart ID.
	 */
	public static function cart_has_open_order( int $cart_id ): bool {
		$cart = Database::get_cart( $cart_id );
		foreach ( self::orders_for_cart( $cart_id ) as $order ) {
			if ( ! in_array( $order->get_status(), array( 'pending', 'on-hold' ), true ) ) {
				continue;
			}
			if ( $cart && ! self::order_follows_cart( $order, $cart ) ) {
				continue;
			}
			return true;
		}
		return false;
	}

	/**
	 * Mark the cart recovered from the paid order already stored against it.
	 *
	 * @param int $cart_id Cart ID.
	 */
	public static function mark_paid_from_cart( int $cart_id ): void {
		self::mark_placed_from_cart( $cart_id );
	}

	/**
	 * Mark the cart recovered when checkout has already created an order.
	 *
	 * Pending and on-hold orders count. The customer finished checkout, so the
	 * cart must not stay Active after the WooCommerce cart is emptied.
	 *
	 * @param int $cart_id Cart ID.
	 */
	public static function mark_placed_from_cart( int $cart_id ): void {
		$cart  = Database::get_cart( $cart_id );
		$order = $cart ? self::placed_order_for_cart( $cart ) : null;
		if ( ! $order instanceof \WC_Order ) {
			return;
		}
		if ( (int) $order->get_meta( '_aiwc_cart_id' ) !== $cart_id ) {
			$order->update_meta_data( '_aiwc_cart_id', $cart_id );
			$order->save_meta_data();
		}
		( new self() )->mark_recovered( $order );
	}

	/**
	 * An order that should close the cart: placed, on hold, or paid.
	 *
	 * Failed, cancelled, refunded, and draft orders do not.
	 *
	 * @param \WC_Order $order Order.
	 */
	public static function order_closes_cart( \WC_Order $order ): bool {
		return ! in_array( $order->get_status(), array( 'failed', 'cancelled', 'refunded', 'trash', 'checkout-draft', 'draft', 'auto-draft', 'new' ), true );
	}

	/**
	 * Whether this order was placed for this cart, not for an older purchase.
	 *
	 * A payment update for a previous order must not close the cart the
	 * shopper just started.
	 *
	 * @param \WC_Order            $order Order.
	 * @param array<string, mixed> $cart Cart row.
	 */
	public static function order_follows_cart( \WC_Order $order, array $cart ): bool {
		$created = strtotime( (string) ( $cart['created_at'] ?? '' ) . ' UTC' );
		if ( false === $created || $created < 1 ) {
			return false;
		}
		$placed = $order->get_date_created();
		if ( ! $placed ) {
			return false;
		}
		return $placed->getTimestamp() >= ( $created - 30 );
	}

	/**
	 * Order created from this cart, including pending and on-hold checkout.
	 *
	 * @param array<string, mixed> $cart Cart row.
	 */
	public static function placed_order_for_cart( array $cart ): ?\WC_Order {
		$cart_id = (int) ( $cart['id'] ?? 0 );
		foreach ( self::orders_for_cart( $cart_id ) as $order ) {
			if ( self::order_closes_cart( $order ) && self::order_follows_cart( $order, $cart ) ) {
				return $order;
			}
		}

		$linked = absint( $cart['recovery_order_id'] ?? 0 );
		if ( $linked > 0 && function_exists( 'wc_get_order' ) ) {
			$order = wc_get_order( $linked );
			if ( $order instanceof \WC_Order && self::order_closes_cart( $order ) ) {
				return $order;
			}
		}

		$email = sanitize_email( (string) ( $cart['customer_email'] ?? '' ) );
		if ( '' === $email || ! function_exists( 'wc_get_orders' ) || ! function_exists( 'WC' ) || ! WC() || ! WC()->order_factory ) {
			return null;
		}
		try {
			$orders = wc_get_orders(
				array(
					'limit'         => 10,
					'status'        => array( 'pending', 'on-hold', 'processing', 'completed' ),
					'billing_email' => $email,
					'orderby'       => 'date',
					'order'         => 'DESC',
					'return'        => 'objects',
				)
			);
		} catch ( \Throwable $throwable ) {
			Logger::error( 'orders', 'query_failed', $throwable->getMessage(), $cart_id );
			return null;
		}
		if ( ! is_array( $orders ) ) {
			return null;
		}
		foreach ( $orders as $order ) {
			if ( ! $order instanceof \WC_Order || ! self::order_closes_cart( $order ) ) {
				continue;
			}
			$other = (int) $order->get_meta( '_aiwc_cart_id' );
			if ( $other > 0 && $other !== $cart_id ) {
				continue;
			}
			if ( ! self::order_follows_cart( $order, $cart ) ) {
				continue;
			}
			return $order;
		}
		return null;
	}

	/**
	 * Paid order for this cart: the linked order, or a later paid order for the same email.
	 *
	 * @param array<string, mixed> $cart Cart row.
	 */
	public static function paid_order_for_cart( array $cart ): ?\WC_Order {
		$cart_id = (int) ( $cart['id'] ?? 0 );
		foreach ( self::orders_for_cart( $cart_id ) as $order ) {
			if ( self::counts_as_recovered( $order ) && self::order_follows_cart( $order, $cart ) ) {
				return $order;
			}
		}

		$linked = absint( $cart['recovery_order_id'] ?? 0 );
		if ( $linked > 0 && function_exists( 'wc_get_order' ) ) {
			$order = wc_get_order( $linked );
			if ( $order instanceof \WC_Order && self::counts_as_recovered( $order ) ) {
				return $order;
			}
		}

		$email = sanitize_email( (string) ( $cart['customer_email'] ?? '' ) );
		if ( '' === $email || ! function_exists( 'wc_get_orders' ) || ! function_exists( 'WC' ) || ! WC() || ! WC()->order_factory ) {
			return null;
		}
		try {
			$orders = wc_get_orders(
				array(
					'limit'         => 10,
					'status'        => function_exists( 'wc_get_is_paid_statuses' ) ? wc_get_is_paid_statuses() : array( 'processing', 'completed' ),
					'billing_email' => $email,
					'orderby'       => 'date',
					'order'         => 'DESC',
					'return'        => 'objects',
				)
			);
		} catch ( \Throwable $throwable ) {
			Logger::error( 'orders', 'query_failed', $throwable->getMessage(), $cart_id );
			return null;
		}
		if ( ! is_array( $orders ) ) {
			return null;
		}
		foreach ( $orders as $order ) {
			if ( ! $order instanceof \WC_Order || ! self::counts_as_recovered( $order ) ) {
				continue;
			}
			$other = (int) $order->get_meta( '_aiwc_cart_id' );
			if ( $other > 0 && $other !== $cart_id ) {
				continue;
			}
			if ( ! self::order_follows_cart( $order, $cart ) ) {
				continue;
			}
			return $order;
		}
		return null;
	}

	/**
	 * A paid order with money still on it counts. Pending, failed, cancelled, and full refunds do not.
	 *
	 * @param \WC_Order $order Order.
	 */
	public static function counts_as_recovered( \WC_Order $order ): bool {
		$status = $order->get_status();
		if ( in_array( $status, array( 'pending', 'failed', 'cancelled', 'refunded', 'trash', 'checkout-draft' ), true ) ) {
			return false;
		}
		$paid = function_exists( 'wc_get_is_paid_statuses' ) ? wc_get_is_paid_statuses() : array( 'processing', 'completed' );
		if ( ! in_array( $status, $paid, true ) ) {
			return false;
		}
		$net = (float) $order->get_total() - (float) $order->get_total_refunded();
		return $net > 0;
	}

	/**
	 * Net order value, never below zero.
	 *
	 * @param \WC_Order $order Order.
	 */
	public static function net_total( \WC_Order $order ): float {
		return max( 0, (float) $order->get_total() - (float) $order->get_total_refunded() );
	}

	/**
	 * Store the cart link on the order.
	 *
	 * @param \WC_Order $order Order.
	 * @param bool      $save Whether to persist meta immediately.
	 */
	private function attach( \WC_Order $order, bool $save ): void {
		$existing = (int) $order->get_meta( '_aiwc_cart_id' );
		$cart_id  = $existing > 0 ? $existing : $this->locate_cart( $order );
		if ( $cart_id < 1 ) {
			return;
		}

		$order->update_meta_data( '_aiwc_cart_id', $cart_id );
		$log_id = $this->locate_recovery_log();
		if ( $log_id > 0 && ! $order->get_meta( '_aiwc_recovery_log_id' ) && $this->within_attribution_window( $log_id ) ) {
			$order->update_meta_data( '_aiwc_recovery_log_id', $log_id );
			$order->update_meta_data( '_aiwc_attribution', 'recovery_link' );
		}
		if ( $save ) {
			$order->save_meta_data();
		}
		if ( $existing < 1 ) {
			Database::insert_event( $cart_id, 'order_created', array( 'order_id' => $order->get_id() ) );
			if ( ! self::counts_as_recovered( $order ) ) {
				RecoveryScheduler::cancel_cart( $cart_id );
			}
		}
	}

	/**
	 * Close the cart when checkout created an order.
	 *
	 * @param \WC_Order $order Order.
	 */
	private function close_cart( \WC_Order $order ): void {
		if ( self::order_closes_cart( $order ) ) {
			$this->mark_recovered( $order );
		}
	}

	/**
	 * Mark the linked cart recovered and stop further messages.
	 *
	 * @param \WC_Order $order Paid order.
	 */
	private function mark_recovered( \WC_Order $order ): void {
		$cart_id = (int) $order->get_meta( '_aiwc_cart_id' );
		$cart    = $cart_id ? Database::get_cart( $cart_id ) : null;
		if ( ! $cart ) {
			return;
		}
		$existing_order = (int) $cart['recovery_order_id'];
		if ( $existing_order > 0 && $existing_order !== $order->get_id() ) {
			Logger::warning( 'orders', 'duplicate_attribution', 'Cart already attributed to order ' . $existing_order, $cart_id );
			return;
		}
		if ( 'recovered' === (string) $cart['cart_status'] && $existing_order === $order->get_id() ) {
			return;
		}

		CartManager::transition(
			$cart_id,
			'recovered',
			array( 'recovery_order_id' => $order->get_id() )
		);
		if ( function_exists( 'WC' ) && WC()->session ) {
			$token = (string) WC()->session->get( 'aiwc_cart_token', '' );
			if ( '' !== $token && $token === (string) $cart['cart_token'] ) {
				WC()->session->set( 'aiwc_cart_token', '' );
			}
		}
		Database::insert_event( $cart_id, 'order_paid', array( 'order_id' => $order->get_id() ) );
		if ( ! empty( $cart['abandoned_at'] ) || $order->get_meta( '_aiwc_recovery_log_id' ) ) {
			Database::insert_event( $cart_id, 'cart_recovered', array( 'order_id' => $order->get_id() ) );
		}
		$log_id = (int) $order->get_meta( '_aiwc_recovery_log_id' );
		if ( $log_id > 0 ) {
			Database::update_recovery_log( $log_id, array( 'status' => 'converted' ) );
		}
		RecoveryScheduler::cancel_cart( $cart_id );
	}

	/**
	 * Find the cart for this checkout.
	 *
	 * @param \WC_Order $order Order.
	 */
	private function locate_cart( \WC_Order $order ): int {
		$cart = null;
		if ( function_exists( 'WC' ) && WC()->session ) {
			$token = (string) WC()->session->get( 'aiwc_cart_token', '' );
			$cart  = '' !== $token ? Database::get_cart_by_token( $token ) : null;
		}

		if ( ! $cart ) {
			$log = $this->log_from_request();
			if ( $log ) {
				$cart = Database::get_cart( (int) $log['cart_id'] );
			}
		}

		if ( ! $cart ) {
			$cart = Database::get_cart_by_email(
				(string) $order->get_billing_email(),
				array( 'active', 'pending', 'abandoned', 'recovery_started', 'unrecovered' )
			);
		}

		if ( ! $cart || ! self::order_follows_cart( $order, $cart ) ) {
			return 0;
		}
		return (int) $cart['id'];
	}

	/**
	 * Recovery log id from the session or the recovery cookie.
	 */
	private function locate_recovery_log(): int {
		if ( function_exists( 'WC' ) && WC()->session ) {
			$session_id = absint( WC()->session->get( 'aiwc_recovery_log_id', 0 ) );
			if ( $session_id > 0 ) {
				return $session_id;
			}
		}
		$log = $this->log_from_request();
		return $log ? (int) $log['id'] : 0;
	}

	/**
	 * Recovery log stored in the functional recovery cookie.
	 *
	 * @return array<string, mixed>|null
	 */
	private function log_from_request(): ?array {
		if ( empty( $_COOKIE['aiwc_recovery'] ) ) {
			return null;
		}
		$token = sanitize_text_field( wp_unslash( $_COOKIE['aiwc_recovery'] ) );
		if ( ! preg_match( '/^[a-f0-9]{64}$/', $token ) ) {
			return null;
		}
		return Database::get_recovery_log_by_hash( Token::hash( $token ) );
	}

	/**
	 * Whether the recovery click is still inside the attribution window.
	 *
	 * @param int $log_id Recovery log ID.
	 */
	private function within_attribution_window( int $log_id ): bool {
		$log = Database::get_recovery_log( $log_id );
		if ( ! $log ) {
			return false;
		}
		$stamp = (string) ( $log['clicked_at'] ? $log['clicked_at'] : $log['created_at'] );
		$time  = strtotime( $stamp . ' UTC' );
		if ( false === $time ) {
			return false;
		}
		$days = absint( Settings::get( 'attribution_window_days', 7 ) );
		return $time >= ( time() - ( $days * DAY_IN_SECONDS ) );
	}

	/**
	 * Orders that carry this cart id.
	 *
	 * @param int $cart_id Cart ID.
	 * @return \WC_Order[]
	 */
	private static function orders_for_cart( int $cart_id ): array {
		if ( $cart_id < 1 || ! function_exists( 'wc_get_orders' ) || ! function_exists( 'WC' ) || ! WC() || ! WC()->order_factory ) {
			return array();
		}
		try {
			$orders = wc_get_orders(
				array(
					'limit'      => 5,
					'status'     => 'any',
					'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
						array(
							'key'   => '_aiwc_cart_id',
							'value' => $cart_id,
						),
					),
					'return'     => 'objects',
				)
			);
		} catch ( \Throwable $throwable ) {
			Logger::error( 'orders', 'query_failed', $throwable->getMessage(), $cart_id );
			return array();
		}
		if ( ! is_array( $orders ) ) {
			return array();
		}

		$matched = array();
		foreach ( $orders as $order ) {
			if ( $order instanceof \WC_Order && (int) $order->get_meta( '_aiwc_cart_id' ) === $cart_id ) {
				$matched[] = $order;
			}
		}
		return $matched;
	}
}
