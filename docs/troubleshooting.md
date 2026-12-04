# Troubleshooting

## "The "upturn_stripe" payment method is not available."

The method is hidden until **all** of these hold for the cart's store:

- `payment/upturn_stripe/active` = 1
- a publishable key **and** a secret key are set
- the cart's billing country is allowed (`allowspecific` / `specificcountry`)

```bash
herd php bin/magento config:show payment/upturn_stripe/active
herd php bin/magento config:show payment/upturn_stripe/publishable_key
herd php bin/magento cache:clean config
```

## Webhooks return 400

Check `var/log/upturn_payments.log` for the reason:

| Reason | Fix |
| --- | --- |
| signing secret is not configured | Set `payment/upturn_stripe/webhook_secret` |
| signature does not match | The secret belongs to a different endpoint, or the body was altered by a proxy. Copy the `whsec_…` of *this* endpoint. With `stripe listen`, use the secret it prints. |
| timestamp is outside the tolerance | Server clock is off, or a very old event was replayed |
| Stripe-Signature header is missing | The request did not come from Stripe |

## Webhooks return 500

Processing failed after verification. See `upturn_payments_webhook_event.last_error` and `var/log/exception.log`.
Stripe retries automatically, and a failed event is claimed again on the next delivery.

## Orders stuck in "Payment Review"

- The customer did not finish 3-D Secure and no webhook arrived. Check that webhooks are delivered and that
  cron runs. The expiry job denies orders after `abandon_after` minutes.
- The fetch command flagged fraud (amount or currency mismatch). Review the order and use **Accept** or
  **Deny Payment** in admin.

## Every Stripe call fails with an authentication error

The secret key is wrong, or it was decrypted twice by custom code. Values whose `config.xml` entry has
`backend_model="…\Encrypted"` are already decrypted when read through scope config. Check the stored value with
`n98-magerun2 config:store:get payment/upturn_stripe/secret_key --decrypt`.

## `permission_error` from Stripe

The restricted key is missing a permission. See the list in [stripe.md](stripe.md#api-keys).

## "The return URL is not allowed for this store."

The storefront sent a `return_url` that is not https or is on a different host from the configured **Return
URL**. Set the Return URL to a page on the storefront's domain.

## `upturnpayments/checkout/return` returns 404

Magento caches the list of controller classes (`app_action_list`). After adding the module or upgrading to a
version with a new controller, clean the config cache. If it still returns 404, remove the entry:

```bash
herd php bin/magento cache:clean config
herd php bin/magento cache:flush   # if the 404 persists
```

## The Stripe form does not appear in the Luma checkout

Check the browser console. `Script error for "upturnStripeJs"` means Stripe.js was blocked: check the CSP report
and `etc/csp_whitelist.xml`. A blank area with no error usually means stale static files: see
[luma-checkout.md](luma-checkout.md#after-deploying).

## Config or schema changes have no effect

```bash
herd php bin/magento cache:clean config graphql_query_resolver_result config_webservice
rm -rf generated/code/UpturnStudio/Payments   # after constructor or plugin changes
```

On Redis-backed environments a full `cache:flush` is sometimes needed after `di.xml` or `events.xml` changes.

## Every page returns 500

Usually the search engine (OpenSearch) is down, not this module. Check `var/log/exception.log`.
