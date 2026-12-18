<?php
/**
 * Recovery emails.
 *
 * @package AiWooCartRecovery
 */

namespace AiWooCartRecovery;

use AiWooCartRecovery\Integrations\EmailProvider;

defined( 'ABSPATH' ) || exit;

/**
 * Builds and sends a recovery email for one campaign.
 */
class EmailManager {

	/**
	 * Send the campaign email when the cart is still eligible.
	 *
	 * @param int $cart_id Cart ID.
	 * @param int $campaign_id Campaign ID.
	 */
	public function send_campaign( int $cart_id, int $campaign_id ): void {
		$cart     = Database::get_cart( $cart_id );
		$campaign = Database::get_campaign( $campaign_id );
		if ( ! $cart || ! $campaign || 'email' !== $campaign['channel'] || empty( $campaign['is_active'] ) ) {
			return;
		}

		$sent_map = Database::sent_campaign_times_for_carts( array( $cart_id ) );
		$step     = RecoveryScheduler::pending_email_step( $cart, Database::get_active_campaigns(), $sent_map[ $cart_id ] ?? array() );
		if ( ! $step || (int) $step['campaign_id'] !== $campaign_id || (int) $step['at'] > time() ) {
			RecoveryScheduler::schedule_next_email( $cart_id );
			return;
		}

		$reason = $this->block_reason( $cart, false );
		if ( '' !== $reason ) {
			Logger::info( 'email', 'skipped', $reason, $cart_id );
			RecoveryScheduler::close_if_sequence_finished( $cart_id );
			return;
		}

		$log_id = Database::begin_send(
			$cart_id,
			$campaign_id,
			array(
				'channel'   => 'email',
				'recipient' => (string) $cart['customer_email'],
			)
		);
		if ( $log_id < 1 ) {
			return;
		}

		try {
			$this->deliver( $cart, $campaign, $log_id );
		} finally {
			Database::release_send_lock( $cart_id, $campaign_id );
		}
	}

	/**
	 * Send one email from the cart screen. Eligibility rules still apply.
	 *
	 * @param int $cart_id Cart ID.
	 * @return string Empty on success, otherwise a reason code.
	 */
	public function send_manual( int $cart_id ): string {
		$cart = Database::get_cart( $cart_id );
		if ( ! $cart ) {
			return 'missing_cart';
		}
		$reason = $this->block_reason( $cart, true );
		if ( '' !== $reason ) {
			return $reason;
		}
		$log_id = Database::begin_manual(
			$cart_id,
			array(
				'channel'   => 'email',
				'recipient' => (string) $cart['customer_email'],
			)
		);
		if ( $log_id < 1 ) {
			return 'already_sending';
		}
		$campaign = array(
			'id'             => 0,
			'campaign_type'  => 'recovery',
			'channel'        => 'email',
			'ai_enabled'     => 0,
			'coupon_enabled' => 1,
			'is_active'      => 1,
		);
		try {
			$this->deliver( $cart, $campaign, $log_id );
		} finally {
			Database::release_manual_lock( $cart_id, 'email' );
		}
		$log = Database::get_recovery_log( $log_id );
		return ( $log && 'sent' === $log['status'] ) ? '' : 'send_failed';
	}

	/**
	 * Why this cart must not be emailed.
	 *
	 * @param array<string, mixed> $cart Cart row.
	 * @param bool                 $manual Manual sends may target an active cart.
	 */
	private function block_reason( array $cart, bool $manual ): string {
		if ( ! Settings::is_yes( 'enabled' ) || ! Settings::is_yes( 'email_enabled' ) ) {
			return 'email_disabled';
		}
		if ( ! $manual && ! in_array( (string) $cart['cart_status'], array( 'abandoned', 'recovery_started' ), true ) ) {
			return 'not_abandoned';
		}
		if ( in_array( (string) $cart['cart_status'], array( 'recovered', 'unrecovered', 'excluded', 'cancelled' ), true ) ) {
			return 'closed';
		}
		if ( ! is_email( (string) $cart['customer_email'] ) ) {
			return 'no_email';
		}
		if ( Database::is_suppressed( 'email', (string) $cart['customer_email'] ) ) {
			return 'unsubscribed';
		}
		if ( OrderTracker::cart_has_paid_order( (int) $cart['id'] ) || OrderTracker::cart_has_open_order( (int) $cart['id'] ) ) {
			return 'order_exists';
		}
		return '';
	}

