# Luma checkout

The module ships a payment renderer for Magento's own Luma (and Blank) checkout, so a store can take Stripe
payments without a headless storefront. It uses the same REST routes and payment states as a headless checkout.

## What the shopper sees

**Pay by card or wallet (Stripe)** in the payment step, with Stripe's Payment Element (cards, Google Pay, Apple
Pay and any other methods enabled in the Stripe Dashboard) below Magento's billing address.

## How it works

| Step | What happens |
| --- | --- |
| Payment step opens | The renderer loads Stripe.js from `js.stripe.com` and reads the amount, currency and capture method from `GET /V1/upturn-payments/{carts/mine \| guest-carts/:cartId}/config/upturn_stripe`. It mounts the Payment Element in deferred-intent mode: no PaymentIntent exists yet. |
| Totals change | Shipping, discounts or gift cards update the cart total. The renderer re-reads the config route and calls `elements.update()`. |
| Place Order | `elements.submit()`, then `stripe.createConfirmationToken()` with Magento's billing address. The token goes to Magento as `additional_data.confirmation_token` through the core place-order action. Magento creates and confirms the PaymentIntent. |
| `requires_action` | The renderer reads the order's payment state and calls `stripe.handleNextAction()` (3-D Secure). Afterwards it calls the confirm route whatever the outcome, so Magento settles the order. |
| Success | Redirect to `checkout/onepage/success`. |
| Failure | Magento cancels the order and restores the cart. The renderer shows the error and the shopper can try again on the same page. |
| Redirect methods | iDEAL, Klarna and bank redirects leave the page in `handleNextAction()` and return to `upturnpayments/checkout/return`. That controller settles the checkout session's last order and redirects to the success page or the cart. It never trusts the query string. |

The billing address comes from Magento's form, so the Payment Element does not ask for it again.

## Files

| File | Purpose |
| --- | --- |
| `view/frontend/layout/checkout_index_index.xml` | Adds the renderer to the payment step through `jsLayout`. Core templates are not forked. |
| `view/frontend/web/js/view/payment/upturn-payments.js` | Registers the renderer for `upturn_stripe` |
| `view/frontend/web/js/view/payment/method-renderer/upturn-stripe.js` | The renderer (extends `Magento_Checkout/js/view/payment/default`) |
| `view/frontend/web/template/payment/upturn-stripe.html` | The method's own Knockout template |
| `view/frontend/requirejs-config.js` | Loads Stripe.js through RequireJS as `upturnStripeJs` |
| `Provider/Stripe/Model/Ui/ConfigProvider.php` | Adds the publishable key and return URL to `window.checkoutConfig` |
| `Controller/Checkout/ReturnAction.php` | The return URL for redirect-based methods |
| `etc/csp_whitelist.xml` | Stripe hosts for `script-src`, `frame-src` and `connect-src` |

## Configuration

Nothing beyond the Stripe settings in [configuration.md](configuration.md). The **Return URL** setting is for
headless storefronts: the Luma checkout always returns to the store's own `upturnpayments/checkout/return`. The
module accepts return URLs on the configured Return URL host and on the store's own host.

## Customising

- **Appearance:** override `UpturnStudio_Payments/web/template/payment/upturn-stripe.html` in your theme, or
  extend the renderer with a RequireJS mixin and pass `appearance` options to `stripe.elements()`.
- **Payment Element layout:** the renderer uses `layout: 'tabs'`. Change it in a mixin on `mountPaymentElement`.

## Not yet supported

Saved cards (vault) and the "save this card" checkbox. See the [roadmap](../ROADMAP.md#storefront). Wallet
buttons on the cart and product pages are described in [express-checkout.md](express-checkout.md).

## After deploying

```bash
herd php bin/magento cache:clean config layout block_html full_page
# developer mode: remove stale static files for the theme, e.g. Luma
rm -rf pub/static/frontend/Magento/luma var/view_preprocessed/pub/static/frontend/Magento/luma pub/static/_requirejs
```

In production mode run `setup:di:compile` and `setup:static-content:deploy`.
