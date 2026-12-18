=== SaleBridge – Abandoned Cart Recovery for WooCommerce ===
Contributors: iflairwebtechnologies
Donate link: https://www.iflair.com
Tags: abandoned-cart, cart-recovery, woocommerce, email, checkout
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
WC requires at least: 8.2
WC tested up to: 10.9

Tracks WooCommerce carts after shoppers leave, then sends recovery emails with a link back to checkout.

== Description ==

SaleBridge – Abandoned Cart Recovery for WooCommerce records carts for guests and logged-in customers. After the abandonment delay you choose, it can send a sequence of recovery emails. Each email includes a button that restores the saved products and opens checkout.

The plugin works with classic checkout and Checkout Blocks, and it uses the WooCommerce order API so High-Performance Order Storage is supported.

This plugin is an independent product. It is not affiliated with, endorsed by, or sponsored by WooCommerce or Automattic.

= What it does =

* Saves an open cart when products are added
* Marks the cart Abandoned after the wait in General Settings
* Sends recovery emails in order: first, reminder, then final
* Optionally sends one unrecovered email after the sequence
* Marks the cart Recovered when an order belongs to that cart
* Marks the cart Cancelled when the shopper removes every product
* Lets you exclude a cart so no further emails are sent

= Admin screens =

* Dashboard — recovered revenue, outcomes, and email results for a date range
* Abandoned Carts — live list with status, countdown, search, and paging
* Campaigns — email steps, delays, and True/False switches
* Email Settings — sender name, delays, optional notes, and a test email
* General Settings — tracking, timing mode, coupons, and recovery links
* Logs — operational messages with personal data removed

= Timing =

Testing mode uses hours, minutes, and seconds so you can try the flow quickly. Production mode uses a shared day list for every timer. Switch this in General Settings.

= Emails =

Emails send only when recovery email is on, the cart has a valid address, and that address is not unsubscribed. Guest email is captured when the shopper types it on checkout. There is no storefront consent checkbox.

Recovery emails use the templates included with the plugin. You can add short intro notes in Email Settings. The plugin does not call an external AI service.

= Coupons =

Unique recovery coupons stay off until you turn on both General Settings and the campaign coupon switch. Both must be True before a coupon is created.

== Installation ==

1. Upload the plugin through Plugins → Add New → Upload Plugin, or copy the folder into wp-content/plugins.
2. Activate WooCommerce, then activate this plugin.
3. Open Cart Recovery → General Settings. Turn on cart recovery and tracking, then save.
4. Open Cart Recovery → Email Settings. Set the sender name and sender email, then save.
5. Confirm the first recovery campaign is Active under Cart Recovery → Campaigns.
6. For a live store, set Timing mode to Production and save.

WooCommerce must stay active. The plugin does not replace the WooCommerce cart or checkout.

== Frequently Asked Questions ==

= Does it work with Checkout Blocks? =
Yes. Guest name, email, and phone are read from the WooCommerce Store API customer update while the shopper is on checkout.

= Does it support High-Performance Order Storage? =
Yes. Orders are read and updated through the WooCommerce order API.

= When is a recovery email sent? =
After the cart is Abandoned and the campaign delay has finished. The cart must have a valid email address. The first email waits from the abandon time. Each later email waits from the previous send.

= What if the guest never typed an email? =
The cart is still tracked. The Next column shows No email until checkout provides an address. Nothing is sent until then.

= Does a recovery link log anyone out? =
No. A signed-in customer or administrator stays signed in. A guest stays a guest.

= What happens if the shopper empties the cart from the email? =
The cart is marked Cancelled. Opening the same link again does not put those products back.

= Are unique coupons required? =
No. Leave Allow unique recovery coupons off unless you want a discount on recovery emails.

= Does the plugin email unsubscribed addresses? =
No. Unsubscribed addresses stay blocked.

= Does this plugin use an external AI service? =
No. Recovery emails use the templates included with the plugin. Nothing is sent to OpenAI or another AI provider.

== Privacy ==

The plugin stores cart contents, customer name, email, and phone in custom tables on this site. Recovery emails are sent with WordPress mail to the address saved on the cart. Personal data can be exported or erased through Tools → Export Personal Data and Erase Personal Data. Operational logs store redacted messages.

The plugin does not send cart or customer data to a third-party AI or messaging service.

== Screenshots ==

1. Sales Dashboard – Monitor Recovered Revenue, Recovery Rates, Orders, and Email Performance..
2. Abandoned Carts – View and Manage Tracked Abandoned Shopping Carts..
3. Recovery Campaigns – Configure and Manage Automated Cart Recovery Email Campaigns.   
4. Email Settings – Configure Recovery Email Notifications, Sending Delays, and Email Content.
5. General Settings – Manage Cart Tracking, Abandonment Timers, Recovery Links, and Plugin Preferences.

== Changelog ==

== Upgrade Notice ==

= 1.0.0 =
Initial release.
