---
name: upturn-payments-add-provider
description: Add a payment provider (Adyen, PayPal, Checkout.com, Mollie, Klarna...) to the UpturnStudio_Payments module - provider folder, Magento payment gateway facade and command pool, vault, admin config, the ProviderInterface SPI for headless checkout config and payment state, payment review for 3DS/redirects, orphan release, signed webhooks, GraphQL and REST input, and tests. Use when the user asks to add, integrate or support a new payment provider, gateway or PSP in UpturnStudio_Payments, or to add a second payment method to an existing provider.
---

# Add a payment provider to UpturnStudio_Payments

Stripe (`Provider/Stripe`) is the reference implementation. Read the matching Stripe file before writing each
piece, and copy its shape. Never edit the generic layer to special-case a provider. If a provider needs something
the generic layer lacks, extend `ProviderInterface`, update Stripe too, and say so to the user.

## 0. Architecture

```
Api/                       Generic contracts (SPI + headless service contracts) - provider-agnostic
Model/                     ProviderPool, PaymentStateService, PaymentReview\Synchronizer, CartRestorer,
                           Webhook\Processor (dedupe + retry), GraphQl resolvers, REST services
Controller/Webhook/Receive POST /upturnpayments/webhook/receive/provider/<code>
Cron/                      Expire abandoned payment_review orders; clean webhook event log
Observer/VoidOrphanOnSubmitFailure   Releases the charge when order placement fails after payment
Provider/<Name>/           Everything provider-specific
  Gateway/Config|Command|Http|Request|Response|Validator|ErrorMapper|Helper
  Model/Provider.php       implements Api\ProviderInterface
  Model/Webhook/Handler.php implements Api\WebhookHandlerInterface
  Model/ApiClient.php      thin Guzzle client (no new composer dependency without approval)
  Observer/DataAssignObserver.php, Block/Info.php, Model/GraphQl/AdditionalDataProvider.php
```

Money only moves through Magento's payment gateway: an `Adapter` facade, then a command pool, then
`GatewayCommand` with builder, transfer, client, validator and handlers. `ProviderInterface` adds only what the
headless checkout, payment review and webhooks need on top. Naming:

| Thing | Pattern | Stripe |
| --- | --- | --- |
| Provider code (pool key, webhook URL) | lower-case | `stripe` |
| Method code | `upturn_<provider>` | `upturn_stripe` |
| Vault method code | `upturn_<provider>_vault` | `upturn_stripe_vault` |
| virtualTypes | `Upturn<Provider>…` | `UpturnStripeFacade` |
| Namespace | `UpturnStudio\Payments\Provider\<Name>` | `…\Provider\Stripe` |

## 1. Research the provider first
Before writing code, find out and write down:
- Its server-side "intent" object. Can it authorise and capture separately? Does it support partial capture and
  partial or multiple refunds? Which statuses mean pending, approved and failed?
- How the storefront tokenises payment details. Never send raw card data to Magento; Magento only receives a
  token. Find its confirmation or next-action flow (3DS, redirect, wallet).
- Idempotency support (a header or a reference field) and its retry guidance.
- Webhook signing scheme, the events that settle a payment, and its retry and replay window.
- Minor-unit rules per currency (zero-decimal and three-decimal currencies).
- Its saved-payment-method (vault) model and how it scopes customers to an account.
Use the provider's official docs (Context7 or its docs site). Pin an API version if the provider has one.

## 2. Gateway config (`Provider/<Name>/Gateway/Config/Config.php`)
Extend `Magento\Payment\Gateway\Config\Config`. Define the constants `PROVIDER_CODE`, `CODE`, `VAULT_CODE` and,
where it applies, `API_VERSION`. Add typed getters with a `?int $storeId`. Do **not** decrypt
secrets yourself: declaring `backend_model="Magento\Config\Model\Config\Backend\Encrypted"` on the path in
`config.xml` makes Magento decrypt it on read, and decrypting a second time garbles the key. Pass `CODE` as the `methodCode` constructor argument in di.xml.

## 3. config.xml and system.xml
- In `etc/config.xml`, under `default/payment/upturn_<provider>`, set:
  - `model` = facade virtualType, `active 0`, `title`, `payment_action`
  - encrypted keys: `<secret_key backend_model="Magento\Config\Model\Config\Backend\Encrypted"/>`
  - the `can_*` flags. Copy Stripe's set and change the flags the provider can't honour. `can_review_payment`
    and `can_fetch_transaction_info` must stay `1`.
  - `can_use_internal 0` unless admin orders are supported
  - `paymentInfoKeys` and `privateInfoKeys`
