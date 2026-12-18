<?php
/**
 * Recovery links.
 *
 * The URL contains a random token. Only its SHA-256 hash is stored. Restoring
 * the cart uses current WooCommerce prices and stock, never prices from the URL.
 *
 * @package AiWooCartRecovery
 */

namespace AiWooCartRecovery;

defined( 'ABSPATH' ) || exit;

/**
 * Creates, validates, and restores recovery links.
 */
class RecoveryLink {

	/**
	 * Listen for the recovery and unsubscribe query arguments.
	 */
	public function init(): void {
		add_action( 'init', array( $this, 'clear_guest_login' ), 1 );
		add_action( 'template_redirect', array( $this, 'handle_request' ), 1 );
	}

	/**
	 * Drop the old cookie that showed a logged-in admin or customer as a guest.
	 */
	public function clear_guest_login(): void {
		if ( empty( $_COOKIE['aiwc_as_guest'] ) ) {
			return;
		}
		$this->clear_guest_view();
	}

	/**
	 * Create a token, store its hash on the recovery log, and return the URL.
	 *
	 * @param int $log_id Recovery log ID.
	 */
	public function url_for_log( int $log_id ): string {
		$token = Token::generate();
		Database::update_recovery_log(
			$log_id,
			array( 'recovery_token' => Token::hash( $token ) )
		);
		return add_query_arg( 'aiwc_recover', rawurlencode( $token ), home_url( '/' ) );
	}

	/**
	 * Signed unsubscribe URL for one cart and email.
	 *
	 * @param int    $cart_id Cart ID.
	 * @param string $email Email address.
	 */
	public function unsubscribe_url( int $cart_id, string $email ): string {
		$email   = strtolower( sanitize_email( $email ) );
		$payload = $email . '|' . $cart_id;
		$sig     = Signature::sign( $payload, wp_salt( 'auth' ) );
		return add_query_arg(
			array(
				'aiwc_unsubscribe' => 1,
				'cart'             => $cart_id,
				'email'            => rawurlencode( $email ),
				'sig'              => $sig,
			),
			home_url( '/' )
		);
	}

