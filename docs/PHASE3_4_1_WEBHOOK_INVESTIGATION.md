# Phase 3.4.1 — Webhook outbox test investigation

Date: 2026-11-21. No production data, credentials, funds, deployment, commit or push were used. Tests ran in the isolated local staging snapshot and disposable databases. Paytm and PhonePe external verification remains blocked.

## Original failure evidence

The independently run `WebhookOutboxTest` produced **23 failed, 1 passed (7 assertions)**. All 23 failures were `Illuminate\Validation\ValidationException: Add an active Live payment account before creating Live orders.` The common stack was `OrderService::create()` line 44 → `OrderService::resolveAccount()` line 919 → `ValidationException::withMessages()` line 70. The one sandbox-only test passed because it does not select a Live payment account. Full original output was captured locally at `/tmp/phase3_4_1_outbox_before.log` (ephemeral evidence file).

## Root cause and lifecycle trace

The suite's `setUp()` created a synthetic merchant and an active-by-default `paytm_business` account owned by that merchant. The account had a Live payment environment, and no relationship or activation defect was found. The local staging `.env` deliberately sets `GATEWAY_ENABLE_PAYTM_BUSINESS=false`; `config/gateway.php` reads that value. `OrderService::resolveAccount()` filters Paytm Business accounts when the feature flag is false, then correctly rejects the Live order because no eligible account remains. This is an environment-dependent fixture assumption, not an outbox creation or delivery regression. It must not be fixed by weakening Live account validation.

After a valid order is created, `OrderService` records state transitions; `WebhookOutboxService::record()` locks the order in the transaction and stores immutable payload, merchant order ID, event ID and sequence. `WebhookOutboxDispatcher` claims due events and queues `SendWebhook`; the job validates snapshot and destination, signs the payload, records attempts/logs, and handles retries, duplicate publications and terminal status. The initial 23 tests stopped before this lifecycle began.

The full suite initially had **132 failed, 1 skipped, 503 passed (3223 assertions)** under the local `.env` flag. Many other legacy payment/webhook tests inherited the same flag, confirming a test runtime isolation issue. No real provider call was needed or made.

## Fixes

- `tests/Feature/WebhookOutboxTest.php`: explicitly enables Paytm Business policy for this legacy synthetic provider scenario; fixture now declares `is_active=true` and `is_default=true` and asserts owner, activity and Live environment. `Http::preventStrayRequests()` remains active; no provider credentials are used.
- `phpunit.xml`: explicitly sets `GATEWAY_ENABLE_PAYTM_BUSINESS=true` for the test process, independent of a developer `.env`. Security tests that verify the disabled policy explicitly set it false within those tests. The actual local staging `.env` remains false and production policy is unchanged.

No application account eligibility, payment integration or webhook delivery code changed.

## Verification

| Check | Result | Exact count and evidence |
|---|---|---|
| Outbox suite, SQLite | PASS | 24 passed, 0 failed, 0 skipped; 232 assertions. |
| Outbox suite, disposable MySQL | PASS | 24 passed, 0 failed, 0 skipped; 232 assertions. Database `upi_saas_phase2_test_outbox_341`. |
| Full SQLite suite, including payment engine, SaaS, billing and all webhook tests | PASS | 615 passed, 0 failed, 21 skipped; 3707 assertions. Skips are test-declared environment gates, including MySQL-only cases. |
| MySQL concurrent billing approval | PASS | 1 passed, 0 failed, 0 skipped; 6 assertions in the same disposable MySQL database. |
| Mixed MySQL billing/subscription/concurrency attempt | FAIL | 19 passed, 9 failed, 0 skipped; 131 assertions. Four billing assertions observed rows from other tests because their `RefreshDatabase` behavior did not isolate the committed concurrency fixture. Four subscription tests failed with MySQL JSON `plan_entitlements.value` writes using bare scalar values; one backfill count saw a committed subscription. These are separate MySQL test/data compatibility findings; no billing source change was made in this focused outbox phase. |
| Paytm/PhonePe external sandbox | BLOCKED | Authorized sandbox credentials unavailable. |

Focused outbox assertions cover intent creation and merchant/order association, immutable signed payload and sequence, successful and failed delivery, retry schedule and exhaustion, duplicate suppression, invalid destination blocking, delivery logs, crash recovery and idempotency. HTTP calls in tests are faked; simulated payment results are not provider settlement evidence.

## Remaining risk

The mixed MySQL billing/subscription failures need a separately scoped investigation before claiming broad MySQL regression readiness. The local test process explicitly enables the legacy Paytm Business feature for synthetic scenarios; the running local staging application continues to have it disabled. Continuous queue workers and external provider callbacks were not tested in this phase.
