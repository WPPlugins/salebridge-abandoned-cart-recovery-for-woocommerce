<?php
/**
 * Privacy tools.
 *
 * Cart email addresses are exported and erased through the WordPress personal
 * data tools. Payment details are never stored by this plugin.
 *
 * @package AiWooCartRecovery
 */

namespace AiWooCartRecovery;

defined( 'ABSPATH' ) || exit;

/**
 * Personal data exporter and eraser.
 */
class Privacy {

	/**
	 * Register exporter and eraser.
	 */
	public function init(): void {
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'register_eraser' ) );
	}

	/**
	 * Register the exporter.
	 *
	 * @param array<string, array<string, mixed>> $exporters Exporters.
	 * @return array<string, array<string, mixed>>
	 */
	public function register_exporter( array $exporters ): array {
		$exporters['salebridge-abandoned-cart-recovery-for-woocommerce'] = array(
			'exporter_friendly_name' => __( 'Abandoned cart recovery', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
			'callback'               => array( $this, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Register the eraser.
	 *
	 * @param array<string, array<string, mixed>> $erasers Erasers.
	 * @return array<string, array<string, mixed>>
	 */
	public function register_eraser( array $erasers ): array {
		$erasers['salebridge-abandoned-cart-recovery-for-woocommerce'] = array(
			'eraser_friendly_name' => __( 'Abandoned cart recovery', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
			'callback'             => array( $this, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Export carts and recovery messages for an email address.
	 *
	 * @param string $email Email.
	 * @param int    $page Page.
	 * @return array<string, mixed>
	 */
	public function export( string $email, int $page = 1 ): array {
		unset( $page );
		$items = array();
		foreach ( Database::carts_for_email( $email ) as $cart ) {
			$items[] = array(
				'group_id'    => 'aiwc-carts',
				'group_label' => __( 'Abandoned carts', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
				'item_id'     => 'aiwc-cart-' . (int) $cart['id'],
				'data'        => array(
					array(
						'name'  => __( 'Cart status', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
						'value' => (string) $cart['cart_status'],
					),
					array(
						'name'  => __( 'Name', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
						'value' => (string) $cart['customer_name'],
					),
					array(
						'name'  => __( 'Email', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
						'value' => (string) $cart['customer_email'],
					),
					array(
						'name'  => __( 'Phone', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
						'value' => (string) $cart['customer_phone'],
					),
					array(
						'name'  => __( 'Cart total', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
						'value' => (string) $cart['cart_total'] . ' ' . (string) $cart['currency'],
					),
					array(
						'name'  => __( 'Created', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
						'value' => (string) $cart['created_at'] . ' UTC',
					),
				),
			);
		}

		return array(
			'data' => $items,
			'done' => true,
		);
	}

	/**
	 * Delete cart records for an email address.
	 *
	 * @param string $email Email.
	 * @param int    $page Page.
	 * @return array<string, mixed>
	 */
	public function erase( string $email, int $page = 1 ): array {
		unset( $page );
		$removed = 0;
		foreach ( Database::carts_for_email( $email ) as $cart ) {
			RecoveryScheduler::cancel_cart( (int) $cart['id'] );
			Database::delete_cart( (int) $cart['id'] );
			++$removed;
		}
		Database::suppress( 'email', strtolower( sanitize_email( $email ) ) );

		return array(
			'items_removed'  => $removed > 0,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}
}
