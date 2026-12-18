# Installation

This plugin is portable. It does not contain a database name, a site URL, or a table prefix from any particular server. On activation it creates tables with the current WordPress prefix, for example `{prefix}aiwc_carts`.

## Requirements

- WordPress 6.4 or newer
- PHP 8.1 or newer
- WooCommerce 8.2 or newer
- WooCommerce Action Scheduler, which is included with WooCommerce
- A server cron job that requests `wp-cron.php`

## Install

1. In WordPress admin, go to Plugins → Add New → Upload Plugin.
2. Upload the plugin zip.
3. Activate WooCommerce, then activate SaleBridge – Abandoned Cart Recovery for WooCommerce.
4. Open Cart Recovery → General Settings and confirm tracking is enabled.
5. Open Cart Recovery → Email Settings and save a sender name and sender email.

Activation creates the custom tables and the default email campaigns. It does not send messages until a cart is abandoned and has a valid email address.

## Server cron

WordPress cron and Action Scheduler run when the site is requested. Do not rely on visitor traffic.

Disable the built-in pseudo-cron in `wp-config.php`:

```php
define( 'DISABLE_WP_CRON', true );
```

Call WordPress every five minutes from the server. Replace the domain with the live site:

```bash
*/5 * * * * wget -q -O - https://example.com/wp-cron.php?doing_wp_cron >/dev/null 2>&1
```

Action Scheduler jobs use the group `aiwc-cart-recovery`. With WP-CLI you can also run:

```bash
wp action-scheduler run --group=aiwc-cart-recovery
```

## Multisite

Network activation installs tables on each existing site. A site created later is installed when `wp_initialize_site` runs and this plugin is still active.

## Uninstall

Deactivation keeps all data and clears scheduled actions. Deleting the plugin drops tables only when General Settings → “Delete plugin data when the plugin is deleted” was saved as enabled before deletion. The default is to keep the data.

## Data stored

Carts store the WooCommerce session token, customer id when logged in, email, phone, name, product ids, quantities, names, image URLs, and totals. Card numbers and full payment details are not collected. Recovery links store a hash of the token, not the raw token.
