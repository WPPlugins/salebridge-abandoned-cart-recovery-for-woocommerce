# Known limitations

- Classic checkout, Checkout Blocks, and HPOS use the WooCommerce APIs. Confirm one guest order and one logged-in order on the target store before going live.
- The plugin does not guess a country code. A phone number without enough digits is not used.
- A cart without an email address is tracked but is not emailed until checkout provides one.
- Recovery revenue is calculated when the admin screens load, from WooCommerce orders. Very large recovered-order sets are read in batches of 50.
- The analytics chart groups by the UTC date of the stored timestamp.
- Email delivery depends on WordPress mail and the server or SMTP plugin.
- Action Scheduler still needs a server cron. The plugin does not install a system cron by itself.
- Multisite network activation is implemented.
- The automated tests cover token, signature, phone, coupon limits, and abandonment decisions. They do not boot WordPress or place an order.
