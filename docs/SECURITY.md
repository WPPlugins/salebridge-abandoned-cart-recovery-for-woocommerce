# Security checklist

- Admin actions use `manage_woocommerce` when WooCommerce is active, otherwise `manage_options`.
- Settings, campaigns, cart actions, and log deletion use nonces and `admin-post.php`.
- Connection tests use a nonce, the same capability, and a per-user rate limit.
- Settings output is escaped. Email copy is plain text escaped in the template.
- Cart queries use `$wpdb->prepare()`. Table names come from the current prefix plus a fixed suffix list.
- Recovery tokens are 256-bit random values. The database stores `hash('sha256')`. Comparison uses `hash_equals()`.
- Unsubscribe handling uses a signed request. Unsubscribed addresses are not emailed.
- Secrets are not localised to JavaScript.
- Logs pass through a redaction step for emails, phone numbers, and bearer-style tokens.
- Recovery clicks are rate-limited with a short-lived transient. The client address is hashed with the site salt and is not stored in a plugin table.
- The recovery cookie is `HttpOnly`, `SameSite=Lax`, and `Secure` on HTTPS. It exists to restore the cart and attribute the order.
- Personal data export and erasure are registered with WordPress.
- Card data is not read or stored.
- Coupons are created only by `WC_Coupon` after the admin limits pass.
- Uninstall does not drop tables unless an administrator enabled that option first.