- Add `upturn_<provider>_vault` with the vault facade model.
- In `etc/adminhtml/system.xml`, add a group under `payment`. Secrets use `type="obscure"` with the Encrypted
  backend. Add a comment giving the webhook URL `https://<store>/upturnpayments/webhook/receive/provider/<code>`.
- In `etc/di.xml`, add the secret paths to `Magento\Config\Model\Config\TypePool` as `sensitive` and
  `environment`.

## 4. di.xml: facade, pools, commands
Copy the Stripe block in `etc/di.xml` and rename `UpturnStripe*` to `Upturn<Provider>*`:
- `…Facade` (`Magento\Payment\Model\Method\Adapter`): `code`, `formBlockType` `Magento\Payment\Block\Form`,
  `infoBlockType` (your `Block\Info`), `valueHandlerPool`, `validatorPool`, `commandPool`.
- The value handler pool must include `can_*`-style handlers where config alone is not enough (see
  `Gateway/Config/ActiveHandler`, which hides the method while keys are missing).
- `…CountryValidator` goes in the validator pool.
- The command pool needs every command Magento will call:
  `authorize`, `sale`, `capture` (a strategy: `settlement` if an authorisation transaction exists, else `sale`),
  `settlement`, `vault_authorize`, `vault_sale`, `refund`, `void`, `cancel`, `fetch_transaction_information`,
  `accept_payment`, `deny_payment`.
- Register `…CommandManager` in `Magento\Payment\Gateway\Command\CommandManagerPool` under the method code.
  The vault facade needs it.
- Build `…VaultFacade` (`Magento\Vault\Model\Method\Vault`) with `vaultProvider` = your facade.
- Put a `…GatewayCommand` base virtualType on `GatewayCommand` with the shared transfer factory, client,
  error mapper and `UpturnPaymentsLogger`, and give each command its own request, handler and validator.

Gateway rules that are easy to get wrong:
- The amount comes from `$commandSubject['amount']` in base currency (`OrderAdapter::getCurrencyCode()` returns
  the base currency). Never trust an amount from the storefront.
- Every money-moving request carries an idempotency key (`IdempotencyKeyBuilder`), so client retries are safe.
- The client returns the error payload instead of throwing on API errors, so the validator plus `ErrorMapper`
  turn it into a customer-safe message. Fraud-signal decline codes get the generic decline message.
- Do not hard-code payment method lists (Stripe: never send `payment_method_types`). Let the provider's
  dashboard choose.

## 5. Payment review: 3DS, redirects and async methods
This contract is what makes the generic layer work for every provider:
1. When the provider needs customer action or settles asynchronously, the authorize or sale handler calls
   `$payment->setIsTransactionPending(true)`. Magento puts the order into `payment_review` and creates no invoice.
2. Record the status on the payment:
   `setAdditionalInformation(PaymentStateInterface::INFO_STATUS, PaymentStateInterface::STATUS_*)`.
   `PaymentStateService` reads it after review.
3. `fetch_transaction_information` re-reads the provider and sets exactly one outcome:
   - `setIsTransactionApproved(true)` once paid or authorised for the order total. Run the vault handler here
     as well.
   - `setIsTransactionDenied(true)` on final failure. Cancel the provider intent first.
   - Neither, while still waiting. The order stays in review.
   - `setIsFraudDetected(true)` if the amount or currency does not match the order.
   `Model\PaymentReview\Synchronizer` calls `Payment::update(true)` under a per-order lock. Magento then
   invoices or cancels the order. Do not change order state yourself.
4. `accept_payment` and `deny_payment` back the admin buttons. Deny must release the money (cancel or void).
5. `ProviderInterface::getPaymentState()` is asked only while the order is in review. Return the status, plus
   `client_secret` or `redirect_url` for `requires_action` so the headless storefront can finish the action.

## 6. Provider SPI (`Provider/<Name>/Model/Provider.php`)
Implement `UpturnStudio\Payments\Api\ProviderInterface`:
- `getCode()` and `getMethodCodes()` (the method code and the vault code).
- `isActive(int $storeId)`.
- `getCheckoutConfig(CartInterface $quote, string $methodCode)`. Return the public key, `amount` and
  `amount_minor` from the quote's base grand total in base currency, and `params` (KeyValue list) for
  whatever the provider's JS needs. Never return secrets.
- `getPaymentState(OrderInterface $order)`.
- `releaseOrphanedPayment(OrderPaymentInterface $payment, int $storeId)`. The charge exists but order
  placement failed: refund or cancel it, with a deterministic idempotency key.
- `getWebhookHandler()`.

Register it in `etc/di.xml` through a Proxy, so a misconfigured provider never breaks other code paths:

