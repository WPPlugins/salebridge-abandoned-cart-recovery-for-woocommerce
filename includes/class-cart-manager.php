<?php
/**
 * Cart persistence.
 *
 * The WooCommerce cart and session are the source of the snapshot. Prices
 * stored here are for the recovery message only. Restoring a cart always
 * recalculates totals through WooCommerce.
 *
 * @package AiWooCartRecovery
 */

namespace AiWooCartRecovery;

defined( 'ABSPATH' ) || exit;

/**
 * Creates and updates cart records.
 */
class CartManager {

	/**
	 * While true, storefront cart hooks must not start a new abandonment cycle.
	 *
	 * @var bool
	 */
	private static $suspended = false;

	/**
	 * Logout empties the WooCommerce session. That is not the shopper removing products.
	 *
	 * @var bool
	 */
	private static $ignore_empty = false;

	/**
	 * Login is reloading a saved cart. Do not expire it or restart its timer.
	 *
	 * @var bool
	 */
	private static $resuming = false;

	/**
	 * This request already closed a cart. Do not open another one from the same products.
	 *
	 * @var bool
	 */
	private static $closed_this_request = false;

	/**
	 * True only while the add-to-cart hook is saving the row.
	 *
	 * @var bool
	 */
	private static $adding_now = false;

	/**
	 * Mark the sync that belongs to a real add-to-cart.
	 *
	 * @param bool $adding Whether the shopper just added a product.
	 */
	public static function mark_adding( bool $adding ): void {
		self::$adding_now = $adding;
	}

	/**
	 * Suspend or resume tracking.
	 *
	 * @param bool $suspended Whether tracking side effects are paused.
	 */
	public static function suspend( bool $suspended ): void {
		self::$suspended = $suspended;
	}

	/**
	 * Whether tracking is paused.
	 */
	public static function is_suspended(): bool {
		return self::$suspended;
	}

	/**
	 * Ignore the next empty-cart sync. Used while WooCommerce clears the session on logout.
	 *
	 * @param bool $ignore Whether an empty cart should be ignored.
	 */
	public static function ignore_empty( bool $ignore ): void {
		self::$ignore_empty = $ignore;
	}

	/**
	 * Mark the current request as a login resume.
	 *
	 * @param bool $resuming Whether this request is only restoring a saved cart.
	 */
	public static function mark_resuming( bool $resuming ): void {
		self::$resuming = $resuming;
	}

	/**
	 * Point the current session at this customer's open cart, if one exists.
	 *
	 * @param int $customer_id WordPress user ID.
	 */
	public static function attach_open_cart( int $customer_id, string $email = '' ): void {
		if ( ( $customer_id < 1 && '' === $email ) || ! function_exists( 'WC' ) || ! WC()->session ) {
			return;
		}
		$token    = (string) WC()->session->get( 'aiwc_cart_token', '' );
		$existing = '' !== $token ? Database::get_cart_by_token( $token ) : null;
		if ( $existing && 'unrecovered' === (string) $existing['cart_status'] ) {
			return;
		}
		if ( $existing && ! in_array( (string) $existing['cart_status'], array( 'recovered', 'cancelled', 'excluded' ), true ) ) {
			return;
		}
		$open = Database::get_open_cart_for_customer( $customer_id, $email );
		if ( $open ) {
			WC()->session->set( 'aiwc_cart_token', (string) $open['cart_token'] );
		} elseif ( $existing ) {
			WC()->session->set( 'aiwc_cart_token', '' );
		}
	}

	/**
	 * Remember this customer's open cart while they are shopping.
	 *
	 * This never adds products. WooCommerce remains the only thing that changes
	 * the live cart. A recovery link is the one place the shopper asks us to
	 * put the saved products back.
	 *
	 * @param int $customer_id WordPress user ID.
	 */
	public static function restore_open_cart( int $customer_id ): void {
		if ( $customer_id < 1 || ! function_exists( 'WC' ) || ! WC()->cart || WC()->cart->is_empty() ) {
			return;
		}
		$email = '';
		if ( is_user_logged_in() ) {
			$user  = wp_get_current_user();
			$email = sanitize_email( (string) $user->user_email );
		}
		self::attach_open_cart( $customer_id, $email );
	}

