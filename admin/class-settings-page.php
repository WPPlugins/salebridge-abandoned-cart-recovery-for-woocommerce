<?php
/**
 * Settings screens.
 *
 * @package AiWooCartRecovery
 */

namespace AiWooCartRecovery\Admin;

use AiWooCartRecovery\Database;
use AiWooCartRecovery\Settings;
use AiWooCartRecovery\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Renders one settings section.
 */
class SettingsPage {

	/**
	 * Section key.
	 *
	 * @var string
	 */
	private $section;

	/**
	 * Constructor.
	 *
	 * @param string $section general or email.
	 */
	public function __construct( string $section ) {
		$this->section = $section;
	}

	/**
	 * Render the section.
	 */
	public function render(): void {
		if ( ! Support::can_manage() ) {
			return;
		}
		$settings = Settings::all();
		$titles   = array(
			'general' => __( 'General settings', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
			'email'   => __( 'Email settings', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
		);
		$title = $titles[ $this->section ] ?? $titles['general'];
		echo '<div class="wrap aiwc-wrap aiwc-settings">';
		echo '<header class="aiwc-sales-top"><div><p class="aiwc-eyebrow">' . esc_html__( 'Cart recovery', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</p>';
		echo '<h1 class="aiwc-sales-title">' . esc_html( $title ) . '</h1></div></header>';
		echo '<form method="post" class="aiwc-settings-card" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'aiwc_save_settings' );
		echo '<input type="hidden" name="action" value="aiwc_save_settings" />';
		echo '<input type="hidden" name="redirect" value="' . esc_url( admin_url( 'admin.php?page=aiwc-settings-' . $this->section ) ) . '" />';
		echo '<table class="form-table"><tbody>';
		if ( 'email' === $this->section ) {
			$this->email( $settings );
		} else {
			$this->general( $settings );
		}
		echo '</tbody></table>';
		echo '<div class="aiwc-settings-footer">';
		submit_button( __( 'Save settings', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) );
		echo '</div></form></div>';
	}

	/**
	 * General, coupon, tracking, and retention settings.
	 *
	 * @param array<string, mixed> $settings Settings.
	 */
	private function general( array $settings ): void {
		$this->yesno( 'enabled', __( 'Enable cart recovery', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), $settings );
		$this->select(
			'timing_mode',
			__( 'Timing mode', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
			array(
				'production' => __( 'Production mode', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
				'testing'    => __( 'Testing mode', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
			),
			'production' === (string) ( $settings['timing_mode'] ?? 'testing' ) ? 'production' : 'testing'
		);
		echo '<tr><td colspan="2"><p class="description">' . esc_html__( 'Production uses the same day list for every timer. Testing keeps hours, minutes, and seconds.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</p></td></tr>';
		$abandonment = Settings::split_duration( Settings::abandonment_seconds() );
		self::duration_fields(
			'aiwc',
			'abandonment',
			__( 'Abandonment delay', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
			$abandonment
		);
		$this->yesno( 'track_carts', __( 'Track carts', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), $settings );
		$this->yesno( 'track_guests', __( 'Track guest carts', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), $settings, 'aiwc-when-track' );
		$this->yesno( 'track_logged_in', __( 'Track logged-in customers', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), $settings, 'aiwc-when-track' );
		$this->days( 'data_retention_days', __( 'Keep finished carts for this many days', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), (string) $settings['data_retention_days'] );
		$this->yesno( 'delete_data_on_uninstall', __( 'Delete plugin data when the plugin is deleted', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), $settings );
		$this->yesno( 'coupon_enabled', __( 'Allow unique recovery coupons', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), $settings );
		$this->select(
			'coupon_type',
			__( 'Coupon type', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
			array(
				'percent' => __( 'Percentage', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
				'fixed'   => __( 'Fixed cart amount', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
			),
			(string) $settings['coupon_type'],
			'aiwc-when-coupon'
		);
		$this->text( 'coupon_amount', __( 'Maximum percentage, or fixed amount', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), (string) $settings['coupon_amount'], 'aiwc-when-coupon' );
		$this->text( 'coupon_min_amount', __( 'Minimum cart amount', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), (string) $settings['coupon_min_amount'], 'aiwc-when-coupon' );
		$this->text( 'coupon_max_discount', __( 'Maximum discount amount (0 for no cap)', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), (string) $settings['coupon_max_discount'], 'aiwc-when-coupon' );
		$this->days( 'coupon_expiry_days', __( 'Coupon expiry in days', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), (string) $settings['coupon_expiry_days'], 'aiwc-when-coupon' );
		$this->yesno( 'coupon_individual_use', __( 'Coupon cannot be combined with other coupons', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), $settings, 'aiwc-when-coupon' );
		$this->text( 'coupon_usage_limit', __( 'Coupon usage limit', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), (string) $settings['coupon_usage_limit'], 'aiwc-when-coupon' );
		$this->text( 'coupon_product_ids', __( 'Limit coupon to product IDs, comma-separated', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), (string) $settings['coupon_product_ids'], 'aiwc-when-coupon' );
		$this->yesno( 'recovery_links_enabled', __( 'Enable recovery links', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), $settings );
		$this->days( 'recovery_link_days', __( 'Recovery link expiry in days', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), (string) $settings['recovery_link_days'], 'aiwc-when-links' );
		$this->days( 'attribution_window_days', __( 'Attribute an order to a recovery click for this many days', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), (string) $settings['attribution_window_days'], 'aiwc-when-links' );
	}

	/**
	 * Email settings.
	 *
	 * @param array<string, mixed> $settings Settings.
	 */
	private function email( array $settings ): void {
		$this->yesno( 'email_enabled', __( 'Send recovery email', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), $settings );
		$this->text( 'email_from_name', __( 'Sender name', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), (string) $settings['email_from_name'] );
		$this->text( 'email_from_address', __( 'Sender email', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), (string) $settings['email_from_address'] );
		$delays = $this->delays();
		echo '<tr><td colspan="2"><p class="description">' . esc_html__( 'Each delay is its own countdown. The first email starts when the cart is abandoned. The next email starts a new countdown when the previous email is sent.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</p></td></tr>';
		self::duration_fields( 'aiwc', 'email_delay_1', __( 'First email delay', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), Settings::split_duration( (int) ( $delays['Recovery email 1'] ?? 900 ) ) );
		self::duration_fields( 'aiwc', 'email_delay_2', __( 'Second email delay', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), Settings::split_duration( (int) ( $delays['Recovery email 2'] ?? 86400 ) ) );
		self::duration_fields( 'aiwc', 'email_delay_3', __( 'Third email delay', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), Settings::split_duration( (int) ( $delays['Recovery email 3'] ?? 172800 ) ) );
		$unrecovered_on = false;
		foreach ( Database::get_campaigns() as $campaign ) {
			if ( 'Unrecovered email' === (string) $campaign['campaign_name'] ) {
				$unrecovered_on = ! empty( $campaign['is_active'] );
			}
		}
		$settings['unrecovered_email_enabled'] = $unrecovered_on ? 'yes' : 'no';
		$this->yesno( 'unrecovered_email_enabled', __( 'Send the unrecovered email', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), $settings );
		echo '<tr><td colspan="2"><p class="description">' . esc_html__( 'Leave this off if you do not want that email. The cart is still marked Unrecovered after the last recovery email. Turn it on to send one last message with a Recover now button. That button restores the cart and opens checkout.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</p></td></tr>';
		self::duration_fields( 'aiwc', 'email_delay_unrecovered', __( 'Unrecovered email delay', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), Settings::split_duration( (int) ( $delays['Unrecovered email'] ?? 259200 ) ) );
		$this->textarea( 'email_intro_recovery', __( 'Optional note above the first email', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), (string) $settings['email_intro_recovery'] );
		$this->textarea( 'email_intro_reminder', __( 'Optional note above the second email', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), (string) $settings['email_intro_reminder'] );
		$this->textarea( 'email_intro_final', __( 'Optional note above the final email', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), (string) $settings['email_intro_final'] );
		$this->textarea( 'email_intro_unrecovered', __( 'Optional note above the unrecovered email', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), (string) $settings['email_intro_unrecovered'] );
		echo '<tr><th>' . esc_html__( 'Connection', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</th><td><button type="button" class="button aiwc-test" data-test="email">' . esc_html__( 'Send a test email', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</button> <span class="aiwc-test-result"></span><p class="description">' . esc_html__( 'Delivery uses wp_mail(). Install an SMTP plugin if the host mailer is not reliable.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</p></td></tr>';
	}

	/**
	 * Current delay of each seeded campaign.
	 *
	 * @return array<string, int>
	 */
	private function delays(): array {
		$delays = array();
		foreach ( Database::get_campaigns() as $campaign ) {
			$delays[ (string) $campaign['campaign_name'] ] = Database::campaign_delay_seconds( $campaign );
		}
		return $delays;
	}

	/**
	 * Hours, minutes, and seconds dropdowns for one timer.
	 *
	 * @param string               $array Form array name.
	 * @param string               $prefix Field prefix. Fields are prefix_hours, prefix_minutes, and prefix_seconds.
	 * @param string               $label Row label.
	 * @param array{hours: int, minutes: int, seconds: int} $parts Current duration.
	 */
	public static function duration_fields( string $array, string $prefix, string $label, array $parts ): void {
		$total = Settings::combine_duration( (int) $parts['hours'], (int) $parts['minutes'], (int) $parts['seconds'] );
		echo '<tr><th><label for="' . esc_attr( $prefix . ( Settings::is_production() ? '-days' : '-hours' ) ) . '">' . esc_html( $label ) . '</label></th><td class="aiwc-duration">';
		if ( Settings::is_production() ) {
			$selected = (string) Settings::day_choice_for_seconds( $total );
			echo '<select id="' . esc_attr( $prefix . '-days' ) . '" name="' . esc_attr( $array ) . '[' . esc_attr( $prefix . '_days' ) . ']">';
			foreach ( Settings::day_choices() as $value => $option_label ) {
				echo '<option value="' . esc_attr( $value ) . '" ' . selected( $selected, $value, false ) . '>' . esc_html( $option_label ) . '</option>';
			}
			echo '</select>';
			echo '<p class="description">' . esc_html__( 'The countdown uses this choice.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</p>';
		} else {
			self::duration_select( $array, $prefix . '_hours', $prefix . '-hours', __( 'Hours', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), 168, (int) $parts['hours'] );
			self::duration_select( $array, $prefix . '_minutes', $prefix . '-minutes', __( 'Minutes', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), 59, (int) $parts['minutes'] );
			self::duration_select( $array, $prefix . '_seconds', $prefix . '-seconds', __( 'Seconds', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), 59, (int) $parts['seconds'] );
			echo '<p class="description">' . esc_html__( 'The countdown uses this exact time.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</p>';
		}
		echo '</td></tr>';
	}

	/**
	 * One unit dropdown.
	 *
	 * @param string $array Form array name.
	 * @param string $key Field key.
	 * @param string $id Element id.
	 * @param string $unit Unit label.
	 * @param int    $max Highest value.
	 * @param int    $current Selected value.
	 */
	private static function duration_select( string $array, string $key, string $id, string $unit, int $max, int $current ): void {
		echo '<label for="' . esc_attr( $id ) . '">' . esc_html( $unit ) . ' ';
		echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $array ) . '[' . esc_attr( $key ) . ']">';
		for ( $i = 0; $i <= $max; $i++ ) {
			echo '<option value="' . esc_attr( (string) $i ) . '" ' . selected( $current, $i, false ) . '>' . esc_html( sprintf( '%02d', $i ) ) . '</option>';
		}
		if ( $current > $max ) {
			echo '<option value="' . esc_attr( (string) $current ) . '" selected="selected">' . esc_html( sprintf( '%02d', $current ) ) . '</option>';
		}
		echo '</select></label> ';
	}

	/**
	 * A day field. Production uses the shared day list. Testing keeps the text field.
	 *
	 * @param string $key Setting key.
	 * @param string $label Label.
	 * @param string $value Stored days.
	 * @param string $row_class Optional row class.
	 */
	private function days( string $key, string $label, string $value, string $row_class = '' ): void {
		if ( ! Settings::is_production() ) {
			$this->text( $key, $label, $value, $row_class );
			return;
		}
		$this->select( $key, $label, Settings::day_choices(), (string) Settings::normalize_day_choice( absint( $value ) ), $row_class );
	}

	/**
	 * Yes/no checkbox. A hidden "no" is submitted when it is unchecked.
	 *
	 * @param string               $key Setting key.
	 * @param string               $label Label.
	 * @param array<string, mixed> $settings Settings.
	 */
	private function yesno( string $key, string $label, array $settings, string $row_class = '' ): void {
		$this->open_row( $row_class );
		echo '<th>' . esc_html( $label ) . '</th><td>';
		echo '<input type="hidden" name="aiwc[' . esc_attr( $key ) . ']" value="no" />';
		self::switch_control( 'aiwc[' . $key . ']', 'yes' === (string) $settings[ $key ], 'yes' );
		echo '</td></tr>';
	}

	/**
	 * True or false switch. A hidden field must still submit the off value.
	 *
	 * @param string $name Input name.
	 * @param bool   $checked Whether the switch is on.
	 * @param string $on_value Submitted value when the switch is on.
	 */
	public static function switch_control( string $name, bool $checked, string $on_value = '1' ): void {
		echo '<label class="aiwc-switch">';
		echo '<input type="checkbox" name="' . esc_attr( $name ) . '" value="' . esc_attr( $on_value ) . '" ' . checked( $checked, true, false ) . ' />';
		echo '<span class="aiwc-switch-ui" aria-hidden="true"></span>';
		echo '<span class="aiwc-switch-state" data-on="' . esc_attr__( 'True', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '" data-off="' . esc_attr__( 'False', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '"></span>';
		echo '</label>';
	}

	/**
	 * Text setting stored by the settings sanitiser.
	 *
	 * @param string $key Key.
	 * @param string $label Label.
	 * @param string $value Value.
	 */
	private function text( string $key, string $label, string $value, string $row_class = '' ): void {
		$this->open_row( $row_class );
		echo '<th><label for="aiwc-' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td>';
		echo '<input class="regular-text" type="text" id="aiwc-' . esc_attr( $key ) . '" name="aiwc[' . esc_attr( $key ) . ']" value="' . esc_attr( $value ) . '" /></td></tr>';
	}

	/**
	 * A field that updates a campaign rather than the settings option.
	 *
	 * @param string $key Key.
	 * @param string $label Label.
	 * @param string $value Value.
	 */
	private function plain( string $key, string $label, string $value ): void {
		$this->text( $key, $label, $value );
	}

	/**
	 * Textarea.
	 *
	 * @param string $key Key.
	 * @param string $label Label.
	 * @param string $value Value.
	 */
	private function textarea( string $key, string $label, string $value ): void {
		echo '<tr><th><label for="aiwc-' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td>';
		echo '<textarea class="large-text" rows="4" id="aiwc-' . esc_attr( $key ) . '" name="aiwc[' . esc_attr( $key ) . ']">' . esc_textarea( $value ) . '</textarea></td></tr>';
	}

	/**
	 * Select.
	 *
	 * @param string               $key Key.
	 * @param string               $label Label.
	 * @param array<string, string> $options Options.
	 * @param string               $current Current value.
	 */
	private function select( string $key, string $label, array $options, string $current, string $row_class = '' ): void {
		$this->open_row( $row_class );
		echo '<th><label for="aiwc-' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td><select id="aiwc-' . esc_attr( $key ) . '" name="aiwc[' . esc_attr( $key ) . ']">';
		foreach ( $options as $value => $option_label ) {
			echo '<option value="' . esc_attr( $value ) . '" ' . selected( $current, $value, false ) . '>' . esc_html( $option_label ) . '</option>';
		}
		echo '</select></td></tr>';
	}

	/**
	 * Optional row class for a setting that depends on another switch.
	 *
	 * @param string $row_class Class name.
	 */
	private function open_row( string $row_class ): void {
		if ( '' === $row_class ) {
			echo '<tr>';
			return;
		}
		echo '<tr class="' . esc_attr( $row_class ) . '">';
	}
}
