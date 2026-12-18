<?php
/**
 * Reads customer details that the shopper has already provided.
 *
 * The plugin does not fingerprint visitors. A guest stays anonymous until an
 * email or phone is entered at checkout, or until they are logged in.
 *
 * @package AiWooCartRecovery
 */

namespace AiWooCartRecovery;

defined( 'ABSPATH' ) || exit;

/**
 * Builds a contact snapshot from WooCommerce customer data.
 */
class CustomerIdentifier {

	/**
	 * Identity for the logged-in customer, when tracking allows it.
	 *
	 * @return array<string, mixed>
	 */
	public static function from_current_user(): array {
		if ( ! is_user_logged_in() ) {
			return self::blank();
		}

		$user = wp_get_current_user();
		$name = trim( $user->first_name . ' ' . $user->last_name );
		if ( '' === $name ) {
			$name = $user->display_name;
		}

		$phone = '';
		if ( function_exists( 'wc_get_customer' ) ) {
			$customer = new \WC_Customer( $user->ID );
			$phone    = (string) $customer->get_billing_phone();
			if ( '' === $name ) {
				$name = trim( $customer->get_billing_first_name() . ' ' . $customer->get_billing_last_name() );
			}
		}

		$identity = array(
			'customer_id'   => (int) $user->ID,
			'email'         => sanitize_email( (string) $user->user_email ),
			'phone'         => PhoneNumber::normalize( $phone ),
			'name'          => sanitize_text_field( $name ),
			'consent_email' => is_email( (string) $user->user_email ) ? 1 : 0,
		);

		return $identity;
	}

	/**
	 * Identity from a classic checkout field array.
	 *
	 * @param array<string, mixed> $data Posted checkout fields.
	 * @return array<string, mixed>
	 */
	public static function from_checkout_array( array $data ): array {
		$email = sanitize_email( (string) ( $data['billing_email'] ?? '' ) );
		$phone = PhoneNumber::normalize( (string) ( $data['billing_phone'] ?? '' ) );
		$name  = trim(
			sanitize_text_field( (string) ( $data['billing_first_name'] ?? '' ) ) . ' ' .
			sanitize_text_field( (string) ( $data['billing_last_name'] ?? '' ) )
		);

		$identity = array(
			'customer_id'   => get_current_user_id(),
			'email'         => is_email( $email ) ? $email : '',
			'phone'         => $phone,
			'name'          => $name,
			'consent_email' => is_email( $email ) ? 1 : 0,
		);

		return $identity;
	}

	/**
	 * Identity from a Store API customer update.
	 *
	 * Checkout Blocks persist the shopper through WC_Customer before the order
	 * exists. An email address is enough to send a recovery email.
	 *
	 * @param \WC_Customer         $customer Customer.
	 * @param array<string, mixed> $additional Additional checkout fields.
	 * @return array<string, mixed>
	 */
	public static function from_customer( \WC_Customer $customer, array $additional = array() ): array {
		unset( $additional );
		$email = sanitize_email( (string) $customer->get_billing_email() );
		$name  = trim( $customer->get_billing_first_name() . ' ' . $customer->get_billing_last_name() );

		$identity = array(
			'customer_id'   => (int) $customer->get_id(),
			'email'         => is_email( $email ) ? $email : '',
			'phone'         => PhoneNumber::normalize( (string) $customer->get_billing_phone() ),
			'name'          => sanitize_text_field( $name ),
			'consent_email' => is_email( $email ) ? 1 : 0,
		);

		return $identity;
	}

	/**
	 * Empty identity.
	 *
	 * @return array<string, mixed>
	 */
	public static function blank(): array {
		return array(
			'customer_id'   => 0,
			'email'         => '',
			'phone'         => '',
			'name'          => '',
			'consent_email' => null,
		);
	}

	/**
	 * Merge two identities. Explicit consent and non-empty contact win.
	 *
	 * @param array<string, mixed> $base Existing identity.
	 * @param array<string, mixed> $extra Newer identity.
	 * @return array<string, mixed>
	 */
	public static function merge( array $base, array $extra ): array {
		$merged = $base;
		foreach ( array( 'customer_id' ) as $key ) {
			if ( ! empty( $extra[ $key ] ) ) {
				$merged[ $key ] = (int) $extra[ $key ];
			}
		}
		foreach ( array( 'email', 'phone', 'name' ) as $key ) {
			if ( ! empty( $extra[ $key ] ) ) {
				$merged[ $key ] = $extra[ $key ];
			}
		}
		if ( array_key_exists( 'consent_email', $extra ) && null !== $extra['consent_email'] ) {
			$merged['consent_email'] = (int) $extra['consent_email'];
		}
		return $merged;
	}
}
