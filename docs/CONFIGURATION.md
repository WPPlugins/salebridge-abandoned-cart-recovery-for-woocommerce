# Configuration

All settings are stored in the WordPress option `aiwc_settings` for the current site.

## General

- Enable cart recovery, guest tracking, and logged-in tracking.
- Timing mode is Testing or Production. Testing uses hours, minutes, and seconds. Production uses a shared day list from 1 day up to 6 months.
- Data retention removes finished carts and old logs after the selected number of days. Active carts are kept.
- Unique recovery coupons stay off until this screen and the campaign coupon switch are both on.
- Recovery links expire after the configured number of days.

## Campaigns

The campaigns screen is the sequence. Default email steps are Recovery email 1, Recovery email 2, Last reminder, and Unrecovered.

A campaign sends once per cart. If the customer changes the cart, pending sends are cancelled and the abandonment clock starts again. Messages already sent are not sent a second time for the same campaign.

## Email

Sender name and email fall back to the site name and the WordPress admin email. Messages go through `wp_mail()`. Use an SMTP plugin when the host mailer is unreliable. Each message contains the products, total, and a recovery button. Emails are not sent to unsubscribed addresses.
