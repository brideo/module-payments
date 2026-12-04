# Headless checkout

This guide integrates a headless storefront (Next.js, Remix, a mobile app, …) with Stripe through
UpturnStudio_Payments. Everything except the payment step is standard Magento checkout GraphQL or REST.

A working page that runs this flow is in [`examples/headless-checkout`](../examples/headless-checkout).

## Principles

- **The server decides the amount.** The storefront never sends an amount. The PaymentIntent is created when
  the order is placed, for the order's grand total.
- **Payment details never touch Magento.** Stripe's Payment Element collects them and turns them into a
  single-use ConfirmationToken (`ctoken_…`). Magento receives only that token.
- **Placing the order is not the end.** Always read `upturn_payment.status`. `REQUIRES_ACTION` means the
  customer still has to authenticate.

## GraphQL flow

### 1. Build the cart

Use the core mutations: `createGuestCart` (or `customerCart` for a logged-in customer), `addProductsToCart`,
`setGuestEmailOnCart`, `setShippingAddressesOnCart`, `setShippingMethodsOnCart` and `setBillingAddressOnCart`.
Set shipping before you load the payment config, because the amount includes shipping and tax.

### 2. Load the payment config

```graphql
query PaymentConfig($cartId: String!) {
  upturnPaymentConfig(cart_id: $cartId, payment_method_code: "upturn_stripe") {
    public_key      # Stripe publishable key
    amount          # 39.00
    amount_minor    # 3900
    currency        # "usd"
    params { key value }
  }
}
```

`params` for Stripe:

| Key | Use |
| --- | --- |
| `capture_method` | `manual` or `automatic`. Pass it as `captureMethod` to `stripe.elements()` |
| `payment_method_creation` | `manual` |
| `can_save_payment_method` | `true` for logged-in customers when saved cards are enabled |
| `setup_future_usage_when_saving` | `off_session`. Pass as `setupFutureUsage` when the customer ticks "save card" |
| `allow_redirects` | `always` or `never` |
| `return_url` | The configured return URL |
| `api_version` | The Stripe API version the server uses |

An error saying the method is not available means it is disabled, not fully configured (both keys), or not
allowed for the cart (country, store).

### 3. Mount the Payment Element in deferred-intent mode

```js
const stripe = Stripe(config.public_key);
const elements = stripe.elements({
  mode: 'payment',
  amount: config.amount_minor,
  currency: config.currency,
  captureMethod: params.capture_method,
  paymentMethodCreation: 'manual',
  // setupFutureUsage: 'off_session',   // only when saving the card
});
elements.create('payment').mount('#payment-element');
```

If the cart total changes (shipping, coupon), load the config again and call
`elements.update({ amount, currency })`.

Do not pass `payment_method_types`. Payment methods come from your Stripe Dashboard settings.

### 4. Create a ConfirmationToken

```js
const { error: submitError } = await elements.submit();
if (submitError) return show(submitError.message);

const { error, confirmationToken } = await stripe.createConfirmationToken({
  elements,
  params: { return_url: 'https://shop.example.com/checkout/return' },
});
```

`return_url` must be https and on the same host as the configured **Return URL**. Magento rejects anything
else.

### 5. Set the payment method and place the order

```graphql
mutation Pay($cartId: String!, $token: String!, $returnUrl: String!) {
  setPaymentMethodOnCart(input: {
    cart_id: $cartId
    payment_method: {
      code: "upturn_stripe"
      upturn_stripe: {
        confirmation_token: $token
        return_url: $returnUrl
        # is_active_payment_token_enabler: true   # save the card (logged-in customers)
      }
    }
  }) { cart { selected_payment_method { code } } }
}

mutation Place($cartId: String!) {
  placeOrder(input: { cart_id: $cartId }) {
    orderV2 { number }
    errors { code message }
    upturn_payment {
      status          # SUCCEEDED | AUTHORIZED | REQUIRES_ACTION | PROCESSING | FAILED | CANCELED
      client_secret   # set when status is REQUIRES_ACTION
      redirect_url
      message
    }
  }
}
```

