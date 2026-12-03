# Staging deployment and verification checklist

Use a dedicated nonproduction host and database. Record owner, date, evidence link and **PASS / FAIL / NOT TESTED / BLOCKED** for each item. Never paste credentials or customer information into reports. Stop on a failed data-integrity check.

## Access and configuration

- [ ] Confirm staging domain, TLS certificate, expected Laravel/PHP version, document root and private storage permissions.
- [ ] Set `APP_ENV=production` for production-like staging, `APP_DEBUG=false`, a staging-only `APP_KEY`, HTTPS `APP_URL`, trusted proxies, secure/encrypted database sessions and non-root least-privilege MySQL credentials. Inspect effective config after `config:cache` without printing secrets.
- [ ] Keep staging provider keys, webhook signing secrets and merchant test accounts separate from production. Use only approved Paytm/PhonePe sandbox credentials and test transactions.
- [ ] Configure a real staging mail sink, database/Redis cache limiter shared across nodes, database/Redis queue and error/failed-job alerts.

## Install, compatibility and recovery

- [ ] Back up staging DB and private files; record migration batch and verify backup readability before upgrades. For a fresh install, run `php artisan migrate --force` and `php artisan migrate:status` on the staging DB only.
- [ ] Preview `php artisan saas:backfill-legacy`; review merchant eligibility and approval/expiry policy. Apply with a real admin identity and documented reason, then repeat to prove idempotency. Verify new signups remain pending until admin approval/trial.
- [ ] Restore a **staging** `mysqldump --single-transaction` backup into a separate disposable MySQL database. Compare row counts/content, columns, indexes, foreign keys, migration status and application reads. Restore private receipts and staging encryption key in an isolated host; verify one authorized download. Do not use production dumps in an unsecured environment.
- [ ] Keep rollback guards intact. If an upgrade fails after financial records exist, stop writes and use reviewed forward repair or tested restore; never run `migrate:fresh`, `db:wipe` or forced table drops on production.

## Billing and merchant access

- [ ] Enter genuine staging seller name/address/contact and clear test-only payment instructions. Review tax mode and optional GSTIN with an adviser; never invent business/tax identifiers. Verify missing details block paid invoice issue.
- [ ] Issue monthly and yearly invoices. Verify paise arithmetic, tax snapshot, immutable seller/contact/instructions, PDF text/pages/download and tenant authorization after settings or plan label change.
- [ ] Submit synthetic payment reference/receipt. Confirm no subscription activation. Reject missing checklist, wrong amount/reference, wrong receiving account, duplicate reference and non-admin approval. Review against an independently obtained **test** bank record if one exists; otherwise mark real-bank verification BLOCKED.
- [ ] Approve with recorded bank statement locator, masked receiving account, date, amount, reference, reviewer and reason. Verify invoice paid and exactly one term extension, including two concurrent approvals on MySQL.
- [ ] Issue credit note; confirm refund remains unverified and no funds move. Verify exact matching test refund record in a separate step; confirm audit fields and invoice/subscription behavior. Never claim an actual refund from an admin-entered reference alone.
- [ ] Test legacy, trial, active, grace, expired and suspended merchant access; quotas and account limits; invoice/receipt cross-merchant denial and admin password confirmation.

## Gateway, webhooks and operations

- [ ] With provider-authorized sandbox accounts, test Paytm PG and PhonePe PG hosted checkout, signed callback/status, amount/currency/reference mismatch, retries and account ownership. Record test IDs only. Internal sandbox simulation and mocks are separate evidence.
- [ ] Send a signed test webhook to a controlled staging receiver. Verify timestamp window, environment-specific secret, event-ID deduplication and out-of-order/retry behavior. Inspect outbox failures without exposing payload secrets.
- [ ] Run one scheduler per minute and a supervised queue worker. Check `php artisan schedule:list`, `schedule:run`, `webhooks:dispatch`, `queue:failed`, overdue marking, worker restart and alert delivery. Verify sustained heartbeat and recovery after a short controlled outage.
- [ ] Confirm structured error logs, centralized monitoring, mail recovery flow, backup alerts, database/storage capacity, restore time and on-call procedure. Review privacy, retention, terms, refunds, provider permissions and tax documents with qualified owners before commercial review.

Phase 3.2 local rehearsal results and remaining blockers are in [PHASE3_2_STAGING_REPORT.md](PHASE3_2_STAGING_REPORT.md). A complete staging verdict requires real host/provider evidence, not only automated test passes.
