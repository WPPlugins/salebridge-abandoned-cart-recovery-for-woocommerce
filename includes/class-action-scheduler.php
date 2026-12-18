<?php
/**
 * Schedules recovery work.
 *
 * WooCommerce Action Scheduler is preferred. WordPress cron is only a fallback
 * when Action Scheduler is not loaded. Neither runs reliably on visitor traffic
 * alone, so production sites should call wp-cron.php from a server cron.
 *
 * @package AiWooCartRecovery
 */

namespace AiWooCartRecovery;

defined( 'ABSPATH' ) || exit;

/**
 * Scheduling service for abandonment checks, sends, and cleanup.
 */
class RecoveryScheduler {

	/**
	 * Register action callbacks and the daily cleanup.
	 */
	public function init(): void {
		add_action( 'aiwc_check_cart_abandonment', array( $this, 'check_cart' ), 10, 1 );
		add_action( 'aiwc_process_recovery_campaign', array( $this, 'process_campaigns' ), 10, 1 );
		add_action( 'aiwc_send_recovery_email', array( $this, 'send_email' ), 10, 2 );
		add_action( 'aiwc_cleanup_expired_carts', array( $this, 'cleanup' ) );
		add_action( 'aiwc_run_due_queue', array( $this, 'run_due_queue' ) );
		add_action( 'action_scheduler_failed_execution', array( $this, 'log_failure' ), 10, 2 );

		add_filter( 'cron_schedules', array( $this, 'cron_schedules' ) );

		if ( did_action( 'action_scheduler_init' ) ) {
			self::schedule_recurring();
		} else {
			add_action( 'action_scheduler_init', array( __CLASS__, 'schedule_recurring' ) );
			add_action( 'init', array( __CLASS__, 'schedule_wp_cron_fallback' ), 99 );
		}
	}

	/**
	 * Register the due-queue runner and daily cleanup once the scheduler is usable.
	 */
	public static function schedule_recurring(): void {
		self::schedule_cleanup();
		self::schedule_due_runner();
	}

	/**
	 * Use WordPress cron only when Action Scheduler never became ready.
	 */
	public static function schedule_wp_cron_fallback(): void {
		if ( did_action( 'action_scheduler_init' ) ) {
			return;
		}
		self::schedule_recurring();
	}

	/**
	 * Whether WooCommerce Action Scheduler can accept new jobs.
	 */
	private static function action_scheduler_ready(): bool {
		return did_action( 'action_scheduler_init' ) > 0 && function_exists( 'as_schedule_recurring_action' );
	}

	/**
	 * Schedule the next abandonment check for a cart.
	 *
	 * The action argument is only the cart ID. The handler re-reads the latest
	 * activity, so an older queued run cannot abandon a cart that has moved.
	 *
	 * @param int $cart_id Cart ID.
	 * @param int $timestamp Optional UTC timestamp. Defaults to now plus the delay.
	 */
	public static function schedule_check( int $cart_id, int $timestamp = 0 ): void {
		if ( $cart_id < 1 ) {
			return;
		}
		if ( $timestamp < 1 ) {
			$timestamp = time() + Settings::abandonment_seconds();
		}
		self::replace( 'aiwc_check_cart_abandonment', array( $cart_id ), $timestamp );
	}

	/**
	 * Queue the campaign processor immediately.
	 *
	 * @param int $cart_id Cart ID.
	 */
	public static function schedule_process( int $cart_id ): void {
		self::replace( 'aiwc_process_recovery_campaign', array( $cart_id ), time() + 5 );
	}

