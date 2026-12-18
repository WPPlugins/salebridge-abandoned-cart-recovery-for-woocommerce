# Troubleshooting

## The plugin will not track carts

- WooCommerce must be active.
- General Settings must have cart recovery and the relevant guest or logged-in tracking option enabled.
- Add a product on the storefront, not only in wp-admin.
- Confirm the `{prefix}aiwc_carts` table exists. Reactivate the plugin if the table is missing.

## A cart never becomes abandoned

The check runs in Action Scheduler after the delay, measured from the latest cart or checkout activity. Confirm the server cron is calling `wp-cron.php`. In WooCommerce → Status → Scheduled Actions, look for the group `aiwc-cart-recovery`.

A checkout that is still being updated resets the timer. An order left in pending or on-hold is not treated as abandoned. An empty cart is marked expired.

## No email was sent

The cart needs a valid email address and no unsubscribe record. Recovery email and the campaign must be active. A paid or open order stops the sequence. Check Cart Recovery → Logs for `email / skipped` or `send_failed`.

## The recovery link does nothing

The link expires after the configured number of days. The token in the URL must still match the stored hash. If every product is out of stock or not purchasable, the cart is not rebuilt and a notice is shown.

## Checkout was interrupted

Cart and checkout hooks catch their own errors and write them to the plugin log. They are not supposed to change WooCommerce payment behaviour. If a Checkout Block shows a warning during place order, look for a PHP error from another plugin first, then check this plugin’s log.

## Duplicate messages

Each campaign has a send lock and will not send again after a successful, clicked, or converted log. A failed send can be retried up to three times.
