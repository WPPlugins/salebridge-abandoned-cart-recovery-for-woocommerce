<?php
/**
 * Last notice after the recovery emails, with a Recover now button.
 *
 * @package AiWooCartRecovery
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Template variable passed into layout.php.
$heading = __( 'Recover your cart now', 'salebridge-abandoned-cart-recovery-for-woocommerce' );
include __DIR__ . '/layout.php';
