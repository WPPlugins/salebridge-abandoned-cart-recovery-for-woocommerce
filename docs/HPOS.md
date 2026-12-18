# HPOS compatibility

The plugin declares compatibility with WooCommerce custom order tables and with Cart and Checkout Blocks.

Order reads and writes use the WooCommerce order API. The plugin does not query `wp_posts`, `wp_postmeta`, or the HPOS order tables directly.

Cart and recovery data live in this plugin’s own tables, using `$wpdb->prefix`.

Attribution meta stored on the order:

- `_aiwc_cart_id`
- `_aiwc_recovery_log_id`
- `_aiwc_attribution`

A paid status is taken from WooCommerce paid statuses. Pending, failed, cancelled, and fully refunded orders are excluded. Partial refunds reduce the net total.
