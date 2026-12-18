<?php
/**
 * Class map autoloader.
 *
 * @package AiWooCartRecovery
 */

namespace AiWooCartRecovery;

defined( 'ABSPATH' ) || exit;

/**
 * Loads plugin classes from the architecture folders.
 */
class Autoloader {

	/**
	 * Explicit map so file names match the plugin architecture.
	 *
	 * @var array<string, string>
	 */
	private static $map = array(
		'AiWooCartRecovery\\Plugin'                    => 'includes/class-plugin.php',
		'AiWooCartRecovery\\Activator'                 => 'includes/class-activator.php',
		'AiWooCartRecovery\\Deactivator'               => 'includes/class-deactivator.php',
		'AiWooCartRecovery\\Database'                  => 'includes/class-database.php',
		'AiWooCartRecovery\\Settings'                  => 'includes/class-settings.php',
		'AiWooCartRecovery\\CartTracker'               => 'includes/class-cart-tracker.php',
		'AiWooCartRecovery\\CartManager'               => 'includes/class-cart-manager.php',
		'AiWooCartRecovery\\CustomerIdentifier'        => 'includes/class-customer-identifier.php',
		'AiWooCartRecovery\\CheckoutIntegration'       => 'includes/class-checkout-integration.php',
		'AiWooCartRecovery\\CheckoutBlocksIntegration' => 'includes/class-checkout-blocks-integration.php',
		'AiWooCartRecovery\\AbandonmentDetector'       => 'includes/class-abandonment-detector.php',
		'AiWooCartRecovery\\RecoveryScheduler'         => 'includes/class-action-scheduler.php',
		'AiWooCartRecovery\\EmailManager'              => 'includes/class-email-manager.php',
		'AiWooCartRecovery\\CouponManager'             => 'includes/class-coupon-manager.php',
		'AiWooCartRecovery\\RecoveryLink'              => 'includes/class-recovery-link.php',
		'AiWooCartRecovery\\OrderTracker'              => 'includes/class-order-tracker.php',
		'AiWooCartRecovery\\Analytics'                 => 'includes/class-analytics.php',
		'AiWooCartRecovery\\Privacy'                   => 'includes/class-privacy.php',
		'AiWooCartRecovery\\Logger'                    => 'includes/class-logger.php',
		'AiWooCartRecovery\\Support'                   => 'includes/class-support.php',
		'AiWooCartRecovery\\PhoneNumber'               => 'includes/class-phone-number.php',
		'AiWooCartRecovery\\MessageValidator'          => 'includes/class-message-validator.php',
		'AiWooCartRecovery\\CouponPolicy'              => 'includes/class-coupon-policy.php',
		'AiWooCartRecovery\\AbandonmentRules'          => 'includes/class-abandonment-rules.php',
		'AiWooCartRecovery\\Token'                     => 'includes/class-token.php',
		'AiWooCartRecovery\\Signature'                 => 'includes/class-signature.php',
		'AiWooCartRecovery\\Admin\\Admin'              => 'admin/class-admin.php',
		'AiWooCartRecovery\\Admin\\Dashboard'          => 'admin/class-dashboard.php',
		'AiWooCartRecovery\\Admin\\Carts'              => 'admin/class-carts.php',
		'AiWooCartRecovery\\Admin\\Campaigns'          => 'admin/class-campaigns.php',
		'AiWooCartRecovery\\Admin\\SettingsPage'       => 'admin/class-settings-page.php',
		'AiWooCartRecovery\\Admin\\AnalyticsPage'      => 'admin/class-analytics-page.php',
		'AiWooCartRecovery\\Admin\\LogsPage'           => 'admin/class-logs-page.php',
		'AiWooCartRecovery\\Admin\\AdminAjax'          => 'admin/class-admin-ajax.php',
		'AiWooCartRecovery\\Admin\\CartsListTable'     => 'admin/class-carts-list-table.php',
		'AiWooCartRecovery\\Admin\\LogsListTable'      => 'admin/class-logs-list-table.php',
		'AiWooCartRecovery\\Frontend\\Storefront'      => 'public/class-public.php',
		'AiWooCartRecovery\\Integrations\\EmailProvider'     => 'integrations/class-email-provider.php',
	);

	/**
	 * Register the autoloader.
	 */
	public static function register() {
		spl_autoload_register( array( self::class, 'load' ) );
	}

	/**
	 * Load a class file.
	 *
	 * @param string $class Class name.
	 */
	public static function load( $class ) {
		if ( ! isset( self::$map[ $class ] ) ) {
			return;
		}

		$file = AIWC_PLUGIN_DIR . self::$map[ $class ];
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
}
