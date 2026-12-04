# Adding a provider

Each provider lives in `Provider/<Name>/` and plugs into the generic layer through two interfaces and one
di.xml entry. Stripe is the reference implementation. Copy its shape file by file.

The full step-by-step guide is the **`upturn-payments-add-provider`** agent skill shipped with this module at
[`resources/boost/skills/upturn-payments-add-provider/SKILL.md`](../resources/boost/skills/upturn-payments-add-provider/SKILL.md).
Magento Boost installs it into the project's agent skills. This page is the overview.

## Checklist

1. **Research** the provider's intent model (authorise/capture, partial capture and refunds), client
   tokenisation, next-action flow, idempotency, webhook signing, minor units and saved-card model.
2. **Gateway config.** `Provider/<Name>/Gateway/Config/Config.php` extends `Magento\Payment\Gateway\Config\Config`.
   Do not decrypt secrets yourself: `backend_model="…\Encrypted"` in `config.xml` makes Magento decrypt on read.
3. **config.xml / system.xml.** Method `upturn_<name>` (and `upturn_<name>_vault`): `can_*` flags,
   `can_review_payment` and `can_fetch_transaction_info` set to `1`, encrypted secrets, the admin group with
   the webhook URL, and `TypePool` sensitive entries.
4. **di.xml.** Facade, value handler pool (with an active handler that hides the method until it is
   configured), validator pool, and a command pool with every command (`authorize`, `sale`, `capture`
   strategy, `settlement`, `vault_*`, `refund`, `void`, `cancel`, `fetch_transaction_information`,
   `accept_payment`, `deny_payment`). Also the command manager and the vault facade.
5. **Payment review.** Mark a pending transaction for anything not yet settled. Record
   `PaymentStateInterface::INFO_STATUS`. Implement `fetch_transaction_information` to approve, deny, flag fraud
   or wait.
6. **SPI.** `Provider/<Name>/Model/Provider.php` implements `Api\ProviderInterface`. Register it on
   `Model\ProviderPool` with a `\Proxy`.
7. **Webhooks.** `Api\WebhookHandlerInterface`: verify in `parse()`, then re-read and `Synchronizer::sync()` in
   `process()`. De-duplication is generic.
8. **Storefront input.** A data assign observer for `payment_method_assign_data_upturn_<name>` and
   `payment_method_assign_data_vault_upturn_<name>`, the `PaymentMethodInput` extension in `schema.graphqls`,
   and the GraphQL `AdditionalDataProviderPool` entry with a key whitelist.
9. **Tests** under `Test/Unit/Provider/<Name>/`, the same coverage as Stripe's (see [testing.md](testing.md)).
10. **Docs.** Add `docs/<name>.md` and a row to the README tables.

## What you get for free

The generic layer gives every provider these:

- `upturnPaymentConfig`, `upturnPaymentState`, `upturnConfirmPayment`, `PlaceOrderOutput.upturn_payment` and the
  REST equivalents
- payment review sync under a per-order lock, cart restore on failure, and the abandoned-payment cron
- the webhook route, de-duplication, retry claiming and retention
- orphaned-payment release on order save failure (through `releaseOrphanedPayment()`)
