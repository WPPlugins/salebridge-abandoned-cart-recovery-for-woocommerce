<?php
/**
 * Plugin Name:       SaleBridge – Abandoned Cart Recovery for WooCommerce
 * Plugin URI:        https://www.iflair.com/
 * Description:       Tracks WooCommerce carts, detects abandonment, and sends recovery emails with a checkout link.
 * Version:           1.0.0
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Author:            iflairwebtechnologies
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       salebridge-abandoned-cart-recovery-for-woocommerce
 * Domain Path:       /languages
 * WC requires at least: 8.2
 * WC tested up to:   10.9
 * Requires Plugins:  woocommerce
 *
 * @package AiWooCartRecovery
 */

defined( 'ABSPATH' ) || exit;

define( 'AIWC_VERSION', '1.0.0' );
define( 'AIWC_DB_VERSION', '1.2.2' );
define( 'AIWC_PLUGIN_FILE', __FILE__ );
define( 'AIWC_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'AIWC_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'AIWC_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
define( 'AIWC_TEXT_DOMAIN', 'salebridge-abandoned-cart-recovery-for-woocommerce' );

require_once AIWC_PLUGIN_DIR . 'includes/class-autoloader.php';

AiWooCartRecovery\Autoloader::register();

/**
 * Declare compatibility with WooCommerce features before WooCommerce boots.
 * HPOS (custom order tables) and Cart/Checkout Blocks are supported through
 * WooCommerce CRUD and Store API hooks. No order tables are queried directly.
 */
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', AIWC_PLUGIN_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', AIWC_PLUGIN_FILE, true );
		}
	}
);

register_activation_hook( AIWC_PLUGIN_FILE, array( 'AiWooCartRecovery\Activator', 'activate' ) );
register_deactivation_hook( AIWC_PLUGIN_FILE, array( 'AiWooCartRecovery\Deactivator', 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function () {
		AiWooCartRecovery\Plugin::instance()->init();
	},
	20
);
