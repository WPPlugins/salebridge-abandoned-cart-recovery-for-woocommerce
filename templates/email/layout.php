<?php
/**
 * Shared responsive email layout.
 *
 * @package AiWooCartRecovery
 *
 * @var string $heading
 * @var string $customer_name
 * @var array  $items
 * @var string $cart_total_html
 * @var string $recovery_url
 * @var string $store_name
 * @var string $logo_url
 * @var string $coupon_code
 * @var string $message_body
 * @var string $intro
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Variables are supplied by EmailManager::render().
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title><?php echo esc_html( $heading ); ?></title>
</head>
<body style="margin:0;padding:0;background:#f4f5f7;font-family:Arial,sans-serif;color:#1d2327;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f5f7;padding:24px 0;">
<tr><td align="center">
<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#ffffff;border-radius:8px;overflow:hidden;">
<tr><td style="padding:24px 28px;background:#1d2327;color:#ffffff;">
	<?php if ( ! empty( $logo_url ) ) : ?>
		<img src="<?php echo esc_url( $logo_url ); ?>" alt="<?php echo esc_attr( $store_name ); ?>" width="140" style="display:block;margin-bottom:12px;max-width:140px;height:auto;" />
	<?php endif; ?>
	<p style="margin:0;font-size:13px;letter-spacing:0.04em;text-transform:uppercase;"><?php echo esc_html( $store_name ); ?></p>
	<h1 style="margin:8px 0 0;font-size:22px;line-height:1.3;"><?php echo esc_html( $heading ); ?></h1>
</td></tr>
<tr><td style="padding:28px;">
	<?php if ( ! empty( $intro ) ) : ?>
		<p style="margin:0 0 16px;"><?php echo esc_html( $intro ); ?></p>
	<?php endif; ?>
	<p style="margin:0 0 16px;white-space:pre-line;"><?php echo esc_html( $message_body ); ?></p>
	<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;">
		<?php foreach ( $items as $item ) : ?>
			<tr>
				<td style="padding:10px 0;border-bottom:1px solid #e6e8eb;width:72px;">
					<?php if ( ! empty( $item['image'] ) ) : ?>
						<img src="<?php echo esc_url( $item['image'] ); ?>" alt="" width="64" style="display:block;width:64px;height:auto;" />
					<?php endif; ?>
				</td>
				<td style="padding:10px 8px;border-bottom:1px solid #e6e8eb;">
					<strong><?php echo esc_html( (string) ( $item['name'] ?? '' ) ); ?></strong><br />
					<span style="color:#646970;"><?php echo esc_html( sprintf( /* translators: %d: quantity */ __( 'Qty %d', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), absint( $item['quantity'] ?? 1 ) ) ); ?></span>
				</td>
				<td style="padding:10px 0;border-bottom:1px solid #e6e8eb;text-align:right;">
					<?php
					if ( function_exists( 'wc_price' ) ) {
						echo wp_kses_post( wc_price( (float) ( $item['line_total'] ?? 0 ), array( 'currency' => $currency ) ) );
					} else {
						echo esc_html( (string) ( $item['line_total'] ?? '' ) );
					}
					?>
				</td>
			</tr>
		<?php endforeach; ?>
	</table>
	<p style="margin:16px 0;font-size:16px;"><strong><?php esc_html_e( 'Cart total', 'salebridge-abandoned-cart-recovery-for-woocommerce' ); ?>:</strong> <?php echo wp_kses_post( $cart_total_html ); ?></p>
	<?php if ( ! empty( $coupon_code ) ) : ?>
		<p style="margin:0 0 16px;padding:12px;background:#f6f7f7;border-radius:6px;">
			<?php
			echo esc_html(
				sprintf(
					/* translators: %s: coupon code */
					__( 'A single-use coupon is ready for this cart: %s', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
					$coupon_code
				)
			);
			?>
		</p>
	<?php endif; ?>
	<p style="margin:24px 0;">
		<a href="<?php echo esc_url( $recovery_url ); ?>" style="display:inline-block;background:#2271b1;color:#ffffff;text-decoration:none;padding:12px 22px;border-radius:4px;"><?php echo esc_html( ! empty( $button_label ) ? $button_label : __( 'Return to your cart', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) ); ?></a>
	</p>
	<p style="margin:0;color:#646970;font-size:12px;"><?php esc_html_e( 'Prices are calculated again when you return. This message does not confirm stock or a delivery date.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ); ?></p>
</td></tr>
</table>
</td></tr>
</table>
</body>
</html>
