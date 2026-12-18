# Checkout Blocks

WooCommerce 10.8 and newer creates the Store API draft order when the shopper places the order, not while they type. This plugin therefore does not wait for a draft order to learn the email address.

- Customer details are read as the cart or checkout block updates billing details.
- The same details are read on the place-order request.
- The cart id is stored on the order through the WooCommerce order API. A plugin error does not block checkout.

Classic checkout hooks are not used as a substitute for the block checkout. Adding a product in the cart block still uses WooCommerce add-to-cart, which the Store API fires.

There is no storefront consent checkbox.

## What to confirm on a store

- Email entered in the checkout block is stored before payment
- A failed payment does not become recovered revenue
- A successful payment links the order and stops scheduled recovery