```xml
<type name="UpturnStudio\Payments\Model\ProviderPool">
    <arguments>
        <argument name="providers" xsi:type="array">
            <item name="<code>" xsi:type="object">UpturnStudio\Payments\Provider\<Name>\Model\Provider\Proxy</item>
        </argument>
    </arguments>
</type>
```

## 7. Webhooks (required, not optional)
Implement `Api\WebhookHandlerInterface` in `Provider/<Name>/Model/Webhook/Handler.php`:
- `parse()` verifies the signature with a constant-time comparison (`hash_equals`) and a replay tolerance, then
  returns `Model\Webhook\Event` (id, type, storeId, payload). If verification fails, throw
  `InvalidWebhookException`; the controller responds 400 and records nothing.
- `process()` finds the order from metadata you set on the provider intent (order increment id and store id).
  Ignore events for an intent that isn't the payment's current one, and events whose order doesn't exist yet,
  because order placement is still in flight. Re-read the intent from the API instead of trusting the payload,
  then call `Synchronizer::sync()`.
- De-duplication, the failed or stale retry claim, and cleanup are generic (`Model\Webhook\Processor`,
  `upturn_payments_webhook_event`). Throw to make the provider retry.

## 8. Storefront input: GraphQL and REST
- **Data assign observer** (`etc/events.xml`): register it for both `payment_method_assign_data_upturn_<provider>`
  and `payment_method_assign_data_vault_upturn_<provider>`. The vault event name puts `vault_` in front of the
  provider method code. Validate every key: token format, and `return_url` must be https on the configured host.
- **GraphQL input** (`etc/schema.graphqls`):
  `extend input PaymentMethodInput { upturn_<provider>: Upturn<Provider>Input upturn_<provider>_vault: … }`.
  Every field needs `@doc`.
- **GraphQL data provider** (`etc/graphql/di.xml`): add an `AdditionalDataProvider` virtualType with an
  `allowedKeys` whitelist, and register it in `Magento\QuoteGraphQl\Model\Cart\Payment\AdditionalDataProviderPool`
  under each method code.
- **REST** needs nothing new. `additional_data` on the core `payment-information` endpoints reaches the same
  observer, and the module's config and payment-state routes are generic.
- After a schema change, run `herd php bin/magento cache:clean config`.

## 9. Vault
- `is_active_payment_token_enabler` is handled by core `VaultEnableAssigner`. Only create a token in the
  response handler when the transaction is approved (a pending payment creates it in the fetch command).
- `token_details` JSON holds the provider payment method id, customer id and card display data. Never store PANs.
- Map provider customers per Magento customer per account (see `upturn_payments_stripe_customer`). If the
  provider needs a similar table, add a new one in `etc/db_schema.xml` and regenerate the whitelist.

## 10. Tests (required): `Test/Unit/Provider/<Name>/...`
PHPUnit 12: attributes only, `createStub` for collaborators with no expectations. Cover at least:
- the signature verifier: valid, tampered, replayed, missing secret
- the API client with Guzzle `MockHandler`: encoding, auth headers, retries only when idempotent, error mapping
- the amount converter for zero-decimal and three-decimal currencies
- the response validator and the decline mapper
- the payment intent handler: approved, pending and authorised
- the fetch command: approved, amount mismatch flagged as fraud, denied, still waiting
- the request builders, especially that the amount comes from the order
- the data assign observer: bad token, foreign or plain-http return URL
- the webhook handler: signed parse, superseded intent ignored, missing order ignored

Run `herd php vendor/bin/phpunit -c dev/tests/unit/phpunit.xml.dist --no-extensions app/code/UpturnStudio/Payments/Test/Unit`.

## 11. Finish
```bash
herd php vendor/bin/phpcs --standard=Magento2 --warning-severity=0 app/code/UpturnStudio/Payments
herd php bin/magento i18n:collect-phrases -o app/code/UpturnStudio/Payments/i18n/en_US.csv app/code/UpturnStudio/Payments
herd php bin/magento setup:db-declaration:generate-whitelist --module-name=UpturnStudio_Payments   # only if db_schema changed
herd php bin/magento setup:upgrade --keep-generated                                                # only if db_schema changed
rm -rf generated/code/UpturnStudio/Payments
herd php bin/magento cache:flush   # this site's Redis backend needs a flush after di/events changes
```
Then verify:
- `upturnPaymentConfig` returns the new method's config for a cart.
- `PaymentMethodInput` lists the new input fields.
- An unsigned POST to the webhook URL returns 400.
- Run one sandbox payment end to end, including a 3DS or redirect case. Tell the user which webhook events to
  enable and to use a restricted or least-privilege API key.
