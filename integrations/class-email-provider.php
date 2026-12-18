<?php
/**
 * Email transport.
 *
 * wp_mail() is the default. An SMTP plugin that replaces wp_mail() is used
 * automatically. The content-type filter is added only for the duration of
 * one recovery message.
 *
 * @package AiWooCartRecovery
 */

namespace AiWooCartRecovery\Integrations;

use AiWooCartRecovery\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Sends one HTML email.
 */
class EmailProvider {

	/**
	 * Send an HTML email.
	 *
	 * @param string $to Recipient.
	 * @param string $subject Subject.
	 * @param string $html Body.
	 * @param string $unsubscribe_url Unsubscribe URL.
	 * @return array{ok: bool, error: string, retryable: bool}
	 */
	public function send( string $to, string $subject, string $html, string $unsubscribe_url = '' ): array {
		if ( ! is_email( $to ) ) {
			return array(
				'ok'        => false,
				'error'     => 'invalid_recipient',
				'retryable' => false,
			);
		}

		$from_name  = (string) Settings::get( 'email_from_name', '' );
		$from_email = (string) Settings::get( 'email_from_address', '' );
		if ( '' === $from_name ) {
			$from_name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		}
		if ( ! is_email( $from_email ) ) {
			$from_email = (string) get_option( 'admin_email' );
		}

		$headers = array(
			'Content-Type: text/html; charset=UTF-8',
			'From: ' . $this->header_name( $from_name ) . ' <' . $from_email . '>',
		);
		if ( '' !== $unsubscribe_url ) {
			$headers[] = 'List-Unsubscribe: <' . esc_url_raw( $unsubscribe_url ) . '>';
		}

		add_filter( 'wp_mail_content_type', array( $this, 'html_content_type' ) );
		$sent = wp_mail( $to, $subject, $html, $headers );
		remove_filter( 'wp_mail_content_type', array( $this, 'html_content_type' ) );

		if ( ! $sent ) {
			return array(
				'ok'        => false,
				'error'     => 'wp_mail_failed',
				'retryable' => true,
			);
		}

		return array(
			'ok'        => true,
			'error'     => '',
			'retryable' => false,
		);
	}

	/**
	 * HTML content type for the current wp_mail call.
	 */
	public function html_content_type(): string {
		return 'text/html';
	}

	/**
	 * Strip header-breaking characters from the from name.
	 *
	 * @param string $name Name.
	 */
	private function header_name( string $name ): string {
		return trim( str_replace( array( "\r", "\n", '<', '>' ), '', $name ) );
	}
}
