# Classic checkout

The plugin reads guest contact fields while the shopper is on classic checkout.

- Email, phone, and name are captured as the checkout form is updated.
- The same fields are captured when checkout validation fails, so a failed attempt is not discarded.
- The cart id is attached to the order through the WooCommerce order API.
- A paid order is marked recovered. A failed or cancelled unpaid order can still be recovered after the delay.

There is no storefront consent checkbox. Recovery email uses the address already saved on the cart.

## What to confirm on a store

- Typing an email creates or updates one cart row
- A validation error still saves the email
- A successful payment sets the cart to Recovered and does not send later campaigns
- A failed payment does not count revenue and can still be recovered after the delay
