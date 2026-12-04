# UpturnStudio_Payments roadmap

Work still to do on the module, roughly in priority order. When you start an item, move it to "In progress";
when it is done, delete it here and describe it in the commit.

## Before go-live

- [ ] **End-to-end sandbox test.** No real Stripe payment has been run yet: the unit tests mock Stripe. In a
  Stripe sandbox, place orders through GraphQL and REST for each of these cases:
  - a card that succeeds
  - a 3D Secure card (`4000 0027 6000 3184`) through `handleNextAction` and `upturnConfirmPayment`
  - a declined card
  - an authentication that is abandoned and left for the expiry cron
  - a saved-card (vault) payment
  - an admin capture, refund and void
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

- [ ] **Luma checkout renderer.** A `view/frontend` payment renderer (RequireJS/Knockout) for the Luma
  checkout. It should mount the Payment Element in deferred mode, create a ConfirmationToken, and handle
  `requires_action` after place order. Add it through `checkout_index_index.xml` `jsLayout`. Do not fork the
  core template.
- [ ] **Express Checkout Element (Apple Pay / Google Pay / Link).** Wallet buttons on the cart and product
  pages. Apple Pay needs payment method domain registration in Stripe for each storefront domain.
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

- [ ] **Next provider.** Use the `upturn-payments-add-provider` skill
  (`resources/boost/skills/upturn-payments-add-provider/SKILL.md`).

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