	/**
	 * Sync the current WooCommerce cart into the plugin table.
	 *
	 * @param string               $source cart, classic-checkout, or checkout-blocks.
	 * @param array<string, mixed> $identity Contact details, if any were just captured.
	 * @param string               $context shop, checkout, or restore.
	 */
	public static function sync( string $source, array $identity = array(), string $context = 'shop' ): int {
		if ( self::$suspended && 'restore' !== $context ) {
			return 0;
		}
		if ( ! self::tracking_allowed() ) {
			return 0;
		}
		if ( ! function_exists( 'WC' ) || ! WC()->session || ! WC()->cart ) {
			return 0;
		}

		$snapshot       = self::snapshot();
		$customer_added = self::$adding_now && 'restore' !== $context;
		if ( $customer_added ) {
			self::$closed_this_request = false;
			self::remember_closed_cart( false );
		}
		$blocked = self::$closed_this_request || self::closed_cart_remembered();
		$email   = '';
		if ( is_user_logged_in() && ! $blocked ) {
			$user  = wp_get_current_user();
			$email = sanitize_email( (string) $user->user_email );
			self::attach_open_cart( get_current_user_id(), $email );
		}
		$token    = (string) WC()->session->get( 'aiwc_cart_token', '' );
		$existing = '' !== $token ? Database::get_cart_by_token( $token ) : null;

		if ( $existing && in_array( (string) $existing['cart_status'], array( 'recovered', 'cancelled', 'excluded' ), true ) && 'restore' !== $context ) {
			$token    = '';
			$existing = null;
			if ( is_user_logged_in() && ! self::order_just_placed() && ! $blocked ) {
				$open = Database::get_open_cart_for_customer( get_current_user_id(), $email );
				if ( $open ) {
					$token    = (string) $open['cart_token'];
					$existing = $open;
					WC()->session->set( 'aiwc_cart_token', $token );
				}
			}
		}

		if ( self::order_just_placed() ) {
			if ( $existing ) {
				OrderTracker::mark_placed_from_cart( (int) $existing['id'] );
				return (int) $existing['id'];
			}
			return 0;
		}

		if ( empty( $snapshot['items'] ) ) {
			return self::handle_empty_cart( $existing, $context );
		}

		if ( '' === $token ) {
			// A reload, a checkout refresh, or the page after an order must not start a cart.
			// A row starts only when the shopper adds a product and the previous cart is closed.
			if ( $blocked || ! $customer_added ) {
				return 0;
			}
			$token = bin2hex( random_bytes( 16 ) );
			WC()->session->set( 'aiwc_cart_token', $token );
		}

		$identity = CustomerIdentifier::merge( CustomerIdentifier::from_current_user(), $identity );
		$now      = Support::now_gmt();
		$json     = Support::json_encode( $snapshot );
		$changed  = ! $existing || (string) $existing['cart_contents'] !== $json;

		$row = array(
			'cart_token'       => $token,
			'session_id'       => substr( (string) WC()->session->get_customer_id(), 0, 191 ),
			'customer_id'      => absint( $identity['customer_id'] ?? 0 ),
			'cart_contents'    => $json,
			'cart_total'       => (string) $snapshot['total'],
			'currency'         => (string) $snapshot['currency'],
			'updated_at'       => $now,
			'last_activity_at' => $now,
		);

		if ( ! empty( $identity['email'] ) ) {
			$row['customer_email'] = $identity['email'];
		}
		if ( ! empty( $identity['phone'] ) ) {
			$row['customer_phone'] = $identity['phone'];
		}
		if ( ! empty( $identity['name'] ) ) {
			$row['customer_name'] = $identity['name'];
		}
		if ( null !== ( $identity['consent_email'] ?? null ) ) {
			$row['consent_email'] = (int) $identity['consent_email'];
		}
		$row = self::keep_guest_contact( $row, $existing );

		if ( ! $existing ) {
			$row['cart_status']  = 'active';
			$row['created_at']   = $now;
			$row['created_from'] = substr( sanitize_key( $source ), 0, 32 );
			if ( ! isset( $row['customer_email'] ) ) {
				$row['customer_email'] = '';
			}
			if ( ! isset( $row['customer_phone'] ) ) {
				$row['customer_phone'] = '';
			}
			if ( ! isset( $row['customer_name'] ) ) {
				$row['customer_name'] = '';
			}
			$row['consent_email'] = (int) ( $row['consent_email'] ?? 0 );
			$row['recovery_order_id'] = 0;
			$id = Database::insert_cart( $row );
			if ( $id > 0 ) {
				Database::insert_event( $id, 'cart_created', array( 'source' => $source ) );
				if ( ! empty( $row['customer_email'] ) ) {
					Database::insert_event( $id, 'customer_identified', array( 'source' => $source ) );
					if ( false !== strpos( $source, 'checkout' ) ) {
						Database::insert_event( $id, 'checkout_email_captured', array() );
					}
				}
				RecoveryScheduler::schedule_check( $id );
			}
			return $id;
		}

		$id = (int) $existing['id'];
		if ( 'restore' === $context ) {
			unset( $row['last_activity_at'] );
			Database::update_cart( $id, $row );
			return $id;
		}

		$status        = (string) $existing['cart_status'];
		$lines_changed = self::lines_changed( $existing, $snapshot );
		if ( self::$resuming ) {
			return $id;
		}
		if ( 'unrecovered' === $status ) {
			unset( $row['last_activity_at'] );
		} elseif ( in_array( $status, array( 'abandoned', 'recovery_started' ), true ) ) {
			if ( $lines_changed && ! self::during_checkout() ) {
				$row['cart_status'] = 'active';
				RecoveryScheduler::cancel_cart( $id );
			} else {
				unset( $row['cart_status'], $row['last_activity_at'] );
			}
		}
		if ( self::during_checkout() ) {
			unset( $row['last_activity_at'] );
		}

		$contact_changed = ( ! empty( $row['customer_email'] ) && $row['customer_email'] !== $existing['customer_email'] )
			|| ( ! empty( $row['customer_phone'] ) && $row['customer_phone'] !== $existing['customer_phone'] );

		if ( ! $changed && ! $contact_changed && 'active' === $status && 'shop' === $context ) {
			return $id;
		}

		Database::update_cart( $id, $row );
		if ( $changed ) {
			Database::insert_event( $id, 'cart_updated', array( 'source' => $source ) );
		}
		if ( $contact_changed ) {
			Database::insert_event( $id, 'customer_identified', array( 'source' => $source ) );
		}
		if ( false !== strpos( $source, 'checkout' ) && ! empty( $row['customer_email'] ) ) {
			Database::insert_event( $id, 'checkout_started', array() );
			Database::insert_event( $id, 'checkout_email_captured', array() );
		}

		if ( isset( $row['last_activity_at'] ) ) {
			RecoveryScheduler::schedule_check( $id );
		}
		return $id;
	}

