<?php
/**
 * Validates structured recovery-message payloads.
 *
 * A payload can recommend a message and a discount. It cannot authorise a
 * coupon, invent a code, or inject markup. Business rules are applied later
 * by CouponPolicy.
 *
 * @package AiWooCartRecovery
 */

namespace AiWooCartRecovery;

defined( 'ABSPATH' ) || exit;

/**
 * Pure validator for recovery-message JSON payloads.
 */
class MessageValidator {

	/**
	 * Allowed strategy labels.
	 *
	 * @var string[]
	 */
	private const STRATEGIES = array(
		'product_benefits',
		'reassurance',
		'support',
		'incentive',
	);

	/**
	 * Validate and normalise a message payload.
	 *
	 * @param mixed                $raw    Decoded JSON.
	 * @param array<string, mixed> $limits Admin limits. Keys: max_percent (float).
	 * @return array{valid: bool, errors: string[], data: array<string, mixed>}
	 */
	public static function validate( $raw, array $limits = array() ): array {
		$errors = array();

		if ( ! is_array( $raw ) ) {
			return array(
				'valid'  => false,
				'errors' => array( 'response_not_object' ),
				'data'   => self::empty_data(),
			);
		}

		$strategy = isset( $raw['strategy'] ) ? strtolower( trim( (string) $raw['strategy'] ) ) : '';
		if ( ! in_array( $strategy, self::STRATEGIES, true ) ) {
			$strategy = 'product_benefits';
		}

		$subject = self::single_line( (string) ( $raw['email_subject'] ?? '' ) );
		if ( strlen( $subject ) < 3 || strlen( $subject ) > 140 ) {
			$errors[] = 'invalid_subject';
		}

		$body = self::plain_text( (string) ( $raw['email_body'] ?? '' ), 5000 );
		if ( strlen( $body ) < 10 ) {
			$errors[] = 'invalid_email_body';
		}

		$max_percent = isset( $limits['max_percent'] ) ? (float) $limits['max_percent'] : 0.0;
		if ( $max_percent < 0 ) {
			$max_percent = 0;
		}
		if ( $max_percent > 100 ) {
			$max_percent = 100;
		}

		$recommended = self::to_bool( $raw['coupon_recommended'] ?? false );
		$percentage  = self::to_float( $raw['coupon_percentage'] ?? 0 );
		if ( $percentage < 0 ) {
			$percentage = 0;
		}
		if ( $percentage > $max_percent ) {
			$percentage = $max_percent;
		}
		if ( ! $recommended ) {
			$percentage = 0;
		}

		$body = self::strip_unauthorised_offers( $body );

		return array(
			'valid'  => empty( $errors ),
			'errors' => $errors,
			'data'   => array(
				'strategy'           => $strategy,
				'email_subject'      => $subject,
				'email_body'         => $body,
				'coupon_recommended' => $recommended,
				'coupon_percentage'  => $percentage,
			),
		);
	}

	/**
	 * Empty normalised payload.
	 *
	 * @return array<string, mixed>
	 */
	public static function empty_data(): array {
		return array(
			'strategy'           => 'product_benefits',
			'email_subject'      => '',
			'email_body'         => '',
			'coupon_recommended' => false,
			'coupon_percentage'  => 0.0,
		);
	}

	/**
	 * Collapse whitespace and remove tags from a subject.
	 *
	 * @param string $value Raw subject.
	 */
	private static function single_line( string $value ): string {
		$value = self::plain_text( $value, 180 );
		$value = preg_replace( '/\s+/', ' ', $value );
		return trim( (string) $value );
	}

	/**
	 * Reduce content to plain text.
	 *
	 * @param string $value Raw text.
	 * @param int    $max   Maximum length.
	 */
	private static function plain_text( string $value, int $max ): string {
		$value = function_exists( 'wp_strip_all_tags' ) ? wp_strip_all_tags( $value ) : (string) preg_replace( '/<[^>]*>/', '', $value );
		$value = html_entity_decode( $value, ENT_QUOTES, 'UTF-8' );
		$value = str_replace( array( "\r\n", "\r" ), "\n", $value );
		$value = trim( $value );
		if ( strlen( $value ) > $max ) {
			$value = substr( $value, 0, $max );
		}
		return $value;
	}

	/**
	 * Remove lines where the model invented a coupon code or a delivery promise.
	 *
	 * @param string $value Plain text.
	 */
	private static function strip_unauthorised_offers( string $value ): string {
		$lines = preg_split( "/\n/", $value );
		if ( ! is_array( $lines ) ) {
			return $value;
		}

		$kept = array();
		foreach ( $lines as $line ) {
			if ( preg_match( '/\b(coupon|promo|discount)\s+(code|of)\b/i', $line ) ) {
				continue;
			}
			if ( preg_match( '/\b(guaranteed delivery|ships tomorrow|only \d+ left|expires tonight)\b/i', $line ) ) {
				continue;
			}
			$kept[] = $line;
		}

		return trim( implode( "\n", $kept ) );
	}

	/**
	 * Cast common JSON boolean forms.
	 *
	 * @param mixed $value Value.
	 */
	private static function to_bool( $value ): bool {
		if ( is_bool( $value ) ) {
			return $value;
		}
		if ( is_int( $value ) || is_float( $value ) ) {
			return 1 === (int) $value;
		}
		$normalized = strtolower( trim( (string) $value ) );
		return in_array( $normalized, array( '1', 'true', 'yes' ), true );
	}

	/**
	 * Cast a number.
	 *
	 * @param mixed $value Value.
	 */
	private static function to_float( $value ): float {
		if ( is_int( $value ) || is_float( $value ) ) {
			return (float) $value;
		}
		if ( is_string( $value ) && is_numeric( $value ) ) {
			return (float) $value;
		}
		return 0.0;
	}
}
