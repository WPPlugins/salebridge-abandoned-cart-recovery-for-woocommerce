<?php
/**
 * First recovery email.
 *
 * Variables are prepared by EmailManager. Output is escaped here.
 *
 * @package AiWooCartRecovery
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Template variable passed into layout.php.
$heading = __( 'You left something in your cart', 'salebridge-abandoned-cart-recovery-for-woocommerce' );
include __DIR__ . '/layout.php';
