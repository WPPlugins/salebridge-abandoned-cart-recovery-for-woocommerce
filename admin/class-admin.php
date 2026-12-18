<?php
/**
 * WordPress admin menus.
 *
 * @package AiWooCartRecovery
 */

namespace AiWooCartRecovery\Admin;

use AiWooCartRecovery\Database;
use AiWooCartRecovery\Settings;
use AiWooCartRecovery\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Admin bootstrap.
 */
class Admin {

	/**
	 * Register menus, assets, and form handlers.
	 */
	public function init(): void {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_init', array( $this, 'redirect_analytics' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_notices', array( $this, 'notice' ) );
		add_action( 'admin_post_aiwc_save_settings', array( $this, 'save_settings' ) );
		add_action( 'admin_post_aiwc_save_campaign', array( $this, 'save_campaign' ) );
		add_action( 'admin_post_aiwc_delete_campaign', array( $this, 'delete_campaign' ) );
		add_action( 'admin_post_aiwc_cart_action', array( $this, 'cart_action' ) );
		add_action( 'admin_post_aiwc_clear_logs', array( $this, 'clear_logs' ) );
		add_action( 'admin_post_aiwc_clear_carts', array( $this, 'clear_carts' ) );
		add_action( 'admin_post_aiwc_delete_cart', array( $this, 'delete_cart' ) );
		( new AdminAjax() )->init();
	}

	/**
	 * Top-level menu and submenus.
	 */
	public function menu(): void {
		$cap = Support::capability();
		add_menu_page(
			__( 'Cart Recovery', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
			__( 'Cart Recovery', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
			$cap,
			'aiwc-dashboard',
			array( $this, 'dashboard' ),
			'dashicons-cart',
			56
		);

		$pages = array(
			'aiwc-dashboard'        => array( __( 'Dashboard', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), 'dashboard' ),
			'aiwc-carts'            => array( __( 'Abandoned Carts', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), 'carts' ),
			'aiwc-campaigns'        => array( __( 'Campaigns', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), 'campaigns' ),
			'aiwc-settings-email'   => array( __( 'Email Settings', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), 'settings_email' ),
			'aiwc-settings-general' => array( __( 'General Settings', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), 'settings_general' ),
			'aiwc-logs'             => array( __( 'Logs', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), 'logs' ),
		);

		foreach ( $pages as $slug => $page ) {
			add_submenu_page( 'aiwc-dashboard', $page[0], $page[0], $cap, $slug, array( $this, $page[1] ) );
		}
	}

	/**
	 * Admin CSS and JS on plugin screens only.
	 *
	 * @param string $hook Current screen hook.
	 */
	public function assets( string $hook ): void {
		if ( false === strpos( $hook, 'aiwc-' ) && false === strpos( $hook, 'ai-cart-recovery' ) ) {
			return;
		}
		$css_file = plugin_dir_path( AIWC_PLUGIN_FILE ) . 'admin/css/admin.css';
		$js_file  = plugin_dir_path( AIWC_PLUGIN_FILE ) . 'admin/js/admin.js';
		$css_ver  = AIWC_VERSION . '.' . ( is_readable( $css_file ) ? (string) filemtime( $css_file ) : '0' );
		$js_ver   = AIWC_VERSION . '.' . ( is_readable( $js_file ) ? (string) filemtime( $js_file ) : '0' );
		wp_enqueue_style( 'sbcr-admin', plugins_url( 'admin/css/admin.css', AIWC_PLUGIN_FILE ), array(), $css_ver );
		wp_enqueue_script( 'sbcr-admin', plugins_url( 'admin/js/admin.js', AIWC_PLUGIN_FILE ), array(), $js_ver, true );
		wp_localize_script(
			'sbcr-admin',
			'sbcrAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'sbcr_ajax' ),
			)
		);
	}

	/**
	 * Screen callbacks.
	 */
	public function dashboard(): void {
		( new Dashboard() )->render();
	}

	/**
	 * Carts screen.
	 */
	public function carts(): void {
		( new Carts() )->render();
	}

	/**
	 * Campaigns screen.
	 */
	public function campaigns(): void {
		( new Campaigns() )->render();
	}

	/**
	 * The old Analytics screen now lives on the dashboard.
	 */
	public function redirect_analytics(): void {
		if ( wp_doing_ajax() || ! isset( $_GET['page'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		if ( 'aiwc-analytics' !== sanitize_key( wp_unslash( $_GET['page'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		if ( ! Support::can_manage() ) {
			return;
		}
		$url = admin_url( 'admin.php?page=aiwc-dashboard' );
		foreach ( array( 'range', 'start', 'end' ) as $key ) {
			if ( isset( $_GET[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$url = add_query_arg( $key, sanitize_text_field( wp_unslash( $_GET[ $key ] ) ), $url ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			}
		}
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Email settings.
	 */
	public function settings_email(): void {
		( new SettingsPage( 'email' ) )->render();
	}

	/**
	 * General settings.
	 */
	public function settings_general(): void {
		( new SettingsPage( 'general' ) )->render();
	}

	/**
	 * Logs screen.
	 */
	public function logs(): void {
		( new LogsPage() )->render();
	}

	/**
	 * Show a one-time admin notice.
	 */
	public function notice(): void {
		$this->testing_notice();
		$notice = get_transient( 'sbcr_notice_' . get_current_user_id() );
		if ( ! is_array( $notice ) || empty( $notice['message'] ) ) {
			return;
		}
		delete_transient( 'sbcr_notice_' . get_current_user_id() );
		$class = 'error' === ( $notice['type'] ?? '' ) ? 'notice-error' : 'notice-success';
		echo '<div class="notice ' . esc_attr( $class ) . ' is-dismissible"><p>' . esc_html( (string) $notice['message'] ) . '</p></div>';
	}

	/**
	 * Tell the merchant that timers are still on the testing clock.
	 */
	private function testing_notice(): void {
		if ( ! Support::can_manage() || Settings::is_production() ) {
			return;
		}
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 0 !== strpos( $page, 'aiwc-' ) ) {
			return;
		}
		$url = admin_url( 'admin.php?page=aiwc-settings-general#aiwc-timing_mode' );
		echo '<div class="notice notice-warning aiwc-testing-notice"><p class="aiwc-testing-notice__title">' . esc_html__( 'Testing mode', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</p>';
		echo '<p>' . esc_html__( 'Recovery timers are using hours, minutes, and seconds.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . ' ';
		echo '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Change to production mode', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</a></p></div>';
	}

	/**
	 * Store a one-time notice.
	 *
	 * @param string $type success or error.
	 * @param string $message Message.
	 */
	public static function flash( string $type, string $message ): void {
		set_transient(
			'sbcr_notice_' . get_current_user_id(),
			array(
				'type'    => $type,
				'message' => $message,
			),
			60
		);
	}

	/**
	 * Save one settings section.
	 */
	public function save_settings(): void {
		if ( ! Support::can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to change these settings.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) );
		}
		check_admin_referer( 'aiwc_save_settings' );
		$input = isset( $_POST['aiwc'] ) && is_array( $_POST['aiwc'] ) ? map_deep( wp_unslash( $_POST['aiwc'] ), 'sanitize_text_field' ) : array();
		Settings::update( $input );
		$this->sync_campaign_delays( $input );
		$redirect = isset( $_POST['redirect'] ) ? esc_url_raw( wp_unslash( $_POST['redirect'] ) ) : admin_url( 'admin.php?page=aiwc-settings-general' );
		self::flash( 'success', __( 'Settings saved.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) );
		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * Update the seeded campaign delays from the email screen.
	 *
	 * @param array<string, mixed> $input Submitted settings.
	 */
	private function sync_campaign_delays( array $input ): void {
		$map = array(
			'email_delay_1' => 'Recovery email 1',
			'email_delay_2' => 'Recovery email 2',
			'email_delay_3' => 'Recovery email 3',
		);
		foreach ( Database::get_campaigns() as $campaign ) {
		foreach ( $map as $key => $name ) {
			if ( $campaign['campaign_name'] !== $name ) {
				continue;
			}
			if ( ! isset( $input[ $key . '_days' ] ) && ! isset( $input[ $key . '_hours' ] ) && ! isset( $input[ $key . '_minutes' ] ) && ! isset( $input[ $key . '_seconds' ] ) ) {
				continue;
			}
			$seconds = isset( $input[ $key . '_days' ] )
				? \AiWooCartRecovery\Settings::seconds_for_days( absint( $input[ $key . '_days' ] ) )
				: \AiWooCartRecovery\Settings::combine_duration(
					absint( $input[ $key . '_hours' ] ?? 0 ),
					absint( $input[ $key . '_minutes' ] ?? 0 ),
					absint( $input[ $key . '_seconds' ] ?? 0 )
				);
			Database::save_campaign(
				array(
					'campaign_name'       => $campaign['campaign_name'],
					'campaign_type'       => $campaign['campaign_type'],
					'channel'             => $campaign['channel'],
					'delay_total_seconds' => $seconds,
					'ai_enabled'          => 0,
					'coupon_enabled'      => $campaign['coupon_enabled'],
					'is_active'           => $campaign['is_active'],
				),
				(int) $campaign['id']
			);
		}
		}
		$this->sync_unrecovered_email( $input );
	}

	/**
	 * Turn the last unrecovered email on or off and store its delay.
	 *
	 * @param array<string, mixed> $input Submitted settings.
	 */
	private function sync_unrecovered_email( array $input ): void {
		if ( ! isset( $input['unrecovered_email_enabled'] ) && ! isset( $input['email_delay_unrecovered_days'] ) && ! isset( $input['email_delay_unrecovered_hours'] ) && ! isset( $input['email_delay_unrecovered_minutes'] ) && ! isset( $input['email_delay_unrecovered_seconds'] ) ) {
			return;
		}
		foreach ( Database::get_campaigns() as $campaign ) {
			if ( 'Unrecovered email' !== (string) $campaign['campaign_name'] ) {
				continue;
			}
			$seconds = Database::campaign_delay_seconds( $campaign );
			if ( isset( $input['email_delay_unrecovered_days'] ) ) {
				$seconds = \AiWooCartRecovery\Settings::seconds_for_days( absint( $input['email_delay_unrecovered_days'] ) );
			} elseif ( isset( $input['email_delay_unrecovered_hours'] ) || isset( $input['email_delay_unrecovered_minutes'] ) || isset( $input['email_delay_unrecovered_seconds'] ) ) {
				$seconds = \AiWooCartRecovery\Settings::combine_duration(
					absint( $input['email_delay_unrecovered_hours'] ?? 0 ),
					absint( $input['email_delay_unrecovered_minutes'] ?? 0 ),
					absint( $input['email_delay_unrecovered_seconds'] ?? 0 )
				);
			}
			$active = isset( $input['unrecovered_email_enabled'] ) ? ( 'yes' === $input['unrecovered_email_enabled'] ? 1 : 0 ) : (int) $campaign['is_active'];
			Database::save_campaign(
				array(
					'campaign_name'       => $campaign['campaign_name'],
					'campaign_type'       => 'unrecovered',
					'channel'             => 'email',
					'delay_total_seconds' => $seconds,
					'ai_enabled'          => 0,
					'coupon_enabled'      => $campaign['coupon_enabled'],
					'is_active'           => $active,
				),
				(int) $campaign['id']
			);
		}
	}

	/**
	 * Create or update a campaign.
	 */
	public function save_campaign(): void {
		if ( ! Support::can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to change campaigns.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) );
		}
		check_admin_referer( 'aiwc_save_campaign' );
		$data = isset( $_POST['campaign'] ) && is_array( $_POST['campaign'] ) ? map_deep( wp_unslash( $_POST['campaign'] ), 'sanitize_text_field' ) : array();
		$id   = isset( $_POST['campaign_id'] ) ? absint( $_POST['campaign_id'] ) : 0;
		Database::save_campaign( $data, $id );
		self::flash( 'success', __( 'Campaign saved.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) );
		wp_safe_redirect( admin_url( 'admin.php?page=aiwc-campaigns' ) );
		exit;
	}

	/**
	 * Delete a campaign.
	 */
	public function delete_campaign(): void {
		if ( ! Support::can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to delete campaigns.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) );
		}
		check_admin_referer( 'aiwc_delete_campaign' );
		Database::delete_campaign( isset( $_POST['campaign_id'] ) ? absint( $_POST['campaign_id'] ) : 0 );
		self::flash( 'success', __( 'Campaign deleted.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) );
		wp_safe_redirect( admin_url( 'admin.php?page=aiwc-campaigns' ) );
		exit;
	}

	/**
	 * Cart row actions that change state.
	 */
	public function cart_action(): void {
		if ( ! Support::can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to manage carts.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) );
		}
		check_admin_referer( 'aiwc_cart_action' );
		$cart_id = isset( $_POST['cart_id'] ) ? absint( $_POST['cart_id'] ) : 0;
		$op      = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		$result  = ( new Carts() )->handle( $cart_id, $op );
		self::flash( '' === $result ? 'success' : 'error', '' === $result ? __( 'Cart updated.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) : $result );
		wp_safe_redirect( admin_url( 'admin.php?page=aiwc-carts&cart_id=' . $cart_id ) );
		exit;
	}

	/**
	 * Clear operational logs.
	 */
	public function clear_logs(): void {
		if ( ! Support::can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to clear logs.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) );
		}
		check_admin_referer( 'aiwc_clear_logs' );
		Database::clear_logs();
		self::flash( 'success', __( 'Logs cleared.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) );
		wp_safe_redirect( admin_url( 'admin.php?page=aiwc-logs' ) );
		exit;
	}

	/**
	 * Delete every tracked cart.
	 */
	public function clear_carts(): void {
		if ( ! Support::can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to delete carts.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) );
		}
		check_admin_referer( 'aiwc_clear_carts' );
		foreach ( Database::all_cart_ids() as $cart_id ) {
			\AiWooCartRecovery\RecoveryScheduler::cancel_cart( $cart_id );
			Database::delete_cart( $cart_id );
		}
		self::flash( 'success', __( 'Cart list cleared.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) );
		wp_safe_redirect( admin_url( 'admin.php?page=aiwc-carts' ) );
		exit;
	}

	/**
	 * Delete one cart from a row action.
	 */
	public function delete_cart(): void {
		if ( ! Support::can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to delete carts.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) );
		}
		$cart_id = isset( $_GET['cart_id'] ) ? absint( wp_unslash( $_GET['cart_id'] ) ) : 0;
		check_admin_referer( 'aiwc_delete_cart_' . $cart_id );
		if ( $cart_id > 0 ) {
			\AiWooCartRecovery\RecoveryScheduler::cancel_cart( $cart_id );
			Database::delete_cart( $cart_id );
			self::flash( 'success', __( 'Cart deleted.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=aiwc-carts' ) );
		exit;
	}

	/**
	 * Date-range filter shared by dashboard and analytics.
	 */
	public static function range_form(): void {
		$range = Support::date_range_from_request();
		echo '<form method="get" id="aiwc-dashboard-range" class="aiwc-range">';
		echo '<input type="hidden" name="page" value="' . esc_attr( isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : 'aiwc-dashboard' ) . '" />'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		echo '<select name="range">';
		foreach ( array(
			'today'  => __( 'Today', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
			'7'      => __( 'Last 7 days', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
			'30'     => __( 'Last 30 days', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
			'90'     => __( 'Last 90 days', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
			'custom' => __( 'Custom range', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
		) as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '" ' . selected( $range['key'], $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
		$start = isset( $_GET['start'] ) ? sanitize_text_field( wp_unslash( $_GET['start'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$end   = isset( $_GET['end'] ) ? sanitize_text_field( wp_unslash( $_GET['end'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		echo '<span class="aiwc-custom-range">';
		echo '<input type="date" name="start" value="' . esc_attr( $start ) . '" />';
		echo '<input type="date" name="end" value="' . esc_attr( $end ) . '" />';
		echo '</span>';
		submit_button( __( 'Filter', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), 'secondary', '', false );
		echo '</form>';
	}
}
