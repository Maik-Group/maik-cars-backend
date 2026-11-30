# Maik Cat: Stripe billing rollout gates

This integration is **disabled by default**. Existing free users receive no
automatic migration credits. Credits may be issued only by an explicit
administrator action, a successfully fulfilled qualifying Stripe invoice, or a
successfully paid one-time top-up.

## Configuration

Subscription enforcement and purchase logic have the same behavior in Stripe test and live accounts. **The Stripe secret key selects the mode automatically**: `sk_test_...` uses `sandbox`, and `sk_live_...` uses `production`. The payment mode must also match the verified webhook event `livemode` and the database price identities. Never mix the two environments for a wallet grant or transaction.

- `STRIPE_SECRET_KEY` and `STRIPE_WEBHOOK_SECRET` are private backend credentials for the same Stripe mode. Use separate webhook signing secrets for test and live.
- `STRIPE_RETURN_URL` and `STRIPE_PORTAL_RETURN_URL` are verified HTTPS return destinations. Returning from checkout never grants credit; only verified provider evidence does.
- `STRIPE_PORTAL_CONFIGURATION` and `STRIPE_RESTRICTED_PORTAL_CONFIGURATION` must enforce safe subscription changes.
- Save EUR and/or USD amounts in Subscription Plans or Credit Packages. The backend provisions and verifies matching Stripe prices before committing the save. Unverified prices cannot be purchased.
- Native external payments must meet Apple/Google policy and applicable country/program requirements before the app offers them. Keys do not provide policy approval.
## Operations

1. Run additive migrations against a verified staging database first. Do **not**
   run `migrate:fresh` on live or shared data.
2. Save catalog prices in the admin forms. Stripe product and price identifiers are
   assigned automatically; no separate publish action is required. Historical
   verified price snapshots remain immutable. Re-save a pre-existing unverified
   subscription offer to synchronize it; until then, it is not available for checkout.
   Credit packages support Create, Edit and Delete. Edit preloads both currency
   amounts, permits changes to the name, credit quantity and prices, and retains
   the package code. Existing configured currencies must retain a price; a
   missing currency can be added. Saving publishes verified revisions for changed
   prices or terms and synchronizes unverified offers. Delete retires every currency
   and revision in the configured Stripe environment, preserving all historical
   purchases. Recreate a removed package with the same code to assign new prices. If
   synchronization fails, the local changes roll back. Retrying the same price
   reuses its remote lookup identity.
3. Register raw-body webhook `POST /api/v1/billing/stripe/webhook` in the
   Stripe account with API version `2026-10-28.endive`; events must be sent
   to this HTTPS path. Enable workers and scheduled
   `stripe:recover-events` and `stripe:reconcile-orders`, plus daily
   `stripe:audit-wallet` ledger identity checks. Reconciliation
   never retries an ambiguous new charge: unresolved remote identities
   require manual investigation.
4. Verify duplicates, out-of-order webhooks, initial invoices, 1/3/6/12 month
   renewals, top-ups, refunds and dispute cases using separate Stripe sandbox.
5. Enforce subscription and credit access consistently; admins explicitly issue complimentary credits if needed.
6. Do not publish native live checkout until tax classification, merchant identity,
   portal policy, country/program approvals, app links and legacy paid rights
   are reconciled.

No Stripe success/return page is authoritative. Fulfillment occurs only after
verified provider evidence, and any unknown payment state remains pending
operator reconciliation.
