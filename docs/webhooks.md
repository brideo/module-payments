# Webhooks

Webhooks let the provider settle an order when the customer never returns to the storefront: they close the
tab during 3-D Secure, a bank transfer clears days later, or a redirect fails. They are required for a
correct integration.

## Endpoint

```
POST https://<store>/upturnpayments/webhook/receive/provider/<provider_code>
```

For Stripe: `https://<store>/upturnpayments/webhook/receive/provider/stripe`. Use the base URL of the store view
the provider account belongs to. The store resolved from the URL decides which webhook secret is used.

The endpoint is a frontend controller with CSRF validation disabled for this route only (`CsrfAwareActionInterface`).
Authentication comes from the provider's signature.

## Processing

```
Controller\Webhook\Receive
  └── Model\Webhook\Processor::process(provider, payload, headers, storeId)
        1. Provider handler parse()       verify signature + timestamp → Event(id, type, storeId, payload)
                                          invalid → 400, nothing recorded
        2. ResourceModel\WebhookEvent::claim()
                                          new event → insert "processing"
                                          already processed / in progress → skip, 200
                                          failed, or processing for over 5 minutes → claim again
        3. Provider handler process()     look up the order, re-read the provider, Synchronizer::sync()
        4. markProcessed() → 200          or markFailed(error) + rethrow → 500, provider retries
```

Handlers never trust the webhook body to change an order. They use it to find the order, then re-read the
current PaymentIntent from the provider API. Old events are ignored when they refer to an earlier
PaymentIntent than the one the payment holds now, and when they arrive before the order exists (placement still
in flight).

Event records are kept for `upturnstudio_payments/webhook/retention_days` (30) days, then removed by cron.

## Stripe events

Subscribe the endpoint to:

| Event | Effect |
| --- | --- |
| `payment_intent.succeeded` | Order in review → approved and invoiced |
| `payment_intent.amount_capturable_updated` | Order in review → approved (authorised, captured on invoice) |
| `payment_intent.payment_failed` | Order in review → denied, intent cancelled |
| `payment_intent.canceled` | Order in review → denied |
| `payment_intent.processing` | Recorded; the order stays in review |
| `charge.dispute.created` | Order comment with amount and reason |
| `charge.dispute.closed` | Order comment with the outcome |

Set the endpoint's API version to the module's pinned version (`2026-09-30.endive`) when you create it.

### Signature verification

`Provider\Stripe\Model\Webhook\SignatureVerifier` checks the `Stripe-Signature` header:

- HMAC-SHA256 of `"{t}.{raw body}"` with the endpoint's signing secret, compared with `hash_equals`
- any `v1` signature may match (Stripe sends several during secret rotation)
- timestamp within 300 seconds, so captured requests cannot be replayed later

The raw body is used exactly as received. A proxy that re-encodes JSON breaks signatures.

## Local development

Stripe cannot reach `*.test` domains. Two options:

**A public tunnel (closest to production).** Share the store with `herd share` (Expose) or another tunnel.
Create a webhook endpoint for the public URL in the Stripe Dashboard, or with the API, and save its signing secret.
The demo repository's `webhook.sh` automates this: it starts `herd share`, creates the endpoint, saves the secret
to Magento and deletes the endpoint on exit.

**The Stripe CLI.**

```bash
stripe listen --api-key "$STRIPE_TEST_KEY" \
  --forward-to https://magento-demo.test/upturnpayments/webhook/receive/provider/stripe --skip-verify \
  --events payment_intent.succeeded,payment_intent.amount_capturable_updated,payment_intent.payment_failed,payment_intent.canceled,payment_intent.processing,charge.dispute.created,charge.dispute.closed
```

Save the `whsec_…` it prints as the webhook secret (`config:set payment/upturn_stripe/webhook_secret`).

### Checking delivery

```sql
SELECT event_type, status, attempts, last_error, created_at
FROM upturn_payments_webhook_event ORDER BY entity_id DESC LIMIT 20;
```

Rejected calls are logged in `var/log/upturn_payments.log` with the reason (for example "The Stripe webhook
signature does not match."). The Stripe Dashboard shows each delivery attempt and the response.
