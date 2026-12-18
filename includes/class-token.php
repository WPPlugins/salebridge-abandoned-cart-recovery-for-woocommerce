<?php
/**
 * Cryptographically secure recovery tokens.
 *
 * The raw token is only placed in the recovery URL. The database stores a
 * SHA-256 hash so a database export cannot be replayed as a working link.
 *
 * @package AiWooCartRecovery
 */

namespace AiWooCartRecovery;

defined( 'ABSPATH' ) || exit;

/**
 * Token helper. Pure PHP so it can be unit tested without WordPress.
 */
class Token {

	/**
	 * Generate a 256-bit token encoded as hexadecimal.
	 */
	public static function generate(): string {
		return bin2hex( random_bytes( 32 ) );
	}

	/**
	 * Hash a raw token for storage.
	 *
	 * @param string $token Raw token.
	 */
	public static function hash( string $token ): string {
		return hash( 'sha256', $token );
	}

	/**
	 * Compare a raw token with a stored hash.
	 *
	 * @param string $token Raw token.
	 * @param string $hash  Stored hash.
	 */
	public static function matches( string $token, string $hash ): bool {
		if ( '' === $token || '' === $hash ) {
			return false;
		}

		return hash_equals( $hash, self::hash( $token ) );
	}
}