	/**
	 * An empty WooCommerce cart is not always an abandoned cart the shopper cleared.
	 *
	 * Logout and login destroy the session cart. Checkout empties it after an order.
	 * Only a shopper removing the products expires the row. A paid order is recovered.
	 *
	 * @param array<string, mixed>|null $existing Cart already linked to this session.
	 * @param string                    $context shop, checkout, or restore.
	 */
	private static function handle_empty_cart( ?array $existing, string $context ): int {
		if ( ! $existing || 'restore' === $context ) {
			return $existing ? (int) $existing['id'] : 0;
		}

		$id     = (int) $existing['id'];
		$status = (string) $existing['cart_status'];
		if ( in_array( $status, array( 'recovered', 'excluded' ), true ) ) {
			return $id;
		}
		if ( self::$ignore_empty || did_action( 'wp_logout' ) ) {
			return $id;
		}
		if ( doing_action( 'init' ) || doing_action( 'woocommerce_init' ) ) {
			return $id;
		}
		if ( OrderTracker::cart_has_paid_order( $id ) || OrderTracker::cart_has_open_order( $id ) || self::order_just_placed() ) {
			OrderTracker::mark_placed_from_cart( $id );
			return $id;
		}
		$customer_cleared = did_action( 'woocommerce_cart_item_removed' ) || did_action( 'woocommerce_cart_emptied' );
		if ( ! $customer_cleared ) {
			return $id;
		}

		self::transition( $id, 'cancelled' );
		RecoveryScheduler::cancel_cart( $id );
		RecoveryLink::clear_recovery_cookie();
		Database::insert_event( $id, 'product_removed', array( 'reason' => 'empty' ) );
		if ( function_exists( 'WC' ) && WC()->session ) {
			if ( (string) WC()->session->get( 'aiwc_cart_token', '' ) === (string) $existing['cart_token'] ) {
				WC()->session->set( 'aiwc_cart_token', '' );
			}
			WC()->session->set( 'aiwc_recovery_log_id', 0 );
		}
		return $id;
	}

