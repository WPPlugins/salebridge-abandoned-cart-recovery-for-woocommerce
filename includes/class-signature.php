<?php
/**
 * HMAC signatures for unsubscribe links.
 *
 * @package AiWooCartRecovery
 */

namespace AiWooCartRecovery;

defined( 'ABSPATH' ) || exit;

/**
 * Signature helper. The salt is injected so tests do not need WordPress.
 */
class Signature {

	/**
	 * Sign a payload.
	 *
	 * @param string $payload Payload.
	 * @param string $salt    Secret salt.
	 */
	public static function sign( string $payload, string $salt ): string {
		return hash_hmac( 'sha256', $payload, $salt );
	}

	/**
	 * Verify a payload signature.
	 *
	 * @param string $payload Payload.
	 * @param string $signature Presented signature.
	 * @param string $salt Secret salt.
	 */
	public static function verify( string $payload, string $signature, string $salt ): bool {
		if ( '' === $signature || '' === $salt ) {
			return false;
		}

		return hash_equals( self::sign( $payload, $salt ), $signature );
	}
}
