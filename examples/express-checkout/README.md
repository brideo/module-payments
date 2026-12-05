# Example: headless express checkout

A headless product page with Stripe's Express Checkout Element (Apple Pay, Google Pay, Link). The shopper pays from
the wallet sheet and the order is placed through Magento GraphQL only. See
[docs/express-checkout.md](../../docs/express-checkout.md#headless-storefronts) for the flow.

**Development only:** `graphql.php` disables TLS verification for `*.test` hosts.

## What it does

1. Creates a guest cart, adds a product (`24-MB01` by default, or `?sku=<simple sku>`) and reads
   `upturnPaymentConfig`.
2. Mounts the Express Checkout Element in deferred-intent mode, with email, phone and shipping address required.
3. `shippingaddresschange` → `estimateShippingMethods` and `estimateTotals`: rates and the total for the
   wallet's partial address, without saving anything on the cart.
4. `shippingratechange` → `estimateTotals` for the chosen rate.
5. `confirm` → `createConfirmationToken`, then one GraphQL request sets the email, addresses, shipping method and
   payment method, and `placeOrder` places the order.
6. `REQUIRES_ACTION` → `stripe.handleNextAction()` → `upturnConfirmPayment`.

PayPal, Klarna and Amazon Pay are turned off in this example, because they redirect to the store's configured
Return URL.

## Run it

With Herd, link the folder as its own site:

```bash
cd app/code/UpturnStudio/Payments/examples/express-checkout
herd link express-checkout && herd secure express-checkout
open https://express-checkout.test/
```

Set `MAGENTO_GRAPHQL_URL` if Magento is not at `https://magento-demo.test/graphql`.

## Seeing a wallet button

| Wallet | How to test |
| --- | --- |
| Google Pay | Chrome, signed in to Google with a card saved. Works on `.test` domains. In a Stripe sandbox, the real card is not charged. |
| Link | Enable Link in the Stripe Dashboard. The button appears in most browsers. |
| Apple Pay | Safari with a card in Wallet, on a domain registered under Stripe **Settings → Payment method domains**. `.test` domains cannot be registered, so use a tunnel or staging domain. |

If no wallet is available, the page says so and the GraphQL log shows `expressCheckout ready: no wallet`.

## Files

| File | Purpose |
| --- | --- |
| `index.html` | Markup; loads Stripe.js from `js.stripe.com` |
| `app.js` | The express checkout flow (ES module, no build step) |
| `styles.css` | Styles |
| `graphql.php` | Same-origin proxy to Magento GraphQL |