	/**
	 * Whether this request already created a WooCommerce order.
	 */
	private static function order_just_placed(): bool {
		return did_action( 'woocommerce_checkout_order_processed' )
			|| did_action( 'woocommerce_store_api_checkout_order_processed' )
			|| did_action( 'woocommerce_payment_complete' )
			|| did_action( 'woocommerce_thankyou' );
	}

	/**
	 * Change cart status and stamp the matching time column.
	 *
	 * @param int    $cart_id Cart ID.
	 * @param string $status New status.
	 * @param array<string, mixed> $extra Extra columns.
	 */
	public static function transition( int $cart_id, string $status, array $extra = array() ): void {
		if ( ! in_array( $status, Support::cart_statuses(), true ) ) {
			return;
		}
		$now  = Support::now_gmt();
		$data = array_merge(
			$extra,
			array(
				'cart_status' => $status,
				'updated_at'  => $now,
			)
		);
		if ( 'abandoned' === $status ) {
			$data['abandoned_at'] = $now;
		}
		if ( 'recovered' === $status ) {
			$data['recovered_at'] = $now;
		}
		if ( in_array( $status, array( 'cancelled', 'recovered', 'unrecovered', 'excluded' ), true ) ) {
			self::$closed_this_request = true;
			self::remember_closed_cart( true );
		}
		Database::update_cart( $cart_id, $data );
	}

	/**
	 * Remember that the last cart was closed so the next page cannot save it again.
	 *
	 * The flag stays until the shopper adds a product. Checkout reloads and empty
	 * carts do not count as a new cart.
	 *
	 * @param bool $closed Whether new carts are blocked.
	 */
	private static function remember_closed_cart( bool $closed ): void {
		if ( ! function_exists( 'WC' ) || ! WC()->session ) {
			return;
		}
		WC()->session->set( 'aiwc_cart_closed', $closed ? '1' : '' );
	}

	/**
	 * Whether a recovered or cancelled cart is still blocking a new row.
	 */
	private static function closed_cart_remembered(): bool {
		if ( ! function_exists( 'WC' ) || ! WC()->session ) {
			return false;
		}
		return '1' === (string) WC()->session->get( 'aiwc_cart_closed', '' );
	}

	/**
	 * After a cart is closed, keep WooCommerce from loading those products again.
	 *
	 * This runs only when the live cart is already empty.
	 */
	public static function persist_closed_session(): void {
		if ( ! self::$closed_this_request || ! function_exists( 'WC' ) || ! WC()->cart || ! WC()->session || ! WC()->cart->is_empty() ) {
			return;
		}
		WC()->session->set( 'cart', null );
		WC()->session->set( 'cart_totals', null );
		WC()->session->set( 'removed_cart_contents', null );
		if ( isset( WC()->cart->session ) && is_object( WC()->cart->session ) && method_exists( WC()->cart->session, 'persistent_cart_destroy' ) ) {
			WC()->cart->session->persistent_cart_destroy();
		}
	}