A declined card fails `placeOrder` with an error such as "Your card was declined. Please use a different payment
method." No order is created and the cart stays active, so the customer can try again with a new token.

### 6. Handle the outcome

| `status` | What the storefront does |
| --- | --- |
| `SUCCEEDED` | Show the confirmation. Money taken; the order is invoiced. |
| `AUTHORIZED` | Show the confirmation. The money is held and captured when the merchant invoices. |
| `PROCESSING` | Show the confirmation, saying the payment is being processed. A webhook settles the order. |
| `REQUIRES_ACTION` | Run step 7 |
| `FAILED` / `CANCELED` | Show `message`. If `cart_restored`, the customer can pay again with the same cart. |

### 7. 3-D Secure and other next actions

```js
const { error } = await stripe.handleNextAction({ clientSecret: state.client_secret });
// Whatever happened, ask Magento to settle the order:
```

```graphql
mutation Confirm($cartId: String!) {
  upturnConfirmPayment(input: { cart_id: $cartId }) {
    payment_state { status order_number order_state message cart_restored }
  }
}
```

`upturnConfirmPayment` re-reads the PaymentIntent from Stripe; it doesn't trust the browser. Then it
invoices the order (`SUCCEEDED`) or cancels it, releases any hold and restores the cart (`FAILED`). It is safe
to call more than once.

### 8. Redirect-based methods

Some methods leave the page and come back to `return_url` with `?payment_intent=…&redirect_status=…`. Keep the
cart id (for example in `sessionStorage`) before placing the order. On the return page, call
`upturnConfirmPayment` with it. If the customer never comes back, the webhook settles the order. If no
webhook arrives either, the expiry cron does.

`upturnPaymentState(cart_id)` reads the state without changing anything, for polling a `PROCESSING` payment.

## Saved cards (logged-in customers)

- Send the customer token as `Authorization: Bearer …`.
- To save a card: create Elements with `setupFutureUsage: 'off_session'` and send
  `is_active_payment_token_enabler: true`.
- To pay with a saved card: list cards with the core `customerPaymentTokens` query, then
  `setPaymentMethodOnCart(payment_method: { code: "upturn_stripe_vault", upturn_stripe_vault: { public_hash } })`
  and `placeOrder`. Handle `REQUIRES_ACTION` exactly as above.

## REST flow

| Step | Guest | Customer (token) |
| --- | --- | --- |
| Payment config | `GET /V1/upturn-payments/guest-carts/{cartId}/config/upturn_stripe` | `GET /V1/upturn-payments/carts/mine/config/upturn_stripe` |
| Place order | `POST /V1/guest-carts/{cartId}/payment-information` | `POST /V1/carts/mine/payment-information` |
| Payment state | `GET /V1/upturn-payments/guest-carts/{cartId}/payment-state` | `GET /V1/upturn-payments/orders/mine/{orderId}/payment-state` |
| Confirm after action | `POST /V1/upturn-payments/guest-carts/{cartId}/payment-state/confirm` | `POST /V1/upturn-payments/orders/mine/{orderId}/payment-state/confirm` |

Place the order with the token in `additional_data`:

```json
POST /rest/V1/guest-carts/{cartId}/payment-information
{
  "email": "jane@example.com",
  "paymentMethod": {
    "method": "upturn_stripe",
    "additional_data": {
      "confirmation_token": "ctoken_…",
      "return_url": "https://shop.example.com/checkout/return"
    }
  },
  "billingAddress": { "firstname": "Jane", "lastname": "Doe", "street": ["1 Main St"], "city": "Austin",
                      "region_id": 57, "postcode": "78701", "country_id": "US", "telephone": "5125550100" }
}
```

The response is the order id. Then read the payment state. REST returns lower-case statuses (`requires_action`);
GraphQL returns enum values (`REQUIRES_ACTION`).

## Error messages

Declines are mapped to safe, customer-facing messages. Fraud-related decline codes (stolen card, fraudulent
and so on) get the same message as a generic decline, as Stripe recommends. Show `message` (or the GraphQL error
message) to the customer as-is.
