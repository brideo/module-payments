# Example: headless checkout

A single-page storefront checkout that pays with Stripe through UpturnStudio_Payments using only Magento GraphQL.
It runs on its own origin like a real headless frontend. Use it to test the module and as a reference for
storefront code.

**Development only:** `graphql.php` disables TLS verification for `*.test` hosts.

## What it does

1. Creates a guest cart and adds a product automatically (`24-MB01` by default, or `?sku=<simple sku>`).
2. Contact and delivery: pre-filled test address. Sets email, shipping address and billing address.
3. Shipping: lists the methods Magento returns and sets the chosen one.
4. Payment: `upturnPaymentConfig` → Stripe Payment Element (deferred intent) → `createConfirmationToken` →
   `setPaymentMethodOnCart` → `placeOrder`.
5. `REQUIRES_ACTION` → `stripe.handleNextAction()` → `upturnConfirmPayment`. A failed payment restores the
   cart and lets you try again.
6. Redirect-based methods return with `?payment_intent=…`, and the page confirms the payment.

The sidebar shows the order summary and a log of every GraphQL call.

## Files

| File | Purpose |
| --- | --- |
| `index.html` | Markup; loads Stripe.js from `js.stripe.com` |
| `app.js` | The checkout flow (ES module, no build step) |
| `styles.css` | Styles |
| `graphql.php` | Same-origin proxy to Magento GraphQL |

No keys are stored here. The publishable key comes from Magento at runtime.

### Why a proxy?

Magento GraphQL sends no CORS headers, so a page on another origin cannot call it from the browser.
`graphql.php` forwards requests server-side, the backend-for-frontend pattern headless storefronts use.
In production you would put this in your storefront's server (for example a Next.js route handler), or allow
the storefront origin in the web server.

## Run it with Laravel Herd

```bash
cd app/code/UpturnStudio/Payments/examples/headless-checkout
herd link headless-checkout
herd secure headless-checkout
```

Then:

1. Point `graphql.php` at your store. The default is `https://magento-demo.test/graphql`. Override it with the
   `MAGENTO_GRAPHQL_URL` environment variable.
2. In Magento, enable Stripe with a publishable and a secret key, and set the **Return URL** to
   `https://headless-checkout.test/`. The module only accepts storefront return URLs on that host.
3. Make webhooks reachable (see [docs/webhooks.md](../../docs/webhooks.md#local-development)).
4. Open <https://headless-checkout.test>.

Remove it with `herd unlink headless-checkout`.

## Test cards

| Card | Result |
| --- | --- |
| `4242 4242 4242 4242` | Succeeds |
| `4000 0027 6000 3184` | 3-D Secure |
| `4000 0000 0000 0002` | Declined |
| `4000 0000 0000 9995` | Insufficient funds |

Use any future expiry date, any CVC and any ZIP code.

## Adapting it

- **Logged-in customers:** add `Authorization: Bearer <customer token>` to the GraphQL requests (the proxy
  forwards it), use `customerCart` instead of `createGuestCart`, and offer saved cards (see
  [docs/headless-checkout.md](../../docs/headless-checkout.md#saved-cards-logged-in-customers)).
- **Other countries:** the address form is US-only for brevity. Load regions for the selected country with the
  `country(id:)` query.
- **Configurable products:** `addProductsToCart` needs `selected_options` for them. The example uses a simple
  product.
