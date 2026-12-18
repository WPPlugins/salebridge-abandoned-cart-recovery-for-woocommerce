<?php
/**
 * Plugin activation.
 *
 * @package AiWooCartRecovery
 */

namespace AiWooCartRecovery;

defined( 'ABSPATH' ) || exit;

/**
 * Creates tables and default settings for one site or a whole network.
 */
class Activator {

	/**
	 * Activation entry point.
	 *
	 * @param bool $network_wide Whether the plugin is being network-activated.
	 */
	public static function activate( $network_wide = false ): void {
		if ( is_multisite() && $network_wide ) {
			$site_ids = get_sites(
				array(
					'fields' => 'ids',
					'number' => 0,
				)
			);
			foreach ( $site_ids as $site_id ) {
				switch_to_blog( (int) $site_id );
				self::activate_site();
				restore_current_blog();
			}
			return;
		}

		self::activate_site();
	}

	/**
	 * Install the current site.
	 */
	public static function activate_site(): void {
		Database::install();
		Settings::install_defaults();
		// Recurring jobs are registered after Action Scheduler is ready (see RecoveryScheduler::init()).
	}
}
