# Stripe

Code: `Provider/Stripe`. Method codes: `upturn_stripe` and `upturn_stripe_vault`. Stripe API version pinned to
`2026-09-30.endive` (`Gateway\Config\Config::API_VERSION`).

## Integration choice

The module uses **PaymentIntents confirmed on the server with ConfirmationTokens**, with the Payment Element in
deferred-intent mode on the storefront:

- Magento creates the PaymentIntent when the order is placed, for the order total. The storefront cannot change
  the amount, and there are no orphaned intents from abandoned carts.
- One integration covers cards, wallets and the methods enabled in the Stripe Dashboard. No
  `payment_method_types` is sent; dynamic payment methods decide.
- Stripe Checkout Sessions would hand the whole checkout to Stripe. That does not fit a Magento headless
  checkout, where Magento owns the cart, shipping, tax and the order.

No `stripe/stripe-php` dependency: `Model\ApiClient` is a thin Guzzle client (form encoding, `Stripe-Version`,
`Idempotency-Key`, retries). Swapping in `StripeClient` later only changes `ApiClient` and its callers.

## Payment actions

| Magento | Stripe |
| --- | --- |
| Payment action **Authorize and Capture** (`authorize_capture`) | `capture_method: automatic` → order invoiced when placed |
| Payment action **Authorize** (`authorize`) | `capture_method: manual` → `requires_capture`; invoicing **online** captures it |
| Invoice (online) | `POST /v1/payment_intents/{id}/capture` (full amount; partial capture is off) |
| Credit memo (online) | `POST /v1/refunds` for the credit memo amount; several partial refunds allowed |
| Void / Cancel | `POST /v1/payment_intents/{id}/cancel` |
| Accept Payment (review) | Re-reads the intent and approves if it is paid or held for the order total |
| Deny Payment (review) | Cancels the intent, then Magento cancels the order |

Authorisations expire after about 7 days for most cards. Invoice orders placed with **Authorize** before then.

## What Magento sends

`POST /v1/payment_intents` with:

- `amount` / `currency`: the order's base grand total in base currency (zero- and three-decimal currencies
  handled by `Model\AmountConverter`)
- `confirm: true`, `confirmation_token`, `capture_method`
- `return_url` (storefront value or configured), or `automatic_payment_methods[allow_redirects]=never` when
  redirects are off
- `customer` and `setup_future_usage: off_session` when saving a card
- `metadata`: `order_increment_id`, `quote_id`, `store_id`, `magento_customer_id`
- `shipping` from the order's shipping address, and `statement_descriptor_suffix` if configured
- `expand: [payment_method, latest_charge]`, so card details and risk level are stored in one call
- an `Idempotency-Key` header, unique per command

What is stored on the Magento payment (additional information): PaymentIntent id, payment method type, card
brand and last four, Stripe risk level, and the module status. The admin order view shows these, and the risk
level and PaymentIntent id are hidden from the customer.

## 3-D Secure and asynchronous methods

`requires_action` (or `processing`) puts the order in `payment_review`. See
[architecture.md](architecture.md#payment-review). The storefront finishes the action with
`stripe.handleNextAction()` and calls `upturnConfirmPayment`. Webhooks and the expiry cron cover customers who
never come back.

## Saved cards (vault)

- Saving needs a logged-in customer, **Saved cards** enabled, Elements created with
  `setupFutureUsage: 'off_session'`, and `is_active_payment_token_enabler: true`.
- The module creates one Stripe Customer per Magento customer per Stripe account, with a deterministic
  idempotency key so concurrent checkouts don't create duplicates. The mapping is stored in
  `upturn_payments_stripe_customer`.
- The vault token is created only once the payment is approved, including after 3-D Secure. `token_details`
  holds the card type, last four, expiry and Stripe customer id. The gateway token is the PaymentMethod id.
  Card numbers are never stored.
- Paying with a saved card (`upturn_stripe_vault`) sends `payment_method` + `customer`. Merchant-initiated
  payments (subscription renewals) also send `off_session: true`.

## Orphaned payments

If Stripe takes the money but Magento fails to save the order (a stock or database error after payment),
`sales_model_service_quote_submit_failure` triggers `Provider::releaseOrphanedPayment()`. It refunds a
succeeded intent or cancels a held one, with a deterministic idempotency key.

## API keys

Use a **restricted key** (`rk_…`) rather than the full secret key. The module calls these resources:

| Resource | Access | Used for |
| --- | --- | --- |
| PaymentIntents | Write | Create and confirm, capture, cancel, retrieve |
| Customers | Write | Create the Stripe Customer for saved cards |
| Refunds | Write | Credit memos and orphan release |
| PaymentMethods | Read | Expanded card details |
| Charges | Read | Expanded `latest_charge` (risk level) |
| ConfirmationTokens | Read | Confirming a PaymentIntent with a token |

Check a new key in a sandbox: place an order, invoice it, refund it. A missing permission shows up as a
`permission_error` in `var/log/upturn_payments.log`.

Keep keys out of the repository. Set them in admin, with `config:set`, or through environment variables (see
[configuration.md](configuration.md)). Use separate sandboxes for local development and CI.

## Webhooks

Required, not optional. See [webhooks.md](webhooks.md#stripe-events) for the endpoint and events.

## Disputes

`charge.dispute.created` and `charge.dispute.closed` add a comment to the order with the amount, reason and
outcome. Respond to disputes in the Stripe Dashboard.

## Test cards

| Card | Result |
| --- | --- |
| `4242 4242 4242 4242` | Succeeds |
| `4000 0027 6000 3184` | Requires 3-D Secure |
| `4000 0000 0000 3220` | 3-D Secure 2 frictionless/challenge |
| `4000 0000 0000 0002` | Declined (`card_declined`) |
| `4000 0000 0000 9995` | Declined (`insufficient_funds`) |
| `4000 0000 0000 0341` | Attaches but fails when charged (good for saved-card failures) |

Use any future expiry date, any CVC and any postcode. More: <https://docs.stripe.com/testing>.
