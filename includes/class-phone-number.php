<?php
/**
 * Phone number normalisation.
 *
 * @package AiWooCartRecovery
 */

namespace AiWooCartRecovery;

defined( 'ABSPATH' ) || exit;

/**
 * Normalises phone numbers to E.164-style strings.
 *
 * Country codes are not guessed. A number is accepted when it contains 8 to 15
 * digits. A leading plus is preserved in the stored form.
 */
class PhoneNumber {

	/**
	 * Normalise a phone number.
	 *
	 * @param string $phone Raw phone number.
	 * @return string E.164-style number, or an empty string when invalid.
	 */
	public static function normalize( string $phone ): string {
		$phone  = trim( $phone );
		$digits = preg_replace( '/\D+/', '', $phone );

		if ( ! is_string( $digits ) ) {
			return '';
		}

		$length = strlen( $digits );
		if ( $length < 8 || $length > 15 ) {
			return '';
		}

		return '+' . $digits;
	}

	/**
	 * Digits-only form of a stored phone number.
	 *
	 * @param string $phone Raw or normalised phone number.
	 */
	public static function digits( string $phone ): string {
		$normalized = self::normalize( $phone );
		if ( '' === $normalized ) {
			return '';
		}

		return ltrim( $normalized, '+' );
	}
}
