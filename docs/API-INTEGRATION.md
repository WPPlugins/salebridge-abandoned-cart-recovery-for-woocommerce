# Email and recovery links

Credentials are entered in wp-admin and stored in the options table. They are not printed in full after saving and they are not passed to storefront JavaScript.

## Email and SMTP

The plugin calls `wp_mail()`. To use SMTP, install a maintained SMTP plugin and send the test email from Email Settings. The test is delivered to the WordPress admin email address. A successful test only proves that `wp_mail()` accepted the message. Confirm the mailbox as well.

## Recovery URL

A recovery link looks like `https://example.com/?aiwc_recover=` followed by a 64-character token. The database stores the SHA-256 hash. Opening the link restores purchasable products through WooCommerce cart methods and recalculates totals. Prices in the stored snapshot are not trusted.
