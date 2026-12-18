<?php
/**
 * Final recovery email.
 *
 * @package AiWooCartRecovery
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Template variable passed into layout.php.
$heading = __( 'A last note about your cart', 'salebridge-abandoned-cart-recovery-for-woocommerce' );
include __DIR__ . '/layout.php';