	/**
	 * Run the abandonment check or recovery email if its timer has already finished.
	 *
	 * The cart list calls this when a countdown reaches zero, so the status can
	 * move on without a full page reload. A step that is still in the future is left alone.
	 *
	 * @param int $cart_id Cart ID.
	 */
	public static function run_due( int $cart_id ): void {
		$cart = Database::get_cart( $cart_id );
		if ( ! $cart ) {
			return;
		}

		$status = (string) $cart['cart_status'];
		if ( in_array( $status, array( 'active', 'pending' ), true ) ) {
			$activity = strtotime( (string) $cart['last_activity_at'] . ' UTC' );
			if ( false !== $activity && ( $activity + Settings::abandonment_seconds() ) <= time() ) {
				( new AbandonmentDetector() )->check( $cart_id );
				$cart = Database::get_cart( $cart_id );
			}
		}

		if ( ! $cart || ! in_array( (string) $cart['cart_status'], array( 'abandoned', 'recovery_started' ), true ) ) {
			return;
		}

		if ( false === strtotime( (string) $cart['abandoned_at'] . ' UTC' ) ) {
			return;
		}

		if ( self::email_hold( $cart ) ) {
			self::cancel_cart( $cart_id );
			return;
		}

		$sent_map = Database::sent_campaign_times_for_carts( array( $cart_id ) );
		$sent_at  = $sent_map[ $cart_id ] ?? array();
		$mailer   = new EmailManager();
		$active   = Database::get_active_campaigns();
		for ( $step_number = 0; $step_number < 8; $step_number++ ) {
			$step = self::pending_email_step( $cart, $active, $sent_at );
			if ( ! $step || (int) $step['at'] > time() ) {
				break;
			}
			$mailer->send_campaign( $cart_id, (int) $step['campaign_id'] );
			$fresh_map = Database::sent_campaign_times_for_carts( array( $cart_id ) );
			$fresh     = $fresh_map[ $cart_id ] ?? array();
			if ( ! isset( $fresh[ (int) $step['campaign_id'] ] ) ) {
				break;
			}
			$sent_at = $fresh;
			$cart    = Database::get_cart( $cart_id );
			if ( ! $cart || ! in_array( (string) $cart['cart_status'], array( 'abandoned', 'recovery_started' ), true ) ) {
				break;
			}
		}
		self::close_if_sequence_finished( $cart_id );
	}

	/**
	 * Mark the cart unrecovered once every active email has been sent or has come due.
	 *
	 * An unrecovered email that is still waiting in the future keeps the cart open.
	 * Turning that email off lets the cart close after the last recovery email.
	 *
	 * @param int $cart_id Cart ID.
	 */
	public static function close_if_sequence_finished( int $cart_id ): void {
		$cart = Database::get_cart( $cart_id );
		if ( ! $cart || ! in_array( (string) $cart['cart_status'], array( 'abandoned', 'recovery_started' ), true ) ) {
			return;
		}
		$sent_map = Database::sent_campaign_times_for_carts( array( $cart_id ) );
		$step     = self::pending_email_step( $cart, Database::get_active_campaigns(), $sent_map[ $cart_id ] ?? array() );
		if ( $step ) {
			return;
		}
		CartManager::transition( $cart_id, 'unrecovered' );
		self::cancel_cart( $cart_id );
	}

	/**
	 * Keep the unrecovered notice after the recovery emails, whatever delay it uses.
	 *
	 * @param array<int, array<string, mixed>> $campaigns Campaign rows.
	 * @return array<int, array<string, mixed>>
	 */
	private static function ordered_email_campaigns( array $campaigns ): array {
		$recovery    = array();
		$unrecovered = array();
		foreach ( $campaigns as $campaign ) {
			if ( 'unrecovered' === (string) ( $campaign['campaign_type'] ?? '' ) ) {
				$unrecovered[] = $campaign;
			} else {
				$recovery[] = $campaign;
			}
		}
		$by_id = static function ( array $left, array $right ): int {
			return (int) ( $left['id'] ?? 0 ) <=> (int) ( $right['id'] ?? 0 );
		};
		usort( $recovery, $by_id );
		usort( $unrecovered, $by_id );
		return array_merge( $recovery, $unrecovered );
	}