	/**
	 * Generate, render, and send.
	 *
	 * @param array<string, mixed> $cart Cart row.
	 * @param array<string, mixed> $campaign Campaign row.
	 * @param int                  $log_id Recovery log ID.
	 */
	private function deliver( array $cart, array $campaign, int $log_id ): void {
		$message   = $this->fixed_message( $cart, $campaign );
		$coupon    = ( new CouponManager() )->maybe_create( $cart, $campaign, $message );
		$links     = new RecoveryLink();
		$url       = $links->url_for_log( $log_id );
		$subject   = $this->subject( $message, $campaign );
		$html      = $this->render( $cart, $campaign, $message, $url, $coupon );
		$result    = ( new EmailProvider() )->send( (string) $cart['customer_email'], $subject, $html );
		$log       = Database::get_recovery_log( $log_id );
		$attempts  = $log ? (int) $log['attempt_count'] : 1;

		if ( $result['ok'] ) {
			Database::update_recovery_log(
				$log_id,
				array(
					'status'      => 'sent',
					'subject'     => $subject,
					'message'     => wp_strip_all_tags( (string) $message['email_body'] ),
					'coupon_code' => $coupon,
					'sent_at'     => Support::now_gmt(),
					'recipient'   => (string) $cart['customer_email'],
				)
			);
			if ( ! in_array( (string) $cart['cart_status'], array( 'recovered', 'unrecovered' ), true ) ) {
				$next = 'unrecovered' === (string) ( $campaign['campaign_type'] ?? '' ) ? 'unrecovered' : 'recovery_started';
				CartManager::transition( (int) $cart['id'], $next );
			}
			Database::insert_event( (int) $cart['id'], 'recovery_email_sent', array( 'log_id' => $log_id ) );
			RecoveryScheduler::schedule_next_email( (int) $cart['id'] );
			RecoveryScheduler::close_if_sequence_finished( (int) $cart['id'] );
			return;
		}

		Database::update_recovery_log(
			$log_id,
			array(
				'status'        => 'failed',
				'subject'       => $subject,
				'error_message' => Support::redact( (string) $result['error'] ),
			)
		);
		Logger::error( 'email', 'send_failed', (string) $result['error'], (int) $cart['id'] );

		if ( ! empty( $result['retryable'] ) && $attempts < 3 && (int) $campaign['id'] > 0 ) {
			$delay = 15 * $attempts * MINUTE_IN_SECONDS;
			if ( function_exists( 'as_schedule_single_action' ) ) {
				as_schedule_single_action( time() + $delay, 'aiwc_send_recovery_email', array( (int) $cart['id'], (int) $campaign['id'] ), Support::GROUP );
			} else {
				wp_schedule_single_event( time() + $delay, 'aiwc_send_recovery_email', array( (int) $cart['id'], (int) $campaign['id'] ) );
			}
		}
	}

