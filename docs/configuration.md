# Configuration

Admin: **Stores → Configuration → Sales → Payment Methods → Stripe (Upturn Payments)**.

## Stripe settings

| Field | Config path | Default | Notes |
| --- | --- | --- | --- |
| Enabled | `payment/upturn_stripe/active` | `0` | The method still stays hidden until both API keys are set |
| Title | `payment/upturn_stripe/title` | Pay by card or wallet (Stripe) | Shown at checkout and on orders |
| Publishable key | `payment/upturn_stripe/publishable_key` | - | `pk_test_…` / `pk_live_…`. Public: returned to the storefront |
| Secret key | `payment/upturn_stripe/secret_key` | - | Encrypted. Use a restricted key (`rk_…`), see [stripe.md](stripe.md#api-keys) |
| Webhook signing secret | `payment/upturn_stripe/webhook_secret` | - | Encrypted. `whsec_…` from the webhook endpoint |
| Payment action | `payment/upturn_stripe/payment_action` | `authorize_capture` | `authorize` holds the money and captures it when you invoice |
| Saved cards | `payment/upturn_stripe_vault/active` | `1` | Lets logged-in customers save cards (Magento vault) |
| Saved cards title | `payment/upturn_stripe_vault/title` | Saved cards (Stripe) | |
| Express Checkout Buttons | `payment/upturn_stripe/express_checkout_active` | `0` | Wallet buttons on Luma product and cart pages and in the minicart, see [express-checkout.md](express-checkout.md). Apple Pay needs each domain registered in Stripe. |
| Show Express Checkout On | `payment/upturn_stripe/express_checkout_locations` | `product,cart,minicart` | |
| Express Checkout Button Height | `payment/upturn_stripe/express_checkout_button_height` | - | 40–55 pixels; empty lets Stripe choose |
| Allow redirect methods | `payment/upturn_stripe/allow_redirects` | `1` | `0` limits checkout to methods that never leave the page |
| Return URL | `payment/upturn_stripe/return_url` | - | Where redirect-based methods send the customer back. The storefront may send its own `return_url`, but only on this URL's host. |
| Statement descriptor suffix | `payment/upturn_stripe/statement_descriptor_suffix` | - | Added to the card statement descriptor |
| Payment from applicable countries | `payment/upturn_stripe/allowspecific`, `specificcountry` | all | |
| Debug | `payment/upturn_stripe/debug` | `0` | Logs each Stripe call's method, path, HTTP status and `Request-Id` (never bodies or keys) |
| Sort order | `payment/upturn_stripe/sort_order` | `10` | |

Set values from the CLI with `config:set`. It runs the Encrypted backend, so secrets are stored encrypted:

```bash
herd php bin/magento config:set payment/upturn_stripe/publishable_key pk_test_…
herd php bin/magento config:set payment/upturn_stripe/secret_key rk_test_…
herd php bin/magento config:set payment/upturn_stripe/webhook_secret whsec_…
herd php bin/magento config:set payment/upturn_stripe/active 1
herd php bin/magento cache:clean config
```

To keep keys out of the database per environment, add `--lock-env` (writes `app/etc/env.php`) or use
environment variables such as `CONFIG__DEFAULT__PAYMENT__UPTURN_STRIPE__SECRET_KEY`. The secret key and
webhook secret are registered as `sensitive` and `environment` in `Magento\Config\Model\Config\TypePool`, so
`app:config:dump` never writes them to `config.php`.

## Module settings (no admin UI)

| Config path | Default | Meaning |
| --- | --- | --- |
| `upturnstudio_payments/pending/abandon_after` | `60` | Minutes an order may wait in `payment_review` for 3-D Secure or a redirect before the cron denies it (minimum 15) |
| `upturnstudio_payments/webhook/retention_days` | `30` | Days webhook event records are kept for de-duplication (minimum 7) |

## Cron jobs (group `default`)

| Job | Schedule | What it does |
| --- | --- | --- |
| `upturnstudio_payments_expire_abandoned` | every 15 minutes | Syncs orders older than `abandon_after` that are still in `payment_review`, then denies any still waiting for the customer. Releases the hold or cancels the intent and cancels the order. |
| `upturnstudio_payments_clean_webhook_events` | 03:17 daily | Deletes webhook event records older than `retention_days` |

Cron must run (`bin/magento cron:run` from the system crontab). Otherwise abandoned orders stay in
`payment_review` until a webhook arrives.

## Database tables

| Table | Purpose |
| --- | --- |
| `upturn_payments_webhook_event` | One row per provider event id: status (`processing`/`processed`/`failed`), attempts and last error. Unique on (`provider_code`, `event_id`). |
| `upturn_payments_stripe_customer` | Maps a Magento customer to a Stripe Customer per Stripe account (`account_key` is a hash of the publishable key). Cascades on customer delete. |

## Logs

| File | Contents |
| --- | --- |
| `var/log/upturn_payments.log` | Declined or invalid gateway responses, Stripe unreachable, webhook rejections and failures, cron actions, orphan releases; plus one line per Stripe call when Debug is on |
| `var/log/exception.log` | Unexpected exceptions, as for any module |

## Scope

Every Stripe setting can be set per website or store view. Requests use the order's store, so two websites can
take payments into different Stripe accounts. Saved cards are scoped per account through `account_key`.
