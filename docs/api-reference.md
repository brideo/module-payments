# API reference

## GraphQL

Everything here is uncached (`@cache(cacheable: false)`), and every cart argument is a masked cart id. A guest
cart is only accessible without a customer token. A customer cart needs that customer's token.

### Queries

#### `upturnPaymentConfig(cart_id: String!, payment_method_code: String!): UpturnPaymentConfig`

What the storefront needs to render the provider's payment form for the cart. Errors if the method is
unavailable for the cart.

#### `upturnPaymentState(cart_id: String!): UpturnPaymentState`

Read-only payment state of the order placed from the cart. Asks the provider only while the order is in
`payment_review`. Errors with `graphql-no-such-entity` if no order has been placed from the cart.

### Mutations

#### `upturnConfirmPayment(input: UpturnConfirmPaymentInput!): UpturnConfirmPaymentOutput`

Settles the order with the provider's latest outcome after 3-D Secure or a redirect. A failed payment cancels
the order and reactivates the cart (`cart_restored: true`). Safe to repeat.

### Extended core types

```graphql
extend type PlaceOrderOutput {
  upturn_payment: UpturnPaymentState   # null for orders paid with other methods
}

input PaymentMethodInput {
  upturn_stripe: UpturnStripeInput
  upturn_stripe_vault: UpturnStripeVaultInput
}
```

### Types

```graphql
input UpturnStripeInput {
  confirmation_token: String!               # ctoken_… from stripe.createConfirmationToken()
  is_active_payment_token_enabler: Boolean  # save the card (logged-in customers)
  return_url: String                        # https, same host as the configured Return URL
}

input UpturnStripeVaultInput {
  public_hash: String!                      # from customerPaymentTokens
  return_url: String
}

input UpturnConfirmPaymentInput { cart_id: String! }

type UpturnConfirmPaymentOutput { payment_state: UpturnPaymentState! }

type UpturnPaymentConfig {
  provider_code: String!     # "stripe"
  method_code: String!       # "upturn_stripe"
  public_key: String!        # publishable key
  amount: Float!             # major units, base currency
  amount_minor: Int!         # smallest currency unit
  currency: String!          # lower-case ISO code
  params: [UpturnPaymentParam!]!
}

type UpturnPaymentParam { key: String! value: String! }

type UpturnPaymentState {
  order_number: String!
  provider_code: String!
  method_code: String!
  status: UpturnPaymentStatus!
  order_state: String!       # Magento order state: processing, payment_review, canceled, …
  client_secret: String      # for stripe.handleNextAction() when REQUIRES_ACTION
  redirect_url: String       # when the next action is a redirect
  message: String            # customer-facing
  cart_restored: Boolean!
}

enum UpturnPaymentStatus { SUCCEEDED AUTHORIZED REQUIRES_ACTION PROCESSING FAILED CANCELED }
```

### Status meanings

| Status | Payment | Typical order state |
| --- | --- | --- |
| `SUCCEEDED` | Money taken | `processing` (invoiced) |
| `AUTHORIZED` | Money held; captured when invoiced | `processing` |
| `REQUIRES_ACTION` | Customer must authenticate or finish a redirect | `payment_review` |
| `PROCESSING` | Bank still processing; settled by webhook | `payment_review` |
| `FAILED` | Payment failed | `canceled` |
| `CANCELED` | Payment cancelled | `canceled` |

## REST

All routes are prefixed with `/rest/<store_code>` (or `/rest`). Request and response keys are snake_case.
Statuses are lower case (`requires_action`).

| Method | Route | Auth | Service |
| --- | --- | --- | --- |
| GET | `/V1/upturn-payments/carts/mine/config/:methodCode` | customer (`self`) | `CheckoutConfigManagementInterface::get` |
| GET | `/V1/upturn-payments/guest-carts/:cartId/config/:methodCode` | anonymous | `GuestCheckoutConfigManagementInterface::get` |
| GET | `/V1/upturn-payments/orders/mine/:orderId/payment-state` | customer (`self`) | `PaymentStateManagementInterface::get` |
| POST | `/V1/upturn-payments/orders/mine/:orderId/payment-state/confirm` | customer (`self`) | `PaymentStateManagementInterface::confirm` |
| GET | `/V1/upturn-payments/guest-carts/:cartId/payment-state` | anonymous | `GuestPaymentStateManagementInterface::get` |
| POST | `/V1/upturn-payments/guest-carts/:cartId/payment-state/confirm` | anonymous | `GuestPaymentStateManagementInterface::confirm` |

`self` routes force the customer id from the token. A customer can only read their own orders. Guest routes
accept only masked cart ids, and only for carts with no customer.

### Checkout config response

```json
{
  "provider_code": "stripe",
  "method_code": "upturn_stripe",
  "public_key": "pk_test_…",
  "amount": 39,
  "amount_minor": 3900,
  "currency": "usd",
  "params": [
    { "key": "capture_method", "value": "automatic" },
    { "key": "payment_method_creation", "value": "manual" },
    { "key": "can_save_payment_method", "value": "false" },
    { "key": "setup_future_usage_when_saving", "value": "off_session" },
    { "key": "allow_redirects", "value": "always" },
    { "key": "return_url", "value": "https://shop.example.com/checkout/return" },
    { "key": "api_version", "value": "2026-09-30.endive" }
  ]
}
```

### Payment state response

```json
{
  "order_id": 42,
  "order_number": "000000042",
  "provider_code": "stripe",
  "method_code": "upturn_stripe",
  "status": "requires_action",
  "order_state": "payment_review",
  "client_secret": "pi_…_secret_…",
  "redirect_url": null,
  "message": null,
  "cart_restored": false
}
```

### Placing the order over REST

Use the core `payment-information` endpoints with the token in `additional_data`. See
[headless-checkout.md](headless-checkout.md#rest-flow).

| `paymentMethod.method` | `additional_data` keys |
| --- | --- |
| `upturn_stripe` | `confirmation_token` (required), `return_url`, `is_active_payment_token_enabler` |
| `upturn_stripe_vault` | `public_hash` (required), `return_url` |

## Webhook endpoint

`POST /upturnpayments/webhook/receive/provider/{provider_code}`. See [webhooks.md](webhooks.md).

| Response | Meaning |
| --- | --- |
| `200 OK` | Processed, or already processed (duplicate) |
| `400 Invalid webhook` | Signature, timestamp or body invalid; nothing recorded |
| `404 Unknown provider` | No provider with that code, or it takes no webhooks |
| `500` | Processing failed; the provider will retry |

## PHP service contracts

| Interface | Purpose |
| --- | --- |
| `Api\ProviderInterface` (`@api` SPI) | Implemented by each provider |
| `Api\WebhookHandlerInterface` | Implemented by providers that receive webhooks |
| `Api\CheckoutConfigManagementInterface` / `Guest…` | Checkout config for a cart |
| `Api\PaymentStateManagementInterface` / `Guest…` | Read and confirm payment state |
| `Api\Data\CheckoutConfigInterface`, `PaymentStateInterface`, `KeyValueInterface` | Extensible data objects |