	/**
	 * Fixed recovery copy. The email template supplies the cart, total, and link.
	 *
	 * @param array<string, mixed> $cart Cart row.
	 * @param array<string, mixed> $campaign Campaign row.
	 * @return array<string, string>
	 */
	private function fixed_message( array $cart, array $campaign ): array {
		$name  = trim( (string) $cart['customer_name'] );
		$who   = '' !== $name ? $name : __( 'there', 'salebridge-abandoned-cart-recovery-for-woocommerce' );
		$type  = (string) ( $campaign['campaign_type'] ?? 'recovery' );
		$guest = (int) ( $cart['customer_id'] ?? 0 ) < 1;
		if ( $guest && 'unrecovered' === $type ) {
			$subject = __( 'Your checkout was not finished', 'salebridge-abandoned-cart-recovery-for-woocommerce' );
			$body    = sprintf(
				/* translators: %s: customer name */
				__( 'Hi %s, you left checkout before the order was placed. This is the last email about these items. The button below puts the same products back so you can finish the purchase. Register an account next time and your name, email, and phone stay saved.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
				$who
			);
		} elseif ( $guest && 'final' === $type ) {
			$subject = __( 'Finish the order you started', 'salebridge-abandoned-cart-recovery-for-woocommerce' );
			$body    = sprintf(
				/* translators: %s: customer name */
				__( 'Hi %s, this is the last reminder for the checkout you left. Your items are listed below. Use the button to return and place the order. Creating an account keeps these details, so you do not have to type them again.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
				$who
			);
		} elseif ( $guest && 'reminder' === $type ) {
			$subject = __( 'Your checkout is still open', 'salebridge-abandoned-cart-recovery-for-woocommerce' );
			$body    = sprintf(
				/* translators: %s: customer name */
				__( 'Hi %s, you entered your details and then left checkout. The same products are saved. Use the button to come back and complete the order.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
				$who
			);
		} elseif ( $guest ) {
			$subject = __( 'You left checkout before placing the order', 'salebridge-abandoned-cart-recovery-for-woocommerce' );
			$body    = sprintf(
				/* translators: %s: customer name */
				__( 'Hi %s, checkout closed before the order was placed. Your name and email were saved with these items. Use the button to put the products back and finish the purchase. If you register an account, you will not need to fill in the same details next time.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
				$who
			);
		} elseif ( 'unrecovered' === $type ) {
			$subject = __( 'Your cart was not recovered', 'salebridge-abandoned-cart-recovery-for-woocommerce' );
			$body    = sprintf(
				/* translators: %s: customer name */
				__( 'Hi %s, the recovery reminders for your cart are finished. You can still recover it now. This is the last email about this cart.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
				$who
			);
		} elseif ( 'final' === $type ) {
			$subject = __( 'Last reminder: your cart is still waiting', 'salebridge-abandoned-cart-recovery-for-woocommerce' );
			$body    = sprintf(
				/* translators: %s: customer name */
				__( 'Hi %s, this is the last reminder about the items still in your cart.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
				$who
			);
		} elseif ( 'reminder' === $type ) {
			$subject = __( 'Your cart is still waiting', 'salebridge-abandoned-cart-recovery-for-woocommerce' );
			$body    = sprintf(
				/* translators: %s: customer name */
				__( 'Hi %s, the items in your cart are still available.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
				$who
			);
		} else {
			$subject = __( 'You left something in your cart', 'salebridge-abandoned-cart-recovery-for-woocommerce' );
			$body    = sprintf(
				/* translators: %s: customer name */
				__( 'Hi %s, you still have items in your cart. You can pick up where you left off.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
				$who
			);
		}
		return array(
			'email_subject' => $subject,
			'email_body'    => $body,
		);
	}

	/**
	 * Subject line for the recovery email.
	 *
	 * @param array<string, mixed> $message Message.
	 * @param array<string, mixed> $campaign Campaign.
	 */
	private function subject( array $message, array $campaign ): string {
		$subject = trim( (string) ( $message['email_subject'] ?? '' ) );
		if ( '' === $subject ) {
			$subject = __( 'Your cart is still here', 'salebridge-abandoned-cart-recovery-for-woocommerce' );
		}
		if ( 'final' === ( $campaign['campaign_type'] ?? '' ) && 0 !== stripos( $subject, 'Last reminder' ) ) {
			$subject = __( 'Last reminder', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . ': ' . $subject;
		}
		$from = trim( (string) Settings::get( 'email_from_name', '' ) );
		if ( '' === $from ) {
			$from = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		}
		if ( '' !== $from ) {
			$subject .= ' - ' . $from;
		}
		return mb_substr( $subject, 0, 180 );
	}

	/**
	 * Render the HTML template for this campaign stage.
	 *
	 * @param array<string, mixed> $cart Cart.
	 * @param array<string, mixed> $campaign Campaign.
	 * @param array<string, mixed> $message Message.
	 * @param string               $recovery_url Recovery URL.
	 * @param string               $coupon_code Coupon code.
	 */
	private function render( array $cart, array $campaign, array $message, string $recovery_url, string $coupon_code ): string {
		$type = (string) ( $campaign['campaign_type'] ?? 'recovery' );
		$files = array(
			'reminder'    => 'recovery-reminder.php',
			'final'       => 'recovery-final.php',
			'unrecovered' => 'recovery-unrecovered.php',
		);
		$file  = $files[ $type ] ?? 'recovery-email.php';
		$path = AIWC_PLUGIN_DIR . 'templates/email/' . $file;
		$logo = '';
		if ( function_exists( 'get_theme_mod' ) ) {
			$logo_id = (int) get_theme_mod( 'custom_logo' );
			$logo    = $logo_id ? (string) wp_get_attachment_image_url( $logo_id, 'medium' ) : '';
		}
		$vars = array(
			'customer_name'    => (string) $cart['customer_name'],
			'items'            => CartManager::contents( $cart )['items'],
			'cart_total_html'  => Support::price( $cart['cart_total'], (string) $cart['currency'] ),
			'recovery_url'     => $recovery_url,
			'store_name'       => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'logo_url'         => $logo,
			'coupon_code'      => $coupon_code,
			'message_body'     => (string) ( $message['email_body'] ?? '' ),
			'intro'            => $this->intro( $type ),
		);

		ob_start();
		if ( is_readable( $path ) ) {
			$customer_name   = $vars['customer_name'];
			$items           = $vars['items'];
			$cart_total_html = $vars['cart_total_html'];
			$recovery_url    = $vars['recovery_url'];
			$store_name      = $vars['store_name'];
			$logo_url        = $vars['logo_url'];
			$coupon_code     = $vars['coupon_code'];
			$message_body    = $vars['message_body'];
			$intro           = $vars['intro'];
			$button_label    = 'unrecovered' === $type ? __( 'Recover now', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) : __( 'Return to your cart', 'salebridge-abandoned-cart-recovery-for-woocommerce' );
			$currency        = (string) $cart['currency'];
			include $path;
		}
		return (string) ob_get_clean();
	}

	/**
	 * Optional intro saved in email settings.
	 *
	 * @param string $type Campaign type.
	 */
	private function intro( string $type ): string {
		$keys = array(
			'final'       => 'email_intro_final',
			'reminder'    => 'email_intro_reminder',
			'unrecovered' => 'email_intro_unrecovered',
		);
		$key  = $keys[ $type ] ?? 'email_intro_recovery';
		return sanitize_textarea_field( (string) Settings::get( $key, '' ) );
	}
}