	/**
	 * The next email in the sequence.
	 *
	 * The first email waits for its delay after the cart is abandoned.
	 * Each later email waits for its own delay after the previous email was sent.
	 *
	 * @param array<string, mixed>             $cart Cart row.
	 * @param array<int, array<string, mixed>> $campaigns Active campaigns.
	 * @param array<int, int>                  $sent_at Campaign ID to UTC unix send time.
	 * @return array{label: string, at: int, campaign_id: int, campaign_type: string}|null
	 */
	public static function pending_email_step( array $cart, array $campaigns, array $sent_at ): ?array {
		$anchor = strtotime( (string) ( $cart['abandoned_at'] ?? '' ) . ' UTC' );
		if ( false === $anchor ) {
			return null;
		}

		foreach ( self::ordered_email_campaigns( $campaigns ) as $campaign ) {
			if ( 'email' !== (string) ( $campaign['channel'] ?? '' ) || empty( $campaign['is_active'] ) ) {
				continue;
			}
			$campaign_id = (int) $campaign['id'];
			if ( isset( $sent_at[ $campaign_id ] ) ) {
				$anchor = (int) $sent_at[ $campaign_id ];
				continue;
			}
			$name = trim( (string) ( $campaign['campaign_name'] ?? '' ) );
			return array(
				'label'         => '' !== $name ? $name : __( 'Recovery email', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
				'at'            => $anchor + Database::campaign_delay_seconds( $campaign ),
				'campaign_id'   => $campaign_id,
				'campaign_type' => (string) ( $campaign['campaign_type'] ?? '' ),
			);
		}

		return null;
	}

	/**
	 * Why this abandoned cart must not keep a recovery countdown.
	 *
	 * A skipped send used to leave the timer at 00:00:00 and retry forever.
	 *
	 * @param array<string, mixed> $cart Cart row.
	 * @return array{label: string, at: int}|null
	 */
	private static function email_hold( array $cart ): ?array {
		$email = (string) ( $cart['customer_email'] ?? '' );
		if ( ! is_email( $email ) ) {
			return array(
				'label' => __( 'No email', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
				'at'    => 0,
			);
		}
		if ( Database::is_suppressed( 'email', $email ) ) {
			return array(
				'label' => __( 'Unsubscribed', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
				'at'    => 0,
			);
		}
		if ( ! Settings::is_yes( 'enabled' ) || ! Settings::is_yes( 'email_enabled' ) ) {
			return array(
				'label' => __( 'Email off', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
				'at'    => 0,
			);
		}
		return null;
	}

	/**
	 * The next abandonment check or recovery email for a cart.
	 *
	 * Active carts count from last activity plus the abandonment setting.
	 * Each recovery email then counts its own full delay from the previous send.
	 *
	 * @param array<string, mixed>             $cart Cart row.
	 * @param int[]                            $sent_campaign_ids Campaigns already sent.
	 * @param array<int, array<string, mixed>> $campaigns Active campaigns.
	 * @param array<int, int>                  $sent_at Campaign ID to UTC unix send time.
	 * @return array{label: string, at: int, campaign_id?: int, campaign_type?: string}|null
	 */
	public static function next_activity( array $cart, array $sent_campaign_ids = array(), array $campaigns = array(), array $sent_at = array() ): ?array {
		$status = (string) ( $cart['cart_status'] ?? '' );
		if ( in_array( $status, array( 'active', 'pending' ), true ) ) {
			$activity = strtotime( (string) ( $cart['last_activity_at'] ?? '' ) . ' UTC' );
			if ( false === $activity ) {
				return null;
			}
			return array(
				'label' => __( 'Abandon', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
				'at'    => $activity + Settings::abandonment_seconds(),
			);
		}

		if ( ! in_array( $status, array( 'abandoned', 'recovery_started' ), true ) ) {
			return null;
		}

		$hold = self::email_hold( $cart );
		if ( $hold ) {
			return $hold;
		}

		if ( ! $sent_at && $sent_campaign_ids ) {
			$times   = Database::sent_campaign_times_for_carts( array( (int) ( $cart['id'] ?? 0 ) ) );
			$sent_at = $times[ (int) ( $cart['id'] ?? 0 ) ] ?? array();
		}

		return self::pending_email_step( $cart, $campaigns, $sent_at );
	}

	/**
	 * One-minute schedule used when Action Scheduler is not available.
	 *
	 * @param array<string, array<string, int|string>> $schedules Cron schedules.
	 * @return array<string, array<string, int|string>>
	 */
	public function cron_schedules( array $schedules ): array {
		$schedules['sbcr_minute'] = array(
			'interval' => MINUTE_IN_SECONDS,
			'display'  => __( 'Every minute', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
		);
		return $schedules;
	}

	/**
	 * Keep checking due carts once a minute, without the admin page open.
	 *
	 * A closed browser does not stop this. If the computer was off, the next
	 * visit runs whatever emails are already due.
	 */
	public static function schedule_due_runner(): void {
		$hook = 'aiwc_run_due_queue';
		if ( self::action_scheduler_ready() ) {
			if ( function_exists( 'as_has_scheduled_action' ) && as_has_scheduled_action( $hook, array(), Support::GROUP ) ) {
				return;
			}
			as_schedule_recurring_action( time() + MINUTE_IN_SECONDS, MINUTE_IN_SECONDS, $hook, array(), Support::GROUP, true );
			return;
		}
		if ( ! wp_next_scheduled( $hook ) ) {
			wp_schedule_event( time() + MINUTE_IN_SECONDS, 'sbcr_minute', $hook );
		}
	}

	/**
	 * Send recovery emails whose countdown has finished.
	 */
	public function run_due_queue(): void {
		foreach ( Database::carts_waiting_for_email( 20 ) as $cart_id ) {
			self::run_due( $cart_id );
			self::schedule_next_email( $cart_id );
		}
	}

	/**
	 * Ensure one daily cleanup exists.
	 */
	public static function schedule_cleanup(): void {
		$hook = 'aiwc_cleanup_expired_carts';
		if ( self::action_scheduler_ready() ) {
			if ( function_exists( 'as_has_scheduled_action' ) && as_has_scheduled_action( $hook, array(), Support::GROUP ) ) {
				return;
			}
			as_schedule_recurring_action( time() + HOUR_IN_SECONDS, DAY_IN_SECONDS, $hook, array(), Support::GROUP, true );
			return;
		}
		if ( ! wp_next_scheduled( $hook ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', $hook );
		}
	}

	/**
	 * Cancel pending work for a cart.
	 *
	 * @param int $cart_id Cart ID.
	 */
	public static function cancel_cart( int $cart_id ): void {
		self::unschedule( 'aiwc_check_cart_abandonment', array( $cart_id ) );
		self::unschedule( 'aiwc_process_recovery_campaign', array( $cart_id ) );
		foreach ( Database::get_campaigns() as $campaign ) {
			$args = array( $cart_id, (int) $campaign['id'] );
			self::unschedule( 'aiwc_send_recovery_email', $args );
		}
	}

	/**
	 * Run one abandonment check.
	 *
	 * @param int $cart_id Cart ID.
	 */
	public function check_cart( $cart_id ): void {
		try {
			( new AbandonmentDetector() )->check( (int) $cart_id );
		} catch ( \Throwable $throwable ) {
			Logger::error( 'scheduler', 'abandonment_check', $throwable->getMessage(), (int) $cart_id );
		}
	}

	/**
	 * Queue only the next email. Its clock starts when the previous email is sent.
	 *
	 * @param int $cart_id Cart ID.
	 */
	public static function schedule_next_email( int $cart_id ): void {
		$cart = Database::get_cart( $cart_id );
		if ( ! $cart || ! in_array( (string) $cart['cart_status'], array( 'abandoned', 'recovery_started' ), true ) ) {
			return;
		}

		foreach ( Database::get_campaigns() as $campaign ) {
			self::unschedule( 'aiwc_send_recovery_email', array( $cart_id, (int) $campaign['id'] ) );
		}

		$sent_map = Database::sent_campaign_times_for_carts( array( $cart_id ) );
		$step     = self::pending_email_step( $cart, Database::get_active_campaigns(), $sent_map[ $cart_id ] ?? array() );
		if ( ! $step ) {
			return;
		}
		self::replace( 'aiwc_send_recovery_email', array( $cart_id, (int) $step['campaign_id'] ), (int) $step['at'] );
	}

	/**
	 * Schedule the next recovery email for an abandoned cart.
	 *
	 * @param int $cart_id Cart ID.
	 */
	public function process_campaigns( $cart_id ): void {
		self::schedule_next_email( (int) $cart_id );
	}

	/**
	 * Send one campaign email.
	 *
	 * @param int $cart_id Cart ID.
	 * @param int $campaign_id Campaign ID.
	 */
	public function send_email( $cart_id, $campaign_id ): void {
		try {
			( new EmailManager() )->send_campaign( (int) $cart_id, (int) $campaign_id );
		} catch ( \Throwable $throwable ) {
			Logger::error( 'scheduler', 'send_email', $throwable->getMessage(), (int) $cart_id );
		}
	}

	/**
	 * Retention cleanup.
	 */
	public function cleanup(): void {
		Database::cleanup( absint( Settings::get( 'data_retention_days', 180 ) ) );
	}

	/**
	 * Log an Action Scheduler execution failure when it belongs to this plugin.
	 *
	 * @param int        $action_id Action ID.
	 * @param \Exception $exception Exception.
	 */
	public function log_failure( $action_id, $exception ): void {
		if ( ! is_object( $exception ) || ! method_exists( $exception, 'getMessage' ) ) {
			return;
		}
		Logger::error( 'scheduler', 'action_failed', 'Action ' . absint( $action_id ) . ': ' . $exception->getMessage(), absint( $action_id ) );
	}

	/**
	 * Replace any pending action that has the same hook and arguments.
	 *
	 * @param string $hook Hook.
	 * @param int[]  $args Arguments.
	 * @param int    $timestamp UTC timestamp.
	 */
	private static function replace( string $hook, array $args, int $timestamp ): void {
		$args = array_map( 'intval', $args );
		self::unschedule( $hook, $args );
		if ( self::action_scheduler_ready() && function_exists( 'as_schedule_single_action' ) ) {
			as_schedule_single_action( $timestamp, $hook, $args, Support::GROUP );
			return;
		}
		wp_schedule_single_event( $timestamp, $hook, $args );
	}

	/**
	 * Unschedule one hook and argument set.
	 *
	 * @param string $hook Hook.
	 * @param int[]  $args Arguments.
	 */
	private static function unschedule( string $hook, array $args ): void {
		$args = array_map( 'intval', $args );
		if ( self::action_scheduler_ready() && function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( $hook, $args, Support::GROUP );
		}
		wp_clear_scheduled_hook( $hook, $args );
	}
}
