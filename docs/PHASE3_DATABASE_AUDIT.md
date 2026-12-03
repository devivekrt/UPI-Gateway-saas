# Phase 3 database and migration audit

Audit date: 2026-11-21. Reviewed migration history through Phase 2, constraints, indexes, monetary types and disposable database behavior. No production database or production migration was touched.

## Findings

| ID | Severity | Status | Component | Evidence and impact | Recommended action |
| --- | --- | --- | --- | --- | --- |
| DB-01 | Medium | Verified source defect | `app/Services/MerchantEntitlements.php:64-79`, `config/app.php:69` | Usage fallback and first counter seed compare `orders.created_at` to UTC month boundaries, while default app timestamps use Asia/Kolkata. At month turnover, pre-counter live orders near 00:00–05:29 IST can be assigned to the wrong month, understating quota. New counter-backed orders are serialized. | Store/compare all order and counter timestamps in UTC or convert the month boundary to the order timestamp timezone; add a turnover regression test. |
| DB-02 | High | Verified data-loss hazard | `database/migrations/2026_11_22_000001_create_saas_subscription_tables.php:61-64`, `database/migrations/2026_11_23_000001_create_manual_billing_tables.php:76-79` | Phase 1/2 `down()` paths drop subscription, usage, invoice, payment, credit-note and audit-related tables. A rollback after real activity destroys commercial records. | Treat migrations as forward-only after launch; backup before deployment; replace destructive rollback with explicit guarded recovery plan. |
| DB-03 | Medium | Verified integrity gap | `app/Models/InvoiceItem.php:9-12`, `database/migrations/2026_11_23_000001_create_manual_billing_tables.php:30-35` | No DB constraint links item sum to invoice total; model guard misses item creation after invoice issue. | Enforce item immutability and reconcile aggregate totals before/after issuance. |
| DB-04 | Medium | Verified schema/operational gap | `database/migrations/2026_11_23_000001_create_manual_billing_tables.php:63-73` | Credit notes lack a component tax snapshot; merchant notifications and receipt files have no explicit retention plan in schema/workflow. | Set accounting requirements with adviser; implement retention and auditable archive policy. |

## Positive checks

- Tenant foreign keys use restricted deletes on financial and subscription records. Invoice number, active/verified payment reference and external refund reference have unique constraints. Usage period/source uniqueness supports idempotency.
- INR amounts, tax and verified amounts are unsigned integer paise (`amount_minor`, `tax_minor`, `total_minor`); conversion is centralized in `BillingMoney`. MySQL JSON entitlement storage was exercised using the model cast.
- Invoice numbers derive from the inserted auto ID; MySQL unique constraint and transaction behavior were exercised with concurrent requests.
- Existing merchant compatibility is deliberate: grandfathering/backfill is explicit and idempotent in `SubscriptionEngineTest`; new signups require approval/trial. A merchant without a subscription is grandfathered only under the legacy status path, which needs production data review before launch.
- Indexes cover invoice merchant/status, status/due, payment status/created, normalized reference, subscription merchant/status, usage period uniqueness, and notification merchant/created. Growing billing dashboard aggregates and nested payment history need staging scale profiling.

## Isolated database tests

SQLite: 629 tests, 3600 assertions, 21 skipped, zero failures. MySQL 9.4.0 disposable database: 14 tests, 76 assertions, zero failures: 11 manual billing tests, one concurrent admin approval test, one concurrent invoice request test, one concurrent quota test. The disposable database was dropped. First temporary MySQL run used an invalid direct JSON update in the test harness; corrected model-cast setup passed. This was not an application failure. MySQL-specific provider/outbox concurrency tests skipped in the SQLite suite were not all rerun; do not infer complete MySQL regression coverage.
