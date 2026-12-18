<?php
/**
 * Shared formatting and request helpers.
 *
 * @package AiWooCartRecovery
 */

namespace AiWooCartRecovery;

defined( 'ABSPATH' ) || exit;

/**
 * Small shared utilities that depend on WordPress.
 */
class Support {

	const GROUP = 'sbcr-cart-recovery';

	/**
	 * Current UTC timestamp as MySQL datetime.
	 */
	public static function now_gmt(): string {
		return gmdate( 'Y-m-d H:i:s' );
	}

	/**
	 * Format a stored UTC datetime for the WordPress site timezone.
	 *
	 * @param string $gmt UTC datetime.
	 */
	public static function format_gmt( string $gmt ): string {
		if ( '' === $gmt || '0000-00-00 00:00:00' === $gmt ) {
			return '—';
		}

		$timestamp = strtotime( $gmt . ' UTC' );
		if ( false === $timestamp ) {
			return '—';
		}

		$format = trim( (string) get_option( 'date_format' ) . ' ' . (string) get_option( 'time_format' ) );
		return wp_date( $format, $timestamp );
	}

	/**
	 * Mask a secret so the full value is never rendered again.
	 *
	 * @param string $secret Stored secret.
	 */
	public static function mask_secret( string $secret ): string {
		$secret = trim( $secret );
		if ( '' === $secret ) {
			return '';
		}
		$tail = substr( $secret, -4 );
		return str_repeat( '•', 8 ) . $tail;
	}

	/**
	 * Encode JSON for storage.
	 *
	 * @param mixed $value Value.
	 */
	public static function json_encode( $value ): string {
		$encoded = wp_json_encode( $value );
		return is_string( $encoded ) ? $encoded : '{}';
	}

	/**
	 * Decode JSON stored by the plugin.
	 *
	 * @param string $json JSON string.
	 * @return array<string, mixed>|array<int, mixed>
	 */
	public static function json_decode( string $json ): array {
		if ( '' === $json ) {
			return array();
		}
		$decoded = json_decode( $json, true );
		return is_array( $decoded ) ? $decoded : array();
	}

	/**
	 * Redact email addresses inside a log message.
	 *
	 * @param string $message Message.
	 */
	public static function redact( string $message ): string {
		$message = preg_replace( '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', '[email]', $message );
		$message = preg_replace( '/\+\d{8,15}/', '[phone]', (string) $message );
		$message = preg_replace( '/\b(sk-|Bearer\s+)[A-Za-z0-9_\-]{8,}/i', '$1[redacted]', (string) $message );
		return (string) $message;
	}

	/**
	 * Short-lived rate limit. The bucket must already be non-sensitive.
	 *
	 * @param string $bucket Bucket name.
	 * @param int    $limit  Maximum hits.
	 * @param int    $window Window in seconds.
	 */
	public static function too_many( string $bucket, int $limit, int $window ): bool {
		$key   = 'sbcr_rl_' . md5( $bucket );
		$count = (int) get_transient( $key );
		if ( $count >= $limit ) {
			return true;
		}
		set_transient( $key, $count + 1, $window );
		return false;
	}

	/**
	 * Hash the client address with the site salt. The raw address is not stored.
	 */
	public static function client_hash(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
		return hash( 'sha256', $ip . '|' . wp_salt( 'auth' ) );
	}

	/**
	 * Resolve a dashboard date range to UTC bounds.
	 *
	 * @return array{start: string, end: string, key: string}
	 */
	public static function date_range_from_request(): array {
		$key = isset( $_GET['range'] ) ? sanitize_key( wp_unslash( $_GET['range'] ) ) : '30'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! in_array( $key, array( 'today', '7', '30', '90', 'custom' ), true ) ) {
			$key = '30';
		}

		$tz    = wp_timezone();
		$now   = new \DateTimeImmutable( 'now', $tz );
		$end   = $now->setTime( 23, 59, 59 );
		$start = $now->setTime( 0, 0, 0 );

		if ( 'today' === $key ) {
			$start = $now->setTime( 0, 0, 0 );
		} elseif ( '7' === $key ) {
			$start = $now->modify( '-6 days' )->setTime( 0, 0, 0 );
		} elseif ( '90' === $key ) {
			$start = $now->modify( '-89 days' )->setTime( 0, 0, 0 );
		} elseif ( 'custom' === $key ) {
			$start_raw = isset( $_GET['start'] ) ? sanitize_text_field( wp_unslash( $_GET['start'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$end_raw   = isset( $_GET['end'] ) ? sanitize_text_field( wp_unslash( $_GET['end'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$start_obj = \DateTimeImmutable::createFromFormat( '!Y-m-d', $start_raw, $tz );
			$end_obj   = \DateTimeImmutable::createFromFormat( '!Y-m-d', $end_raw, $tz );
			if ( $start_obj instanceof \DateTimeImmutable && $end_obj instanceof \DateTimeImmutable ) {
				$start = $start_obj->setTime( 0, 0, 0 );
				$end   = $end_obj->setTime( 23, 59, 59 );
				if ( $end < $start ) {
					$end = $start->setTime( 23, 59, 59 );
				}
			}
		} else {
			$key   = '30';
			$start = $now->modify( '-29 days' )->setTime( 0, 0, 0 );
		}

		$utc = new \DateTimeZone( 'UTC' );

		return array(
			'key'   => $key,
			'start' => $start->setTimezone( $utc )->format( 'Y-m-d H:i:s' ),
			'end'   => $end->setTimezone( $utc )->format( 'Y-m-d H:i:s' ),
		);
	}

	/**
	 * Format a stored amount with the cart currency.
	 *
	 * @param float|string $amount Amount.
	 * @param string       $currency Currency code.
	 */
	public static function price( $amount, string $currency ): string {
		if ( function_exists( 'wc_price' ) ) {
			return wp_kses_post( wc_price( (float) $amount, array( 'currency' => $currency ) ) );
		}

		return esc_html( number_format( (float) $amount, 2 ) . ' ' . $currency );
	}

	/**
	 * Original price struck through, then the price after the recovery coupon.
	 *
	 * @param \WC_Order $order Recovered order.
	 */
	public static function coupon_price_html( \WC_Order $order ): string {
		$discount = (float) $order->get_discount_total() + (float) $order->get_discount_tax();
		if ( $discount <= 0 ) {
			return '';
		}
		$currency = $order->get_currency();
		$paid     = (float) $order->get_total();
		$original = $paid + $discount;
		return '<span class="aiwc-price"><del class="aiwc-price-was">' . self::price( $original, $currency ) . '</del> <span class="aiwc-price-now">' . self::price( $paid, $currency ) . '</span></span>';
	}

	/**
	 * Capability required to manage the plugin.
	 */
	public static function capability(): string {
		return class_exists( 'WooCommerce' ) ? 'manage_woocommerce' : 'manage_options';
	}

	/**
	 * Whether the current user may manage the plugin.
	 */
	public static function can_manage(): bool {
		return current_user_can( self::capability() );
	}

	/**
	 * Cart statuses accepted by the database.
	 *
	 * @return string[]
	 */
	public static function cart_statuses(): array {
		return array( 'active', 'pending', 'abandoned', 'recovery_started', 'recovered', 'unrecovered', 'cancelled', 'excluded' );
	}

	/**
	 * Recovery log statuses.
	 *
	 * @return string[]
	 */
	public static function log_statuses(): array {
		return array( 'pending', 'processing', 'sent', 'failed', 'clicked', 'converted', 'cancelled' );
	}
}
