# SaaS operator guide — Phases 1 and 2

Phase 1 implements a subscription catalogue and entitlement gate. Phase 2 adds manual SaaS subscription invoices, external payment reports, administrator bank verification, manual renewal and credit note records. Merchant customer payments still settle directly to merchant-owned provider accounts. The seeded Full Access plan has **₹0 placeholder monthly/yearly prices**; an administrator must configure real prices and platform payment instructions before taking subscription payments. No external billing provider, mandate or automatic recurring payment is configured.

## Schema and migration sequence

Run the existing migrations first, including `2026_11_21_000001_add_saas_entitlements_to_users.php`, then `2026_11_22_000001_create_saas_subscription_tables.php` in an approved nonproduction rehearsal. The new migration creates `plans`, versioned `plan_prices`, `plan_entitlements`, `subscriptions`, `subscription_events`, `usage_counters`, and `usage_events`. The seeded Full Access plan has unlimited live orders/accounts, sandbox and analytics enabled, a 1000/min plan API ceiling, 90 days of merchant webhook history, and one configured team seat (team membership is not built). Admin can edit or deactivate plans; existing subscriptions continue to refer to their plan. There is no plan delete route; subscription foreign keys restrict deletion.

Next, review `2026_11_23_000001_create_manual_billing_tables.php` for the manual billing tables. It does not alter customer `orders` or payment accounts. See `BILLING_DATABASE.md` for relationships and financial constraints.

Historical `orders.user_id` and `payment_accounts.user_id` stay unchanged. Do not use customer orders to record SaaS subscription payments. Current month usage includes preexisting live orders before the first counter is written; new operations create uniquely keyed usage events in the same transaction as the order/account. Period boundaries use UTC calendar months.

## Existing merchant policy and backfill

The migration creates tables and the catalogue **without changing merchant subscriptions or access**. An existing approved merchant with null `users.subscription_ends_at` and no subscription retains legacy access through the compatibility rule in `MerchantEntitlements`. A merchant with a non-null legacy expiry keeps that expiry. Self signups stay pending until approval. New admin-created merchants and newly approved self signups receive a trial when an eligible plan is available. New merchants do not enter the legacy backfill.

Preview grandfathering with `php artisan saas:backfill-legacy`. After reviewing eligible IDs and taking a backup, run `php artisan saas:backfill-legacy --apply --reviewed-by=ADMIN_EMAIL --reason="Reviewed existing merchant access"`. The command only selects active, approved merchants with null legacy expiry and no subscription, rechecks each under a row lock, and records actor/reason in `subscription_events`. Re-running it skips already imported merchants. Do not run it before reviewing which merchants should retain indefinite access. Admin may later assign an end date or plan, with audit history.

## Lifecycle and enforcement

The homepage and Billing list active plans by display order, then ID. An approved signup receives the first active trial-eligible plan in that order. When trials are disabled, new signups can purchase a plan after approval.

Statuses: `awaiting_payment`, `trialing`, `active`, `past_due` (effective grace until `grace_ends_at`), `cancelled`, `expired`, `suspended`, `legacy_grandfathered`. Time expiry is computed by `MerchantEntitlements::status()` at read time; it does not require a scheduler. Approval calls `SubscriptionManager::startTrial`. Eligible merchants receive the configured trial period (14 days by default). Repeat calls reuse the existing subscription. Admin actions `activate`, `suspend`, `cancel`, `extend`, `plan`, and `past_due` pass through `SubscriptionManager::transition` and create subscription events plus `AdminAuditLog` entries. Cancellation is immediate in Phase 1. Admin panel access requires role and recent password confirmation.

The central `MerchantEntitlements` service checks live order access and quota inside `OrderService::create` under the merchant row lock. It checks account limits in `PaymentAccountController::store` and reactivation in `toggle`. `OrderService::createSandbox` checks the sandbox feature. `AuthenticateApiKey` applies the configured plan API request ceiling in addition to existing global/key/IP limits. The merchant dashboard hides the analytics chart when analytics access is false, and the order details page limits visible webhook history by plan. Historical orders remain viewable, existing verification runs, and outbound webhook delivery does not stop when a subscription expires.

Admin pages: **Admin → Plans**, **Admin → Subscriptions**, and each merchant's subscription detail/action page. Merchants see **Subscription** in the sidebar with status, trial/expiry dates, and quota usage. Billing shows the same published catalogue as the homepage and offers monthly and yearly checkout.

## Phase 2 manual billing

Admin configures platform bank instructions, seller identity and accountant-reviewed tax settings in **Admin → Billing → Payment and tax settings**. Plan prices must be nonzero before merchants can request an invoice. Merchant **Billing** shows available monthly/yearly plan prices, invoices, payment reports, private receipt downloads and verification notices.

The merchant pays outside the SaaS app and submits a UTR/reference, date and optional private receipt. This creates `pending_verification` only. Admin reviews the actual platform bank/payment record and enters matching reference, exact amount/date and reason. A locked, idempotent transaction verifies the payment, marks the invoice paid and renews the subscription. Active paid terms extend from paid-through; expired/trial/legacy terms start at approval. Rejection keeps access unchanged and permits a new report. A daily scheduler marks unpaid invoices overdue. Admin can record reconciliation notes, cancel unpaid invoices and record external refunds through credit notes.

Invoice PDFs are downloadable through authorized routes. They are financial records, **not a claim of GST compliance**. Tax mode/rates and legal details require accountant review. No automatic renewal, payment provider webhook, coupon or mandate exists. See `BILLING_ARCHITECTURE.md`, `BILLING_WORKFLOW.md` and `BILLING_OPERATIONS.md` for details.

## Verification and limitations

PHP 8.2 isolated SQLite run: **629 tests, 3600 assertions, 21 skipped, 0 failures**. The 21 skips are 20 existing MySQL/`pcntl` provider/webhook tests plus the new dedicated-MySQL billing race test. A separate disposable local MySQL database ran the billing and two-process approval tests: **12 tests, 71 assertions, 0 failures**; it was deleted after testing. Provider production accounts, live bank reconciliation, queue/scheduler operation, mail delivery and staging UI still require runtime verification. Automatic recurring payments are not implemented.