	/**
	 * Handle a recovery click or an unsubscribe request.
	 */
	public function handle_request(): void {
		if ( isset( $_GET['aiwc_unsubscribe'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$this->unsubscribe();
			return;
		}
		if ( empty( $_GET['aiwc_recover'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		if ( ! Settings::is_yes( 'recovery_links_enabled' ) ) {
			return;
		}

		if ( Support::too_many( 'recover|' . Support::client_hash(), 30, HOUR_IN_SECONDS ) ) {
			wc_add_notice( __( 'Please wait a moment and try that recovery link again.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), 'error' );
			wp_safe_redirect( wc_get_cart_url() );
			exit;
		}

		$token = sanitize_text_field( wp_unslash( $_GET['aiwc_recover'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$log   = $this->valid_log( $token );
		if ( ! $log ) {
			wc_add_notice( __( 'This recovery link is invalid or has expired.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), 'error' );
			wp_safe_redirect( wc_get_cart_url() );
			exit;
		}

		$cart = Database::get_cart( (int) $log['cart_id'] );
		if ( ! $cart ) {
			wc_add_notice( __( 'This recovery link is invalid or has expired.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), 'error' );
			wp_safe_redirect( wc_get_cart_url() );
			exit;
		}

		if ( $this->already_ordered( $cart ) ) {
			$this->stop_recovered_cart( $cart );
			wc_add_notice( __( 'This cart has already been ordered, so those products were not added again.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), 'notice' );
			wp_safe_redirect( function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : home_url( '/' ) );
			exit;
		}

		if ( $this->already_cleared( $cart ) ) {
			$this->forget_cart( $cart );
			wc_add_notice( __( 'This cart was cleared, so those products were not added again.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), 'notice' );
			wp_safe_redirect( function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : home_url( '/' ) );
			exit;
		}

		if ( empty( $log['clicked_at'] ) ) {
			Database::update_recovery_log(
				(int) $log['id'],
				array(
					'clicked_at' => Support::now_gmt(),
					'status'     => 'converted' === $log['status'] ? 'converted' : 'clicked',
				)
			);
			Database::insert_event( (int) $cart['id'], 'recovery_link_clicked', array( 'log_id' => (int) $log['id'] ) );
		}

		$this->remember( $token, (int) $log['id'], (string) $cart['cart_token'] );
		$result = $this->restore( $cart );
		$this->fill_checkout_customer( $cart );
		if ( ! empty( $log['coupon_code'] ) ) {
			$this->apply_coupon( (string) $log['coupon_code'], $cart );
		}

		if ( $result['restored'] < 1 ) {
			wc_add_notice( __( 'The products in that cart are no longer available.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), 'notice' );
		} elseif ( ! empty( $result['missing'] ) ) {
			wc_add_notice(
				sprintf(
					/* translators: %s: product names */
					__( 'Some products could not be restored: %s', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
					implode( ', ', $result['missing'] )
				),
				'notice'
			);
		}

		$target = function_exists( 'wc_get_checkout_url' ) ? wc_get_checkout_url() : home_url( '/' );
		wp_safe_redirect( $target );
		exit;
	}

	/**
	 * Whether this recovery cart already has an order.
	 *
	 * A later click must not put the same products back or start another order.
	 *
	 * @param array<string, mixed> $cart Cart row.
	 */
	private function already_ordered( array $cart ): bool {
		if ( 'recovered' === (string) $cart['cart_status'] || (int) ( $cart['recovery_order_id'] ?? 0 ) > 0 ) {
			return true;
		}
		$cart_id = (int) $cart['id'];
		return OrderTracker::cart_has_open_order( $cart_id ) || OrderTracker::cart_has_paid_order( $cart_id );
	}

	/**
	 * Whether the shopper already removed this cart, so the email must not restore it.
	 *
	 * @param array<string, mixed> $cart Cart row.
	 */
	private function already_cleared( array $cart ): bool {
		$status = (string) $cart['cart_status'];
		if ( in_array( $status, array( 'cancelled', 'excluded' ), true ) ) {
			return true;
		}
		return empty( CartManager::contents( $cart )['items'] );
	}

	/**
	 * Drop the recovery session after the shopper has cleared the cart.
	 *
	 * @param array<string, mixed> $cart Cart row.
	 */
	private function forget_cart( array $cart ): void {
		$cart_id = (int) $cart['id'];
		if ( ! in_array( (string) $cart['cart_status'], array( 'cancelled', 'excluded', 'recovered' ), true ) ) {
			CartManager::transition( $cart_id, 'cancelled' );
			RecoveryScheduler::cancel_cart( $cart_id );
		}
		if ( function_exists( 'WC' ) && WC()->session ) {
			$token = (string) WC()->session->get( 'aiwc_cart_token', '' );
			if ( '' !== $token && $token === (string) $cart['cart_token'] ) {
				WC()->session->set( 'aiwc_cart_token', '' );
			}
			WC()->session->set( 'aiwc_recovery_log_id', 0 );
		}
		self::clear_recovery_cookie();
	}

	/**
	 * Remove the recovery cookie so a later visit does not restore this cart.
	 */
	public static function clear_recovery_cookie(): void {
		setcookie(
			'aiwc_recovery',
			'',
			array(
				'expires'  => time() - DAY_IN_SECONDS,
				'path'     => COOKIEPATH ? COOKIEPATH : '/',
				'domain'   => COOKIE_DOMAIN,
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
		unset( $_COOKIE['aiwc_recovery'] );
	}

	/**
	 * Keep a recovered cart closed when its email link is opened again.
	 *
	 * @param array<string, mixed> $cart Cart row.
	 */
	private function stop_recovered_cart( array $cart ): void {
		$cart_id = (int) $cart['id'];
		OrderTracker::mark_placed_from_cart( $cart_id );
		RecoveryScheduler::cancel_cart( $cart_id );
		if ( function_exists( 'wc_load_cart' ) ) {
			wc_load_cart();
		}
		if ( ! function_exists( 'WC' ) || ! WC()->session ) {
			return;
		}
		$token = (string) WC()->session->get( 'aiwc_cart_token', '' );
		if ( '' !== $token && $token === (string) $cart['cart_token'] ) {
			WC()->session->set( 'aiwc_cart_token', '' );
		}
		WC()->session->set( 'aiwc_recovery_log_id', 0 );
	}

	/**
	 * Validate a raw token against hash and expiry.
	 *
	 * @param string $token Raw token.
	 * @return array<string, mixed>|null
	 */
	private function valid_log( string $token ): ?array {
		if ( ! preg_match( '/^[a-f0-9]{64}$/', $token ) ) {
			return null;
		}
		$log = Database::get_recovery_log_by_hash( Token::hash( $token ) );
		if ( ! $log ) {
			return null;
		}
		$stamp = (string) ( $log['sent_at'] ? $log['sent_at'] : $log['created_at'] );
		$time  = strtotime( $stamp . ' UTC' );
		$days  = absint( Settings::get( 'recovery_link_days', 14 ) );
		if ( false === $time || $time < ( time() - ( $days * DAY_IN_SECONDS ) ) ) {
			return null;
		}
		return $log;
	}

	/**
	 * Restore products through the WooCommerce cart API.
	 *
	 * @param array<string, mixed> $cart Cart row.
	 * @return array{restored: int, missing: string[]}
	 */
	private function restore( array $cart ): array {
		if ( function_exists( 'wc_load_cart' ) ) {
			wc_load_cart();
		}
		if ( ! WC()->cart ) {
			return array(
				'restored' => 0,
				'missing'  => array(),
			);
		}

		$restored = 0;
		$missing  = array();
		CartManager::suspend( true );
		try {
			WC()->cart->empty_cart();
			foreach ( CartManager::contents( $cart )['items'] as $item ) {
				$product_id   = absint( $item['product_id'] ?? 0 );
				$variation_id = absint( $item['variation_id'] ?? 0 );
				$quantity     = max( 1, absint( $item['quantity'] ?? 1 ) );
				$product      = wc_get_product( $variation_id > 0 ? $variation_id : $product_id );
				$name         = sanitize_text_field( (string) ( $item['name'] ?? '' ) );
				if ( ! $product instanceof \WC_Product || ! $product->is_purchasable() || ! $product->is_in_stock() ) {
					$missing[] = $name;
					continue;
				}
				$variation = isset( $item['variation'] ) && is_array( $item['variation'] ) ? $item['variation'] : array();
				$key       = WC()->cart->add_to_cart( $product_id, $quantity, $variation_id, $variation );
				if ( $key ) {
					++$restored;
				} else {
					$missing[] = $name;
				}
			}
			WC()->cart->calculate_totals();
			CartManager::sync( 'cart', array(), 'restore' );
		} finally {
			CartManager::suspend( false );
		}

		return array(
			'restored' => $restored,
			'missing'  => $missing,
		);
	}

	/**
	 * Put this cart's guest name, email, and phone on checkout for a real guest.
	 *
	 * @param array<string, mixed> $cart Cart row.
	 */
	private function fill_checkout_customer( array $cart ): void {
		if ( (int) ( $cart['customer_id'] ?? 0 ) > 0 || ! function_exists( 'WC' ) || ! WC()->customer ) {
			return;
		}
		if ( (int) WC()->customer->get_id() > 0 ) {
			return;
		}
		$name  = trim( (string) ( $cart['customer_name'] ?? '' ) );
		$parts = preg_split( '/\s+/', $name, 2 );
		$first = sanitize_text_field( (string) ( $parts[0] ?? '' ) );
		$last  = sanitize_text_field( (string) ( $parts[1] ?? '' ) );
		$email = sanitize_email( (string) ( $cart['customer_email'] ?? '' ) );
		$phone = sanitize_text_field( (string) ( $cart['customer_phone'] ?? '' ) );

		foreach ( array( 'billing', 'shipping' ) as $type ) {
			if ( '' !== $first ) {
				WC()->customer->{"set_{$type}_first_name"}( $first );
			}
			if ( '' !== $last ) {
				WC()->customer->{"set_{$type}_last_name"}( $last );
			}
		}
		if ( is_email( $email ) ) {
			WC()->customer->set_billing_email( $email );
		}
		if ( '' !== $phone ) {
			WC()->customer->set_billing_phone( $phone );
			WC()->customer->set_shipping_phone( $phone );
		}
		WC()->customer->save();
	}

	/**
	 * Remove the old guest-view cookie.
	 */
	private function clear_guest_view(): void {
		$this->guest_cookie( '', time() - DAY_IN_SECONDS );
	}

	/**
	 * Write the guest-view cookie.
	 *
	 * @param string $value Cookie value.
	 * @param int    $expires Unix time.
	 */
	private function guest_cookie( string $value, int $expires ): void {
		setcookie(
			'aiwc_as_guest',
			$value,
			array(
				'expires'  => $expires,
				'path'     => COOKIEPATH ? COOKIEPATH : '/',
				'domain'   => COOKIE_DOMAIN,
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
		if ( '' === $value ) {
			unset( $_COOKIE['aiwc_as_guest'] );
		} else {
			$_COOKIE['aiwc_as_guest'] = $value;
		}
	}

	/**
	 * Apply a coupon only when WooCommerce still considers it valid.
	 *
	 * @param string               $code Coupon code.
	 * @param array<string, mixed> $cart Cart row.
	 */
	private function apply_coupon( string $code, array $cart ): void {
		$code = wc_format_coupon_code( $code );
		if ( '' === $code || ! WC()->cart ) {
			return;
		}
		$coupon = new \WC_Coupon( $code );
		if ( $coupon->get_id() < 1 || $coupon->get_date_expires() && $coupon->get_date_expires()->getTimestamp() < time() ) {
			wc_add_notice( __( 'The recovery coupon on this link has expired.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), 'notice' );
			return;
		}
		WC()->cart->apply_coupon( $code );
	}

	/**
	 * Remember the recovery in the session and a functional cookie.
	 *
	 * @param string $token Raw token.
	 * @param int    $log_id Recovery log ID.
	 * @param string $cart_token Cart token.
	 */
	private function remember( string $token, int $log_id, string $cart_token ): void {
		if ( function_exists( 'wc_load_cart' ) ) {
			wc_load_cart();
		}
		if ( WC()->session ) {
			WC()->session->set( 'aiwc_recovery_log_id', $log_id );
			if ( '' !== $cart_token ) {
				WC()->session->set( 'aiwc_cart_token', $cart_token );
			}
		}
		$days = absint( Settings::get( 'recovery_link_days', 14 ) );
		setcookie(
			'aiwc_recovery',
			$token,
			array(
				'expires'  => time() + ( $days * DAY_IN_SECONDS ),
				'path'     => COOKIEPATH ? COOKIEPATH : '/',
				'domain'   => COOKIE_DOMAIN,
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
	}

	/**
	 * Process an unsubscribe link.
	 */
	private function unsubscribe(): void {
		$cart_id = isset( $_GET['cart'] ) ? absint( wp_unslash( $_GET['cart'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$email   = isset( $_GET['email'] ) ? sanitize_email( wp_unslash( (string) $_GET['email'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$sig     = isset( $_GET['sig'] ) ? sanitize_text_field( wp_unslash( $_GET['sig'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$payload = strtolower( $email ) . '|' . $cart_id;

		if ( ! is_email( $email ) || ! Signature::verify( $payload, $sig, wp_salt( 'auth' ) ) ) {
			wp_safe_redirect( home_url( '/' ) );
			exit;
		}

		Database::suppress( 'email', strtolower( $email ) );
		$ids = Database::revoke_email_consent( $email );
		foreach ( $ids as $id ) {
			RecoveryScheduler::cancel_cart( $id );
			Database::insert_event( $id, 'unsubscribed', array() );
		}
		wp_die(
			esc_html__( 'You will no longer receive abandoned cart emails from this store.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
			esc_html__( 'Unsubscribed', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
			array( 'response' => 200 )
		);
	}
}
