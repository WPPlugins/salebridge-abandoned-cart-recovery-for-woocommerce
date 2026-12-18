<?php
/**
 * Campaigns screen.
 *
 * @package AiWooCartRecovery
 */

namespace AiWooCartRecovery\Admin;

use AiWooCartRecovery\Database;
use AiWooCartRecovery\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Create and edit recovery campaigns.
 */
class Campaigns {

	/**
	 * Render the campaign list and form.
	 */
	public function render(): void {
		if ( ! Support::can_manage() ) {
			return;
		}
		$edit = null;
		if ( isset( $_GET['edit'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$edit = Database::get_campaign( absint( $_GET['edit'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}

		echo '<div class="wrap aiwc-wrap aiwc-campaigns">';
		echo '<header class="aiwc-sales-top"><div><p class="aiwc-eyebrow">' . esc_html__( 'Cart recovery', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</p>';
		echo '<h1 class="aiwc-sales-title">' . esc_html__( 'Recovery campaigns', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</h1></div></header>';
		echo '<p class="aiwc-lead">' . esc_html__( 'Each active campaign sends once for an abandoned cart. The delay starts when the previous email was sent. The first email starts when the cart is abandoned.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</p>';
		echo '<div class="aiwc-list-card"><table class="widefat striped"><thead><tr>';
		foreach ( array( __( 'Name', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), __( 'Type', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), __( 'Delay', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), __( 'Coupon', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), __( 'Active', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), __( 'Actions', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) ) as $heading ) {
			echo '<th>' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( Database::get_campaigns() as $campaign ) {
			if ( 'email' !== (string) $campaign['channel'] ) {
				continue;
			}
			$edit_url = admin_url( 'admin.php?page=aiwc-campaigns&edit=' . (int) $campaign['id'] );
			echo '<tr>';
			echo '<td>' . esc_html( (string) $campaign['campaign_name'] ) . '</td>';
			echo '<td>' . esc_html( $this->type_label( (string) $campaign['campaign_type'] ) ) . '</td>';
			$delay_seconds = Database::campaign_delay_seconds( $campaign );
			if ( \AiWooCartRecovery\Settings::is_production() ) {
				$day   = \AiWooCartRecovery\Settings::day_choice_for_seconds( $delay_seconds );
				$label = \AiWooCartRecovery\Settings::day_choices()[ (string) $day ];
				echo '<td>' . esc_html( $label ) . '</td>';
			} else {
				$parts = \AiWooCartRecovery\Settings::split_duration( $delay_seconds );
				echo '<td>' . esc_html( sprintf( '%02dh %02dm %02ds', $parts['hours'], $parts['minutes'], $parts['seconds'] ) ) . '</td>';
			}
			echo '<td>' . wp_kses( $this->flag( ! empty( $campaign['coupon_enabled'] ) ), array( 'span' => array( 'class' => true ) ) ) . '</td>';
			echo '<td>' . wp_kses( $this->flag( ! empty( $campaign['is_active'] ) ), array( 'span' => array( 'class' => true ) ) ) . '</td>';
			echo '<td class="aiwc-row-actions"><a class="button" href="' . esc_url( $edit_url ) . '">' . esc_html__( 'Edit', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</a>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			wp_nonce_field( 'aiwc_delete_campaign' );
			echo '<input type="hidden" name="action" value="aiwc_delete_campaign" />';
			echo '<input type="hidden" name="campaign_id" value="' . esc_attr( (string) (int) $campaign['id'] ) . '" />';
			echo '<button type="submit" class="button aiwc-delete-campaign">' . esc_html__( 'Delete', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</button>';
			echo '</form></td>';
			echo '</tr>';
		}
		echo '</tbody></table></div>';

		echo '<section class="aiwc-settings-card">';
		echo '<h2>' . esc_html( $edit ? __( 'Edit campaign', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) : __( 'Add campaign', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) ) . '</h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'aiwc_save_campaign' );
		echo '<input type="hidden" name="action" value="aiwc_save_campaign" />';
		echo '<input type="hidden" name="campaign_id" value="' . esc_attr( (string) ( $edit['id'] ?? 0 ) ) . '" />';
		echo '<table class="form-table"><tbody>';
		$this->text( 'campaign_name', __( 'Name', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), (string) ( $edit['campaign_name'] ?? '' ) );
		echo '<input type="hidden" name="campaign[channel]" value="email" />';
		$this->select(
			'campaign_type',
			__( 'Type', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
			array(
				'recovery' => __( 'First recovery', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
				'reminder' => __( 'Reminder', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
				'final'       => __( 'Final', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
				'unrecovered' => __( 'Unrecovered notice', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
			),
			(string) ( $edit['campaign_type'] ?? 'recovery' )
		);
		$parts = \AiWooCartRecovery\Settings::split_duration( $edit ? Database::campaign_delay_seconds( $edit ) : 900 );
		SettingsPage::duration_fields( 'campaign', 'delay', __( 'Delay', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), $parts );
		$this->checkbox( 'coupon_enabled', __( 'Allow a coupon when the coupon rules pass', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), ! empty( $edit['coupon_enabled'] ) );
		$this->checkbox( 'is_active', __( 'Active', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), ! $edit || ! empty( $edit['is_active'] ) );
		echo '</tbody></table>';
		echo '<div class="aiwc-settings-footer">';
		submit_button( __( 'Save campaign', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) );
		echo '</div></form></section></div>';
	}

	/**
	 * Readable campaign type.
	 *
	 * @param string $type Stored type.
	 */
	private function type_label( string $type ): string {
		$labels = array(
			'recovery'    => __( 'First recovery', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
			'reminder'    => __( 'Reminder', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
			'final'       => __( 'Final', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
			'unrecovered' => __( 'Unrecovered notice', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
		);
		return $labels[ $type ] ?? $type;
	}

	/**
	 * True or false marker for the list.
	 *
	 * @param bool $on Whether the value is on.
	 */
	private function flag( bool $on ): string {
		return '<span class="aiwc-flag ' . ( $on ? 'is-true' : 'is-false' ) . '">' . esc_html( $on ? __( 'True', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) : __( 'False', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) ) . '</span>';
	}

	/**
	 * Text field.
	 *
	 * @param string $name Name.
	 * @param string $label Label.
	 * @param string $value Value.
	 */
	private function text( string $name, string $label, string $value ): void {
		echo '<tr><th><label for="aiwc-' . esc_attr( $name ) . '">' . esc_html( $label ) . '</label></th><td>';
		echo '<input type="text" class="regular-text" id="aiwc-' . esc_attr( $name ) . '" name="campaign[' . esc_attr( $name ) . ']" value="' . esc_attr( $value ) . '" /></td></tr>';
	}

	/**
	 * Select field.
	 *
	 * @param string               $name Name.
	 * @param string               $label Label.
	 * @param array<string, string> $options Options.
	 * @param string               $current Current value.
	 */
	private function select( string $name, string $label, array $options, string $current ): void {
		echo '<tr><th><label for="aiwc-' . esc_attr( $name ) . '">' . esc_html( $label ) . '</label></th><td><select id="aiwc-' . esc_attr( $name ) . '" name="campaign[' . esc_attr( $name ) . ']">';
		foreach ( $options as $value => $option_label ) {
			echo '<option value="' . esc_attr( $value ) . '" ' . selected( $current, $value, false ) . '>' . esc_html( $option_label ) . '</option>';
		}
		echo '</select></td></tr>';
	}

	/**
	 * Checkbox that always submits a value.
	 *
	 * @param string $name Name.
	 * @param string $label Label.
	 * @param bool   $checked Checked.
	 */
	private function checkbox( string $name, string $label, bool $checked ): void {
		echo '<tr><th>' . esc_html( $label ) . '</th><td>';
		echo '<input type="hidden" name="campaign[' . esc_attr( $name ) . ']" value="0" />';
		SettingsPage::switch_control( 'campaign[' . $name . ']', $checked, '1' );
		echo '</td></tr>';
	}
}
