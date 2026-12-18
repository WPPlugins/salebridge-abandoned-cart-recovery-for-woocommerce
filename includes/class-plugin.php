<?php
/**
 * Plugin loader.
 *
 * @package AiWooCartRecovery
 */

namespace AiWooCartRecovery;

defined( 'ABSPATH' ) || exit;

/**
 * Boots every component after WordPress and WooCommerce have loaded.
 */
class Plugin {

	/**
	 * Singleton.
	 *
	 * @var self|null
	 */
	private static $instance = null;

	/**
	 * Instance.
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Register hooks.
	 */
	public function init(): void {
		Database::maybe_upgrade();
		Database::migrate_delay_seconds();
		Database::ensure_unrecovered_campaign();
		Settings::install_defaults();

		if ( is_admin() ) {
			( new Admin\Admin() )->init();
		}

		( new Privacy() )->init();

		add_action( 'wp_initialize_site', array( $this, 'install_new_site' ), 20 );
		add_filter( 'plugin_action_links_' . AIWC_PLUGIN_BASENAME, array( $this, 'action_links' ) );

		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( $this, 'woocommerce_missing_notice' ) );
			return;
		}

		add_action( 'woocommerce_init', array( $this, 'repair_carts' ) );

		( new CartTracker() )->init();
		( new CheckoutIntegration() )->init();
		( new CheckoutBlocksIntegration() )->init();
		( new RecoveryScheduler() )->init();
		( new RecoveryLink() )->init();
		( new OrderTracker() )->init();
		( new Frontend\Storefront() )->init();
	}

	/**
	 * Repair cart statuses only after WooCommerce can query orders.
	 */
	public function repair_carts(): void {
		if ( (string) get_option( 'aiwc_cart_status_repair', '' ) !== AIWC_DB_VERSION ) {
			Database::repair_cart_statuses();
			update_option( 'aiwc_cart_status_repair', AIWC_DB_VERSION, false );
		}
		if ( '1' !== (string) get_option( 'aiwc_checkout_recovered_repair', '' ) ) {
			Database::recover_checked_out_carts();
			update_option( 'aiwc_checkout_recovered_repair', '1', false );
		}
	}

	/**
	 * Install tables when a new site is created on a multisite network.
	 *
	 * @param \WP_Site $site New site.
	 */
	public function install_new_site( $site ): void {
		if ( ! $site instanceof \WP_Site ) {
			return;
		}
		switch_to_blog( (int) $site->blog_id );
		Activator::activate_site();
		restore_current_blog();
	}

	/**
	 * Settings shortcut on the plugins screen.
	 *
	 * @param string[] $links Existing links.
	 * @return string[]
	 */
	public function action_links( array $links ): array {
		$url = admin_url( 'admin.php?page=aiwc-settings-general' );
		array_unshift(
			$links,
			'<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</a>'
		);
		return $links;
	}

	/**
	 * Admin notice when WooCommerce is not active.
	 */
	public function woocommerce_missing_notice(): void {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		echo '<div class="notice notice-error"><p>';
		echo esc_html__( 'SaleBridge – Abandoned Cart Recovery for WooCommerce needs WooCommerce to be installed and active.', 'salebridge-abandoned-cart-recovery-for-woocommerce' );
		echo '</p></div>';
	}
}
