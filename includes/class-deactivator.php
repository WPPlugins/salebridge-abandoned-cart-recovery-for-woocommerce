<?php
/**
 * Plugin deactivation.
 *
 * Data and tables are kept. Scheduled recovery work is cleared so nothing
 * runs while the plugin is inactive.
 *
 * @package AiWooCartRecovery
 */

namespace AiWooCartRecovery;

defined( 'ABSPATH' ) || exit;

/**
 * Clears scheduled work on deactivation.
 */
class Deactivator {

	/**
	 * Deactivation entry point.
	 *
	 * @param bool $network_wide Whether the plugin is being network-deactivated.
	 */
	public static function deactivate( $network_wide = false ): void {
		if ( is_multisite() && $network_wide ) {
			$site_ids = get_sites(
				array(
					'fields' => 'ids',
					'number' => 0,
				)
			);
			foreach ( $site_ids as $site_id ) {
				switch_to_blog( (int) $site_id );
				self::deactivate_site();
				restore_current_blog();
			}
			return;
		}

		self::deactivate_site();
	}

	/**
	 * Clear scheduled actions for the current site.
	 */
	public static function deactivate_site(): void {
		$hooks = array(
			'aiwc_check_cart_abandonment',
			'aiwc_send_recovery_email',
			'aiwc_generate_ai_message',
			'aiwc_process_recovery_campaign',
			'aiwc_cleanup_expired_carts',
			'aiwc_run_due_queue',
		);

		foreach ( $hooks as $hook ) {
			wp_clear_scheduled_hook( $hook );
		}
		// Empty hook plus the plugin group cancels every pending Action Scheduler job we created.
		if ( did_action( 'action_scheduler_init' ) && function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( '', array(), Support::GROUP );
			as_unschedule_all_actions( '', array(), 'ifcr-cart-recovery' );
			as_unschedule_all_actions( '', array(), 'aiwc-cart-recovery' );
		}
	}
}
