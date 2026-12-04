# Architecture

## Layers

```
UpturnStudio/Payments
├── Api/                     Contracts: the provider SPI and the headless service contracts
├── Model/                   Generic layer - knows nothing about any provider
│   ├── ProviderPool         Registry of providers (di.xml)
│   ├── PaymentStateService  Describes an order's payment; settles it on request
│   ├── PaymentReview/       Synchronizer: runs Payment::update()/deny() under a per-order lock
│   ├── CartRestorer         Reactivates the cart after a failed payment
│   ├── Webhook/             Processor: verify → claim (dedupe) → handle → mark processed/failed
│   └── GraphQl/             Resolvers for the headless API
├── Controller/Webhook/      POST /upturnpayments/webhook/receive/provider/<code>
├── Cron/                    Expire abandoned payments; clean the webhook event log
├── Observer/                Release the charge when order placement fails
└── Provider/Stripe/         Everything Stripe-specific (gateway, SPI implementation, webhooks)
```

The generic layer depends only on `Api\ProviderInterface` and `Api\WebhookHandlerInterface`, never on a
provider class. A provider depends on the generic layer only through those interfaces and the
`PaymentStateInterface` status contract.

## Two paths, one for money and one for state

**Money** always goes through Magento's payment gateway framework, the same way the core Braintree and PayPal
modules work:

```
Payment\Model\Method\Adapter (facade virtualType "UpturnStripeFacade")
  ├── ValueHandlerPool   config values, plus ActiveHandler (hidden until both keys are set)
  ├── ValidatorPool      CountryValidator
  └── CommandPool        authorize, sale, capture, settlement, vault_authorize, vault_sale,
                         refund, void, cancel, fetch_transaction_information, accept_payment, deny_payment
        └── GatewayCommand = RequestBuilder → TransferFactory → Client → Validator → Handler(s)
```

Order placement, invoicing, credit memos, voids and the admin **Accept/Deny Payment** buttons all call these
commands. The module never writes order state directly.

**State** is what a headless storefront needs on top of that. `ProviderInterface` provides it:

| Method | Used by |
| --- | --- |
| `getCheckoutConfig()` | `upturnPaymentConfig` / REST config: public key, amount, currency, provider params |
| `getPaymentState()` | `upturnPaymentState`, `PlaceOrderOutput.upturn_payment`: asked while the order is in review |
| `releaseOrphanedPayment()` | `Observer\VoidOrphanOnSubmitFailure`: refund or cancel a charge whose order failed to save |
| `getWebhookHandler()` | `Controller\Webhook\Receive` through `Model\Webhook\Processor` |
| `getMethodCodes()` | Every generic service checks that an order's method belongs to a registered provider |

## Placing an order

```mermaid
sequenceDiagram
    participant SF as Storefront
    participant M as Magento
    participant S as Stripe
    SF->>M: upturnPaymentConfig(cart)
    M-->>SF: public_key, amount_minor, currency, params
    SF->>S: Payment Element → createConfirmationToken()
    S-->>SF: ctoken_…
    SF->>M: setPaymentMethodOnCart(upturn_stripe.confirmation_token)
    SF->>M: placeOrder
    M->>S: POST /v1/payment_intents (confirm=true, amount from order, idempotency key)
    alt succeeded / requires_capture
        S-->>M: approved
        M-->>SF: upturn_payment.status = SUCCEEDED / AUTHORIZED
    else requires_action (3-D Secure, redirect)
        S-->>M: requires_action
        Note over M: transaction pending → order in payment_review
        M-->>SF: status = REQUIRES_ACTION, client_secret
        SF->>S: stripe.handleNextAction(client_secret)
        SF->>M: upturnConfirmPayment(cart)
        M->>S: GET /v1/payment_intents/pi_…
        Note over M: Payment::update() → approve (invoice) or deny (cancel + restore cart)
        M-->>SF: SUCCEEDED / FAILED (+ cart_restored)
    else declined
        S-->>M: error
        M-->>SF: GraphQL error with a customer-safe message; cart stays active
    end
```

## Payment review

Magento's built-in payment review state handles every case where the outcome is not known when the order is
placed:

1. The authorize or sale response handler calls `$payment->setIsTransactionPending(true)`. Magento saves the
   order in `payment_review` without an invoice.
2. The handler records the module status in the payment's additional information
   (`PaymentStateInterface::INFO_STATUS`, e.g. `requires_action`).
3. Something triggers a settle: the storefront (`upturnConfirmPayment`), a webhook, the expiry cron or an admin.
   `PaymentReview\Synchronizer` takes a lock on the order and calls `Payment::update(true)`.
4. `update()` runs the `fetch_transaction_information` command. It re-reads the provider and sets **one** of:
   - `IsTransactionApproved`: Magento invoices (sale) or marks the order processing (authorise only).
   - `IsTransactionDenied`: Magento cancels the order. The command cancels the provider intent first.
   - `IsFraudDetected`: the paid amount or currency does not match the order. The order stays in review for
     a person to check.
   - Nothing: still waiting. The order stays in review.
5. `upturnConfirmPayment` restores the cart after a denial, so the customer can pay again.

Orders still waiting after `upturnstudio_payments/pending/abandon_after` minutes (60 by default) are synced
once more by cron. If they are still waiting for the customer, they are denied.

## Failure safety

| Risk | How it is handled |
| --- | --- |
| Network retry charges twice | Every money-moving request has an idempotency key. The client only retries idempotent requests. |
| Card charged but order save fails | `sales_model_service_quote_submit_failure` → `releaseOrphanedPayment()` refunds or cancels |
| Storefront tampers with the amount | The amount comes from the order's base grand total, never from the client |
| Webhook replayed or forged | HMAC signature with a timestamp tolerance; the event id is stored once |
| Webhook and storefront settle at once | Per-order lock in `Synchronizer`; only orders in `payment_review` are touched |
| Webhook for an old attempt | Ignored unless the PaymentIntent is the payment's current one |
| Customer never comes back | A webhook settles the order. If none arrives, the cron denies it after the timeout. |

## Extension points

- **Add a provider:** see [adding-a-provider.md](adding-a-provider.md).
- **Change Stripe requests:** add a builder to the `UpturnStripe*Request` `BuilderComposite` virtualTypes in
  `etc/di.xml`.
- **React to settled payments:** use core events such as `sales_order_invoice_pay` and
  `order_cancel_after`. The module emits no custom events.
- **Extension attributes:** `CheckoutConfigInterface`, `PaymentStateInterface` and `KeyValueInterface` are
  extensible data objects.
