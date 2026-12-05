# UpturnStudio_Payments roadmap

Work still to do on the module, roughly in priority order. When you start an item, move it to "In progress";
when it is done, delete it here and describe it in the commit.

## Before go-live

- [ ] **Finish the end-to-end sandbox test.** Verified in a Stripe sandbox on 2026-12-05, over GraphQL unless
  noted:
  - a card that succeeds, a declined card (then a retry on the same cart), and an express order over REST
  - 3-D Secure completed through `handleNextAction` and `upturnConfirmPayment` (the headless example)
  - 3-D Secure abandoned: the expiry cron denies the order and cancels the PaymentIntent
  - a saved card (vault): save on the first order, pay with it on the second
  - authorise only, then an admin capture and online refund, and a void (order cancel)
  - the Luma checkout: the 3-D Secure failure path and a plain card retry

  Still to check, all in a browser:
  - the Luma checkout with 3-D Secure completed
  - a redirect method through `upturnpayments/checkout/return`. iDEAL needs a EUR store; the demo store is USD.
  - Express Checkout: a Google Pay and an Apple Pay payment from the product page, cart page and minicart, as a
    guest and as a customer, and a 3-D Secure card in the wallet. Apple Pay needs a registered public domain.
- [ ] **Webhook check.** Point `stripe listen --forward-to` (or a Dashboard webhook) at
  `/upturnpayments/webhook/receive/provider/stripe`. Check `payment_intent.succeeded`, `payment_failed`,
  `canceled` and `charge.dispute.created`, and confirm that a re-delivered event is processed only once.
- [ ] **Integration tests** (`Test/Integration`). Cover:
  - the DI wiring of the facade, command pool and vault facade
  - the GraphQL `upturnPaymentConfig` / `upturnPaymentState` / `upturnConfirmPayment` resolvers and the
    `PlaceOrderOutput.upturn_payment` extension
  - the REST routes, including the `self` ownership checks
  - `Model\ResourceModel\WebhookEvent::claim()` against a real table
  - the two cron jobs

## Storefront

- [ ] **Hyvä Checkout compatibility.** The Luma renderer is RequireJS/Knockout, which Hyvä Checkout does not
  load. Hyvä themes with the Luma checkout fallback already work; Hyvä Checkout needs its own integration:
  - a Magewire payment component and template, registered in `hyva_checkout_components.xml` for `upturn_stripe`
  - the Payment Element mounted with Alpine.js, Stripe.js loaded under Hyvä's CSP (no inline script)
  - a place-order service that creates the ConfirmationToken before the order is placed, and handles
    `requires_action` (`handleNextAction`, then the confirm route) after it
  - the same return controller for redirect-based methods, and the evaluation API so the Payment Element's
    validation blocks Place Order
  - Hyvä keeps compatibility code in a separate module (for example `UpturnStudio_PaymentsHyvaCheckout`, a new
    module that needs approval), so stores without Hyvä do not load it
- [ ] **Saved-card UI** for the Luma checkout (vault renderer), and a "save this card" checkbox that maps to
  `is_active_payment_token_enabler`.

## Payments

- [ ] **Subscriptions renewal adapter.** Wire the Subscriptions module's renewal flow to `upturn_stripe_vault`
  with `PaymentInfo::MERCHANT_INITIATED` set, so the vault builder sends `off_session` and redirects are
  skipped. Handle `authentication_required` on renewal by notifying the customer with a link that brings them
  back on session.
- [ ] **Detach the Stripe PaymentMethod when a saved card is deleted.** Add a plugin or observer on vault token
  deletion that calls `POST /v1/payment_methods/{id}/detach`. Today the token disappears in Magento but stays
  attached to the Stripe Customer.
- [ ] **Sync refunds made in the Stripe Dashboard.** Handle `charge.refunded` / `refund.created` webhooks by
  creating an offline credit memo for the refunded amount. Skip refunds Magento started itself; match them on
  the refund id in `metadata`.
- [ ] **Partial and multiple capture.** `can_capture_partial` is `0`. Turn it on if partial invoicing is needed:
  pass `amount_to_capture`, and use `final_capture: false` where the account has multicapture enabled.
- [ ] **Authorisation expiry.** Card authorisations expire after about 7 days. Add a cron or admin notice for
  uncaptured `requires_capture` orders that are close to expiry.
- [ ] **Disputes.** Today a dispute only adds an order comment. Consider putting the order on hold on
  `charge.dispute.created`, and recording the outcome on `charge.dispute.closed`.
- [ ] **Admin (MOTO) orders.** `can_use_internal` is `0`. Supporting admin orders needs an admin form renderer
  and Stripe MOTO enabled on the account.

## Providers

Add each provider with the `upturn-payments-add-provider` skill
(`resources/boost/skills/upturn-payments-add-provider/SKILL.md`), and add a `docs/<provider>.md` for it.

**How this list was chosen.** No reliable public data shows which gateways Magento stores use, so the order
weighs three things:
- the gateways Magento ships with (PayPal, Braintree, Authorize.Net)
- providers that maintain an official Magento module and support headless or GraphQL checkouts
- names that recur in 2026 Magento gateway roundups (PayPal, Stripe, Braintree, Authorize.Net, Klarna, Adyen)

Check usage with clients before committing to an order.

