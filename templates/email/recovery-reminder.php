<?php
/**
 * Second recovery email.
 *
 * @package AiWooCartRecovery
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Template variable passed into layout.php.
$heading = __( 'Your cart is still waiting', 'salebridge-abandoned-cart-recovery-for-woocommerce' );
include __DIR__ . '/layout.php';
