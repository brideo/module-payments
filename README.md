# UpturnStudio_Payments

Payment providers for headless Magento (Mage-OS) checkouts, built on Magento's payment gateway framework.
Stripe ships first. Other providers plug in behind the same API. A renderer for the Luma checkout and Express
Checkout wallet buttons (Apple Pay, Google Pay, Link) for product and cart pages and the minicart are included.

- **One API for every provider.** GraphQL and REST endpoints give a storefront the provider's public key, the
  amount to charge and the payment state. They are the same whichever provider takes the payment.
- **Magento's own payment gateway.** Each provider is a gateway facade with a command pool, so invoices, credit
  memos, voids, admin review buttons and saved cards (vault) work the Magento way.
- **3-D Secure and redirects without lost orders.** An order that needs customer action waits in
  `payment_review` until the provider confirms the outcome. A failed payment cancels the order and restores
  the cart.
- **Signed, de-duplicated webhooks.** The provider can settle an order even when the customer never comes back
  to the storefront.

## Requirements

- Mage-OS 3.x / Magento Open Source 2.4.x. Built and tested on Mage-OS 3.5.0 (Magento 2.4.9)
- PHP 8.2 – 8.5
- A Stripe account, using a sandbox for development

No extra composer dependency is needed. Stripe is called through the Guzzle client Magento already ships.

## Install

```bash
herd php bin/magento module:enable UpturnStudio_Payments
herd php bin/magento setup:upgrade
herd php bin/magento cache:flush
```

## Configure Stripe

1. In the Stripe Dashboard, open **Developers → API keys** and copy the publishable key. Create a
   **restricted key** (`rk_…`) with the permissions listed in [docs/stripe.md](docs/stripe.md#api-keys).
2. In Magento, go to **Stores → Configuration → Sales → Payment Methods → Stripe (Upturn Payments)**. Enter both
   keys and set **Enabled** to Yes.
3. In Stripe, add a webhook endpoint for `https://<your-store>/upturnpayments/webhook/receive/provider/stripe`
   with the events in [docs/webhooks.md](docs/webhooks.md#stripe-events). Paste its signing secret (`whsec_…`)
   into Magento.
4. Set the **Return URL** to a page on your storefront, where customers land after a redirect-based method.

The method stays hidden from checkout until both keys are set. See [docs/configuration.md](docs/configuration.md)
for every setting.

## Headless checkout in five calls

```graphql
# 1. What the storefront needs to render the payment form
query { upturnPaymentConfig(cart_id: $cart, payment_method_code: "upturn_stripe") {
    public_key amount_minor currency params { key value } } }

# 2. Mount the Stripe Payment Element (deferred intent) and call stripe.createConfirmationToken()

# 3. Attach the token to the cart
mutation { setPaymentMethodOnCart(input: { cart_id: $cart, payment_method: {
    code: "upturn_stripe", upturn_stripe: { confirmation_token: $token, return_url: $returnUrl } } }) { cart { id } } }

# 4. Place the order and read the payment state
mutation { placeOrder(input: { cart_id: $cart }) {
    orderV2 { number } upturn_payment { status client_secret message } } }

# 5. Only if status is REQUIRES_ACTION: stripe.handleNextAction({ clientSecret }), then
mutation { upturnConfirmPayment(input: { cart_id: $cart }) { payment_state { status message cart_restored } } }
```

[docs/headless-checkout.md](docs/headless-checkout.md) walks through the flow for GraphQL and REST, guests and
customers. [examples/headless-checkout](examples/headless-checkout) is a working storefront page that runs it, and
[examples/express-checkout](examples/express-checkout) does the same with wallet buttons.

## Documentation

| Document | What it covers |
| --- | --- |
| [Architecture](docs/architecture.md) | Layers, the provider SPI, how money moves, payment review |
| [Configuration](docs/configuration.md) | Admin settings, config paths, cron, logs, database tables |
| [Headless checkout](docs/headless-checkout.md) | Step-by-step storefront integration over GraphQL or REST |
| [Luma checkout](docs/luma-checkout.md) | The Stripe Payment Element in Magento's own checkout |
| [Express checkout](docs/express-checkout.md) | Apple Pay, Google Pay and Link buttons on product and cart pages and in the minicart; Apple Pay domain registration |
| [API reference](docs/api-reference.md) | Every GraphQL field and REST route the module adds |
| [Stripe](docs/stripe.md) | How Stripe is integrated: PaymentIntents, capture, saved cards, keys |
| [Webhooks](docs/webhooks.md) | Endpoint, verification, de-duplication, local testing |
| [Adding a provider](docs/adding-a-provider.md) | Adding Adyen, PayPal, Mollie and others |
| [Testing](docs/testing.md) | Unit tests, static analysis, Stripe test cards, the example checkout |
| [Troubleshooting](docs/troubleshooting.md) | Common problems and how to fix them |
| [Roadmap](ROADMAP.md) | What still needs building |

## Payment methods

| Code | What it is |
| --- | --- |
| `upturn_stripe` | Stripe Payment Element: cards, wallets and the methods enabled in your Stripe Dashboard |
| `upturn_stripe_vault` | A Stripe card the customer saved earlier (Magento vault) |

## Licence

MIT. See [LICENSE](LICENSE).