**Before adding a provider, check whether Stripe already covers it.** Stripe's Payment Element already offers
Klarna, Afterpay/Clearpay, Amazon Pay, PayPal (in supported regions), iDEAL, Bancontact, Apple Pay and Google
Pay. A separate provider is only worth building when the merchant contracts with that company directly, needs
its own pricing, or Stripe does not support the method in their country.

### Prerequisite

- [ ] **Payment sessions in the provider SPI.** PayPal, Klarna and Adyen (Sessions flow) need a provider
  object created *before* `placeOrder`: a PayPal order to approve, a Klarna session for the widget, an Adyen
  session for Drop-in. Add an optional `createPaymentSession(CartInterface $quote, string $methodCode)` (or a
  `SessionProviderInterface`) plus `upturnCreatePaymentSession` GraphQL / REST. It must create the session from
  the cart total server-side, and the module must re-check that amount against the order at authorisation. Stripe
  doesn't need this, so it is not in the SPI yet.

### Tier 1: largest reach

- [ ] **PayPal (Checkout, Pay Later, Venmo).** The most-used online wallet, and in Magento core. Core's PayPal
  modules are dated and not headless-first, and Adobe Payment Services is Adobe Commerce only (US/CA). Build on
  the Orders v2 API:
  - the server creates the order (needs payment sessions)
  - the buyer approves with the JS SDK
  - `placeOrder` authorises or captures
  - webhooks are verified through `verify-webhook-signature`
  - vault through PayPal's payment method tokens
- [ ] **Adyen.** Enterprise and multi-region, with many local methods. Adyen's own module supports GraphQL from
  v8.2, so check whether clients need ours. Integration:
  - the storefront sends Drop-in `state.data` with `placeOrder`
  - `/payments`, then `/payments/details` for actions
  - the `action` maps to `REQUIRES_ACTION`
  - HMAC-signed notifications, acknowledged with `[accepted]`
- [ ] **Klarna (direct).** The largest BNPL brand in Magento roundups. Klarna Payments:
  - the server creates a session (needs payment sessions)
  - the widget `authorize()` returns an `authorization_token`
  - `placeOrder` creates the Klarna order with that token
  - captures and refunds through the Order Management API
  - Only needed for merchants with a direct Klarna contract; otherwise use Klarna through Stripe.

### Tier 2: strong in specific markets

- [ ] **Mollie.** Common in the Netherlands, Belgium and Germany (iDEAL, Bancontact, SOFORT/Klarna), with an
  official free Magento module that supports GraphQL. Integration:
  - Mollie Components card token, or redirect methods through the Payments API
  - webhooks only send a payment id with no signature, so always re-fetch (the generic layer already re-reads)
- [ ] **Braintree.** Owned by PayPal and in Magento core (`PayPal_Braintree`, which already has GraphQL). Build
  it only if clients want one unified API and webhook layer across providers; otherwise document using core.
  Integration:
  - Hosted Fields or Drop-in nonce
  - `transaction.sale`
  - 3-D Secure through `threeDSecure.verifyCard`
- [ ] **Checkout.com.** Enterprise card processing, strong in the UK, EU and Middle East. Integration:
  - Flow or Frames token
  - `POST /payments`
  - 3-D Secure redirect maps to `REQUIRES_ACTION`
  - `Cko-Signature` HMAC webhooks
- [ ] **Worldpay (Access Worldpay).** Long-standing UK and enterprise acquirer. Integration:
  - Checkout SDK session
  - the Payments API with 3-D Secure device data and challenge
  - event webhooks

### Tier 3: regional or legacy, on request

- [ ] **Authorize.Net.** US legacy gateway. Magento removed its native integration in 2.4. Integration:
  - Accept.js nonce
  - `createTransactionRequest`
  - signature-key HMAC webhooks
- [ ] **Square.** US, UK and AU small merchants with Square POS. Integration:
  - Web Payments SDK token
  - `CreatePayment`
  - `verifyBuyer` for strong customer authentication
  - HMAC webhooks
- [ ] **Amazon Pay, Afterpay/Clearpay (direct).** Only for merchants contracted directly; otherwise through
  Stripe.

**Not planned:** Adobe Payment Services (Adobe Commerce SaaS only, which does not apply to Mage-OS).

## Code quality

- [ ] **PHPStan.** Around 30 errors at level 6. Most come from calling Magento interfaces where only the concrete
  models have the method (`CartInterface::getCustomerId()`, `OrderPaymentInterface::getAdditionalInformation($key)`,
  `InfoInterface::setCcLast4()`, etc.). Narrow these with `instanceof` checks against the concrete classes. Also
  add `bitexpert/phpstan-magento` (it needs approval) so generated Factory/Proxy/Extension classes resolve.
- [ ] **Static helpers.** `Gateway\Helper\PaymentInfo` and `Gateway\Helper\CardBrand` use static methods
  (3 phpcs warnings). Convert them to injected services if they ever need plugins.
- [ ] **GraphQL module split.** GraphQL lives in this module, matching the sibling Subscriptions and TestGateway
  modules. The project guidelines prefer a separate `UpturnStudio_PaymentsGraphQl` module. Decide which to
  follow, then move `etc/schema.graphqls`, `etc/graphql/di.xml` and `Model/GraphQl` if you split it.
- [ ] **stripe-php.** The module uses a thin Guzzle client to avoid a new composer dependency. Switch to
  `stripe/stripe-php` (a `StripeClient` instance) if the dependency is approved. Only `Provider\Stripe\Model\ApiClient`
  and its callers change.
