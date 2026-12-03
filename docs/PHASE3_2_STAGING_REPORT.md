# Phase 3.2 staging re-verification

Date: 2026-11-21. Scope: Phase 0–3.1 documentation and current worktree, with a **local disposable MySQL staging rehearsal**. This was not a deployment to a dedicated staging host. All test identities, bank references and seller details were synthetic; no payment or refund was sent. No production database was accessed.

## Check results

| # | Check | Status | Evidence and limit |
| --- | --- | --- | --- |
| 1 | Fresh installation and migrations | **PASS** for disposable MySQL; **NOT TESTED** for hosted installer | Fresh MySQL 9.4.0 database ran all 27 migrations, creating 35 tables. Restored database also reported all migrations `Ran`. Browser installer, web server, TLS and host permissions were unavailable. |
| 2 | Existing merchants and legacy backfill | **PASS** | Synthetic approved legacy merchant: dry run made no changes; explicit apply created one `legacy_grandfathered` subscription and event; repeat apply made no duplicate. A new approved merchant received a trial. Non-null legacy expiry behavior is covered by automated suite, not the live staging host. |
| 3 | Backup and actual restore | **PASS** for database; **NOT TESTED** for private files/keys | `mysqldump --single-transaction` backup (61,193 bytes) restored to a second disposable database. Both had 27 migrations/35 tables. INSERT statements for all 17 populated tables, column metadata, indexes and foreign keys matched; application loaded restored invoice snapshot, verified credit note and two subscriptions. MySQL dump text differed in database label and regenerated explicit charset clauses, so raw file equality was not used as the data check. Private receipts and encryption-key recovery were not rehearsed. |
| 4 | Seller details and invoice snapshots | **PASS** | Missing seller settings rejected by automated tests; synthetic seller/contact/instructions were frozen, then settings changed and original invoice retained seller. Restored copy retained the snapshot. |
| 5 | Monthly/yearly calculations and PDF | **PASS** | Synthetic ₹100 monthly and ₹1,000 yearly, no tax, produced exact 10,000/100,000 paise totals. Both PDFs parsed with `pypdf` and contained seller, contact and correct total. Long instructions and two-page PDF are covered by automated tests. GST format is not certified. |
| 6 | Manual report and bank-record review | **PASS** for workflow controls; **BLOCKED** for real bank evidence | Synthetic report left trial unchanged; approval with complete entered statement locator, receiving account, reference/amount/date checklist and reason marked invoice paid and subscription active. Missing/mismatched evidence tests passed. No bank statement integration or independent real-bank confirmation was available. |
| 7 | Duplicate reference and concurrent approval | **PASS** | MySQL `ManualBillingTest` covered duplicate pending/verified references; separate two-process MySQL approval test left one verification and one subscription extension. No real bank settlement was tested. |
| 8 | Credit note and separate refund verification | **PASS** for state transitions; **BLOCKED** for real refund evidence | Synthetic credit note remained `unverified` and invoice `paid`; separate matching synthetic bank/provider-record review moved refund to `verified` and invoice to `refunded`. Subscription remained active. No funds were moved or independently observed. |
| 9 | Subscription activation and renewal | **PASS** | Synthetic trial-to-active activation; monthly/yearly renewal, expired term and double-extension cases passed in automated tests. Existing merchant backfill was exercised on disposable MySQL. |
| 10 | Tenant isolation and receipt authorization | **PASS** in automated tests | Cross-merchant invoice/PDF/receipt requests and non-admin approval are denied in `ManualBillingTest`; MySQL billing and payment-environment isolation tests passed. No hosted browser session was exercised. |
| 11 | Authorized Paytm/PhonePe sandbox integrations | **BLOCKED** | Mocked verifier/checkout tests passed, including signature, forged callback and amount mismatch behavior. No approved provider sandbox merchant accounts, credentials, provider callbacks or staging URL were supplied; provider-hosted transaction and settlement were not tested. Internal simulation is not a provider sandbox transaction. |
| 12 | Webhook signature, retry, idempotency | **PASS** in automated tests; **NOT TESTED** at external receiver | Full SQLite and focused MySQL webhook suites passed. They cover replay-safe headers, sandbox/live secret separation, retry preserving event ID/payload and idempotent dispatch. No externally hosted merchant receiver or sustained delivery was exercised. |
| 13 | Queue workers and scheduler | **PASS** for command execution; **NOT TESTED** for supervision | `schedule:list` showed webhook dispatch/order checks every minute and daily offload/prune/overdue jobs. `schedule:run`, `webhooks:dispatch`, `orders:check-pending`, `billing:mark-overdue`, empty `queue:work --stop-when-empty` and `queue:failed` exited successfully against disposable DB. Advancing synthetic time marked one unpaid invoice overdue. No persistent worker, cron heartbeat, job alert or outage recovery was observed. |
| 14 | Logging, monitoring and recovery | **PASS** for local log/DB restore; **NOT TESTED** for operational monitoring | Synthetic log probe reached local file; failed-job table was empty; database restore worked. Centralized alerts, mail delivery, TLS, secure cookies, restricted deployment user, private receipt restore, RPO/RTO and on-call process require a real staging host. |

## Automated test evidence

- PHP 8.2.29, isolated SQLite (`CACHE_LIMITER=array`): **636 tests, 3635 assertions, 21 skipped, 0 failures**. The 21 skips are MySQL/`pcntl`-specific cases; they are not all covered by the focused MySQL run.
- Disposable MySQL 9.4.0: **77 tests, 485 assertions, 0 failures** across manual billing, webhook signatures/outbox and provider-environment isolation; separate concurrent approval process: **1 test, 6 assertions, 0 failures**. Together these are 78 tests and 491 assertions, run in separate PHPUnit processes.
- An initial combined MySQL process had **1 test failure**: `PaymentEnvironmentIsolationTest` expected one admin audit row but saw a row retained by the earlier deliberately non-transactional concurrency fixture. Running that class independently passed **20 tests, 148 assertions**. This is test-order contamination, not evidence of a production payment defect; keep concurrency tests in a separate process/database in CI.
- Paytm/PhonePe test responses were mocked. No authorized provider network test or settlement assertion was made.

## Unresolved staging gates

1. **STG-01 (BLOCKED):** Provide a dedicated staging URL and approved Paytm/PhonePe sandbox merchant accounts through a secure access path. Perform provider-hosted checkout, callback/status and account-ownership reconciliation without real customer payments.
2. **STG-02 (BLOCKED):** Run on a staging host with supervised queue worker, scheduler heartbeat, HTTPS/session settings, mail delivery, centralized alerts and a controlled merchant webhook receiver.
3. **STG-03 (NOT TESTED):** Restore private receipt files and encryption keys into an isolated host; rehearse application recovery and confirm RPO/RTO and access restrictions.
4. **STG-04 (NOT TESTED):** Have qualified reviewers validate invoice, GST, refund, privacy and provider-contract obligations before any commercial claim.

No staging-blocking application defect was confirmed in the local rehearsal, so no application source was changed in Phase 3.2. Existing uncommitted work was preserved. No deployment, commit or push occurred.

## Verdict

**STAGING VERIFICATION FAILED** — the requested *complete* verification cannot pass until STG-01 and STG-02 are exercised on an actual authorized staging environment. Local disposable-database and automated checks passed; commercial production readiness is not asserted.
