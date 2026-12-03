# Phase 3.4.2 — MySQL billing and subscription compatibility

Date: 2026-11-21. All MySQL tests used disposable `upi_saas_phase2_test_outbox_341`; the local staging application database and original `.env` were not used for test writes. No schema, production, provider, deployment, commit or push change was made.

## Original nine failures and classification

Original mixed run: **9 failed, 19 passed, 0 skipped (131 assertions)**. The complete failing query, exception and stack for each case were captured in `/tmp/phase3_4_1_mysql.log` (ephemeral local file). Relevant table schema: `plan_entitlements.value` is `JSON NOT NULL`, unique `(plan_id, feature_key)`; financial tables use restrictive foreign keys and rollback guards. Laravel MySQL connection has `strict=true`.

| Test | Original failure / expected behavior | Classification |
|---|---|---|
| `ManualBillingTest::test_admin_approval_renews_once_and_audits` | Expected 1 verification, found 2. `AssertionFailedError` at test line 107; no SQLSTATE/query failure. | Test isolation defect |
| `ManualBillingTest::test_invalid_reference_and_duplicate_receipt_submission_are_rejected` | Expected 1 payment, found 2. `AssertionFailedError` at line 155; no SQLSTATE/query failure. | Test isolation defect |
| `ManualBillingTest::test_paid_invoice_requires_seller_details_and_payment_instructions` | Expected invoice request to reject missing seller details; a prior test's seller settings remained. `AssertionFailedError` at line 183; no SQLSTATE/query failure. | Test isolation defect |
| `ManualBillingTest::test_incomplete_bank_evidence_cannot_activate` | Expected 0 verifications, found 1. `AssertionFailedError` at line 213; no SQLSTATE/query failure. | Test isolation defect |
| `SubscriptionEngineTest::test_legacy_backfill_is_explicit_and_idempotent` | Expected 0 subscriptions before `--apply`, found 1 from the preceding committed test. `AssertionFailedError` at line 64; no SQLSTATE/query failure. | Test isolation defect |
| `SubscriptionEngineTest::test_quota_is_atomic_with_order_creation_and_retry_is_not_counted` | Query-builder update bound bare `1` to JSON column; MySQL `SQLSTATE[22032] / 3140`, `QueryException` at `Connection.php:838`, test line 44. Expected valid JSON number. | Test fixture / MySQL compatibility issue |
| `SubscriptionEngineTest::test_account_limit_applies_to_creation_and_reactivation` | Same `SQLSTATE[22032] / 3140`, bare `1`, test line 53. | Test fixture / MySQL compatibility issue |
| `SubscriptionEngineTest::test_plan_feature_and_merchant_subscription_isolation` | Same `SQLSTATE[22032] / 3140`, bare `0` for false, test line 105. | Test fixture / MySQL compatibility issue |
| `SubscriptionEngineTest::test_plan_api_rate_limit_is_shared_across_api_routes` | Same `SQLSTATE[22032] / 3140`, bare `2`, test line 127. | Test fixture / MySQL compatibility issue |

Independent baseline runs confirmed the distinction: billing **18/18 passed** alone; subscription **5 passed, 4 failed** alone. The mixed contamination came from `MySqlBillingConcurrencyTest`, which intentionally disables `RefreshDatabase` transactions so forked MySQL connections can see committed fixtures. Laravel's static migrated state then let subsequent transactional tests inherit those committed rows and settings. No application billing verification bug was found in these five failures.

The four JSON failures used relation query-builder `update(['value'=>scalar])`, which bypasses `PlanEntitlement`'s Eloquent JSON cast. SQLite accepted the scalar binding; MySQL requires serialized JSON. Production plan writes use `updateOrCreate` on the model, and migration seed inserts use `json_encode`.

## Confirmed application defect beyond the original nine

The admin plan form allows `monthly_orders` and `active_accounts` to be unlimited (`null`). An added MySQL test reproduced `SQLSTATE[23000] / 1048 Column 'value' cannot be null` on `insert into plan_entitlements ... value = NULL`: Eloquent's ordinary JSON cast passed PHP null as SQL NULL, incompatible with the `JSON NOT NULL` column. Expected storage is JSON literal `null`. This was a real application defect, not merely a fixture issue.

## Changes

- `app/Models/PlanEntitlement.php`: serialize all entitlement values with `json_encode(..., JSON_THROW_ON_ERROR)` in the model setter. PHP null becomes JSON `null`; booleans and integers remain valid JSON. The existing JSON getter cast returns their original PHP types. Column type stays JSON.
- `tests/Feature/SubscriptionEngineTest.php`: update four values through a retrieved model so the cast/setter is exercised. Add admin plan test for unlimited limits and raw JSON `null` round trip.
- `tests/Feature/MySqlBillingConcurrencyTest.php`: after each committed fork test, run `migrate:fresh` only when the guarded disposable MySQL database prefix is present, then reset Laravel's migrated-state flag. Add a two-process one-order quota test; one order succeeds, the other receives a subscription validation error, leaving one order and one usage event.

Existing payment account validation, financial approval checks, provider adapters, webhook fixes, unique constraints and foreign keys were not weakened.

## Regression evidence

| Run | Result |
|---|---|
| Previously failing nine, in combined MySQL run | PASS — all nine now pass. |
| Complete `ManualBillingTest` on MySQL | PASS — 18 passed, 0 failed, 0 skipped (100 assertions). |
| Complete `SubscriptionEngineTest` on MySQL | PASS — 10 passed, 0 failed, 0 skipped (58 assertions). |
| Complete `WebhookOutboxTest` on MySQL | PASS — 24 passed, 0 failed, 0 skipped (232 assertions). |
| MySQL forked billing approval and quota contention | PASS — 2 passed, 0 failed, 0 skipped (9 assertions). |
| Combined focused MySQL run (above four suites) | PASS — 54 passed, 0 failed, 0 skipped (399 assertions). |
| Full SQLite suite | PASS — 616 passed, 0 failed, **22 skipped** (3712 assertions). Skips are declared environment-specific tests; the two MySQL fork tests skip on SQLite. |

## Remaining risk and verdict

**FOCUSED MYSQL TESTS VERIFIED.** The full MySQL suite was not run, so complete MySQL readiness is not claimed. MySQL 9.4.0 was used locally; behavior on other supported MySQL versions and persistent multi-worker production load remains unverified. `migrate:fresh` in concurrency teardown is guarded for disposable test databases only and must never be pointed at production. External Paytm/PhonePe sandbox verification remains blocked by unavailable credentials.
