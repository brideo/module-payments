# Testing

## Unit tests

PHPUnit 12, attributes only. They cover the generic layer and Stripe without network access (Guzzle
`MockHandler`):

```bash
herd php vendor/bin/phpunit -c dev/tests/unit/phpunit.xml.dist --no-extensions app/code/UpturnStudio/Payments/Test/Unit
```

| Area | Tests |
| --- | --- |
| Stripe API client | form encoding, auth and version headers, retries only when idempotent, `Stripe-Should-Retry`, error mapping |
| Amounts | two-, zero- and three-decimal currencies |
| Webhooks | signature valid, tampered, replayed or missing; signed parse; superseded intent and missing order ignored; processor de-duplication and retry |
| Gateway | response validator, decline messages, PaymentIntent handler (approved, pending, authorised), fetch command (approve, fraud, deny, wait), request builders |
| Storefront input | confirmation token format, return URL host and https |
| State | payment review vs settled status, cart restore on failure |
| Config | secrets returned as Magento decrypted them; hidden without the publishable key |
| Luma checkout | checkout config provider, return controller (success, failure, foreign orders), store-host return URLs |

## Static analysis

```bash
herd php vendor/bin/phpcs --standard=app/code/UpturnStudio/Payments/phpcs.xml app/code/UpturnStudio/Payments
herd php vendor/bin/phpstan analyse --memory-limit=2G -c app/code/UpturnStudio/Payments/phpstan.neon
```

`examples/` and `Test/` are excluded. The known PHPStan noise (Magento interfaces narrower than the models) is
listed in the [roadmap](../ROADMAP.md#code-quality).

## Manual testing with Stripe

1. Use a Stripe **sandbox** and test keys. Set the publishable and secret keys and enable the method
   ([configuration.md](configuration.md)).
2. Make webhooks reachable ([webhooks.md](webhooks.md#local-development)).
3. Run the example checkout ([`examples/headless-checkout`](../examples/headless-checkout)), the Luma checkout
   ([luma-checkout.md](luma-checkout.md)) or your storefront.
4. Work through these cases:

| Case | Card / action | Expect |
| --- | --- | --- |
| Success | `4242 4242 4242 4242` | `SUCCEEDED`, order invoiced |
| Authorise only | Payment action Authorize, `4242…` | `AUTHORIZED`; online invoice captures |
| 3-D Secure pass | `4000 0027 6000 3184`, complete | `REQUIRES_ACTION` → `SUCCEEDED` |
| 3-D Secure fail | `4000 0027 6000 3184`, fail | `FAILED`, order cancelled, `cart_restored` |
| Abandoned 3-D Secure | close the modal and wait | webhook or cron denies the order |
| Decline | `4000 0000 0000 0002` | GraphQL error, no order, cart still active |
| Saved card | logged in, save then reuse | vault token created; second order uses `upturn_stripe_vault` |
| Refund | online credit memo | Stripe refund for the amount |
| Duplicate webhook | resend from the Dashboard | second delivery `200`, processed once |

## Integration tests

Not written yet. See the [roadmap](../ROADMAP.md#before-go-live).