	/**
	 * Checkout page, Store API checkout, or the request that just created an order.
	 */
	private static function during_checkout(): bool {
		if ( self::order_just_placed() ) {
			return true;
		}
		if ( did_action( 'woocommerce_checkout_process' ) || did_action( 'woocommerce_before_checkout_process' ) ) {
			return true;
		}
		if ( did_action( 'woocommerce_store_api_checkout_update_order_meta' ) || did_action( 'woocommerce_store_api_checkout_order_processed' ) ) {
			return true;
		}
		if ( function_exists( 'is_checkout' ) && is_checkout() && ( ! function_exists( 'is_wc_endpoint_url' ) || ! is_wc_endpoint_url( 'order-received' ) ) ) {
			return true;
		}
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		return false !== strpos( $uri, '/wc/store/v1/checkout' ) || false !== strpos( $uri, '/wc/store/checkout' );
	}

	/**
	 * Whether the shopper changed a product or its quantity.
	 *
	 * Checkout recalculates totals without this changing. That must not restart the cart.
	 *
	 * @param array<string, mixed> $existing Saved cart.
	 * @param array<string, mixed> $snapshot Live cart snapshot.
	 */
	private static function lines_changed( array $existing, array $snapshot ): bool {
		$before = array();
		foreach ( self::contents( $existing )['items'] as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$before[] = absint( $item['product_id'] ?? 0 ) . ':' . absint( $item['variation_id'] ?? 0 ) . ':' . absint( $item['quantity'] ?? 0 );
		}
		$after = array();
		foreach ( $snapshot['items'] as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$after[] = absint( $item['product_id'] ?? 0 ) . ':' . absint( $item['variation_id'] ?? 0 ) . ':' . absint( $item['quantity'] ?? 0 );
		}
		sort( $before );
		sort( $after );
		return $before !== $after;
	}

	/**
	 * Current cart snapshot. Product prices are display data only.
	 *
	 * @return array<string, mixed>
	 */
	public static function snapshot(): array {
		$items = array();
		foreach ( WC()->cart->get_cart() as $item ) {
			$product = $item['data'] ?? null;
			if ( ! $product instanceof \WC_Product ) {
				continue;
			}
			$product_id   = (int) ( $item['product_id'] ?? 0 );
			$variation_id = (int) ( $item['variation_id'] ?? 0 );
			$image_id     = (int) $product->get_image_id();
			$variation    = array();
			if ( isset( $item['variation'] ) && is_array( $item['variation'] ) ) {
				foreach ( $item['variation'] as $key => $value ) {
					$variation[ sanitize_key( (string) $key ) ] = sanitize_text_field( (string) $value );
				}
			}
			$items[] = array(
				'product_id'   => $product_id,
				'variation_id' => $variation_id,
				'quantity'     => max( 1, (int) ( $item['quantity'] ?? 1 ) ),
				'name'         => $product->get_name(),
				'variation'    => $variation,
				'line_total'   => wc_format_decimal( $item['line_total'] ?? 0, 2 ),
				'price'        => wc_format_decimal( (string) $product->get_price(), 2 ),
				'image'        => $image_id ? (string) wp_get_attachment_image_url( $image_id, 'thumbnail' ) : '',
				'url'          => (string) get_permalink( $product_id ),
			);
		}

		return array(
			'items'    => $items,
			'subtotal' => wc_format_decimal( WC()->cart->get_subtotal(), 2 ),
			'discount' => wc_format_decimal( WC()->cart->get_discount_total(), 2 ),
			'total'    => wc_format_decimal( WC()->cart->get_total( 'edit' ), 2 ),
			'currency' => get_woocommerce_currency(),
		);
	}

