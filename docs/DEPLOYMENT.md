# Production deployment

1. Install the zip on a staging copy of the live site first.
2. Confirm WooCommerce is active and note whether HPOS and the Checkout block are enabled.
3. Activate the plugin. Confirm Cart Recovery appears and no PHP error is shown.
4. Add a server cron for `wp-cron.php`, as described in INSTALLATION.md.
5. For a first test, keep Timing mode on Testing so delays are short.
6. As a guest, add a product, enter an email on checkout, then leave. After the delay, confirm the cart status is Abandoned and one email is queued.
7. Repeat with the Checkout block.
8. Complete a paid order from a recovery link. Confirm the cart is Recovered and later campaigns are cancelled.
9. Place an order that fails payment. Confirm it is not counted on the dashboard as recovered revenue.
10. Confirm an SMTP plugin if the host does not deliver WordPress mail.
11. Set the retention period and decide whether deleting the plugin should also delete its tables.
12. Switch Timing mode to Production before going live.
13. Only then repeat the activation on the live site. The plugin will create a new set of tables with that site’s own prefix. It will not reuse credentials or table names from the build environment.