	/**
	 * Decode stored cart contents.
	 *
	 * @param array<string, mixed> $cart Cart row.
	 * @return array<string, mixed>
	 */
	public static function contents( array $cart ): array {
		$decoded = Support::json_decode( (string) ( $cart['cart_contents'] ?? '' ) );
		if ( empty( $decoded['items'] ) || ! is_array( $decoded['items'] ) ) {
			$decoded['items'] = array();
		}
		return $decoded;
	}

	/**
	 * A logged-in admin or customer must not replace a guest cart's contact details.
	 *
	 * Opening a recovery link while logged in fills checkout with that account.
	 * The guest row keeps the name, email, and phone captured at checkout.
	 *
	 * @param array<string, mixed>      $row Fields about to be saved.
	 * @param array<string, mixed>|null $existing Cart already stored for this session.
	 * @return array<string, mixed>
	 */
	private static function keep_guest_contact( array $row, ?array $existing ): array {
		if ( ! $existing || (int) ( $existing['customer_id'] ?? 0 ) > 0 || ! is_user_logged_in() ) {
			return $row;
		}
		unset( $row['customer_email'], $row['customer_phone'], $row['customer_name'], $row['consent_email'] );
		$row['customer_id'] = 0;
		return $row;
	}

	/**
	 * Save the name, email, and phone a guest typed on checkout.
	 *
	 * This does not start a cart and does not move the abandonment clock.
	 * The open cart must already exist from adding a product.
	 *
	 * @param string $email Email.
	 * @param string $first First name.
	 * @param string $last Last name.
	 * @param string $phone Phone.
	 */
	public static function capture_guest_checkout( string $email, string $first, string $last, string $phone ): bool {
		if ( is_user_logged_in() || ! self::tracking_allowed() ) {
			return false;
		}
		if ( ! function_exists( 'WC' ) || ! WC()->session ) {
			return false;
		}

		$token = (string) WC()->session->get( 'aiwc_cart_token', '' );
		if ( '' === $token ) {
			return false;
		}
		$existing = Database::get_cart_by_token( $token );
		if ( ! $existing || in_array( (string) $existing['cart_status'], array( 'recovered', 'unrecovered', 'cancelled', 'excluded' ), true ) ) {
			return false;
		}

		$email = sanitize_email( $email );
		$name  = sanitize_text_field( trim( $first . ' ' . $last ) );
		$phone = PhoneNumber::normalize( $phone );
		$row   = array(
			'updated_at' => Support::now_gmt(),
		);
		if ( is_email( $email ) ) {
			$row['customer_email'] = $email;
			$row['consent_email']  = 1;
		}
		if ( '' !== $name ) {
			$row['customer_name'] = $name;
		}
		if ( '' !== $phone ) {
			$row['customer_phone'] = $phone;
		}
		if ( count( $row ) < 2 ) {
			return false;
		}

		$same_email = ! isset( $row['customer_email'] ) || $row['customer_email'] === (string) $existing['customer_email'];
		$same_name  = ! isset( $row['customer_name'] ) || $row['customer_name'] === (string) $existing['customer_name'];
		$same_phone = ! isset( $row['customer_phone'] ) || $row['customer_phone'] === (string) $existing['customer_phone'];
		if ( $same_email && $same_name && $same_phone ) {
			return false;
		}

		$id = (int) $existing['id'];
		Database::update_cart( $id, $row );
		if ( ! $same_email || ! $same_phone ) {
			Database::insert_event( $id, 'customer_identified', array( 'source' => 'guest-checkout' ) );
		}
		if ( isset( $row['customer_email'] ) && '' === (string) $existing['customer_email'] ) {
			RecoveryScheduler::schedule_next_email( $id );
		}
		return true;
	}

	/**
	 * Whether this request should be tracked.
	 */
	private static function tracking_allowed(): bool {
		if ( ! Settings::is_yes( 'enabled' ) || ! Settings::is_yes( 'track_carts' ) ) {
			return false;
		}
		if ( is_user_logged_in() ) {
			return Settings::is_yes( 'track_logged_in' );
		}
		return Settings::is_yes( 'track_guests' );
	}
}
