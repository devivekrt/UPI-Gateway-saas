# Phase 3 production readiness decision

Audit date: 2026-11-21. **Verdict: READY FOR STAGING**, with commercial production blocked. This covers the current uncommitted Phase 0–2 worktree only. No deployment, production migration, live payment or real bank reconciliation was performed.

## Decision basis

Isolated SQLite suite: **629 tests, 3600 assertions, 21 skipped, 0 failures**. Disposable MySQL 9.4.0: **14 tests, 76 assertions, 0 failures**. MySQL covered billing workflow, concurrent admin approval, concurrent invoice requests and quota=1 orders. Twenty-one SQLite skips included MySQL/pcntl-specific tests; the MySQL follow-up was focused, not a complete MySQL suite. Existing provider behavior was tested through mocks/source inspection, not live accounts.

## Commercial production blockers, in priority order

| Priority | IDs | Required resolution |
| --- | --- | --- |
| 1 | PAY-01 | Require complete seller identity, bank instructions and accountant-reviewed tax configuration before issuing paid invoices. Review invoice and credit-note format, buyer tax details, place of supply and GST treatment professionally; no legal/tax compliance claim is made. |
| 2 | SEC-01, PAY-02, PAY-03 | Establish independent bank statement reconciliation, approval evidence and refund verification. Decide whether a refunded invoice changes subscription access. |
| 3 | DB-02 | Prepare backups, restore drill and forward recovery plan. Prevent destructive Phase 1/2 rollback after business records exist. |
| 4 | SEC-04, PAY-05 | Configure real mail, verify account recovery and billing notice delivery, monitor queue and scheduler. |
| 5 | DB-01, SEC-03, PAY-04 | Fix month-boundary quota accounting, make manual admin access edits atomic, and enforce immutable issued invoice items. |
| 6 | SEC-05, DB-04 | Define provider payload, receipt, billing and notification retention; validate privacy policy, terms, cancellation/refund policy, support and incident procedures. |

## Staging gate

- Deploy with `APP_ENV=production`, `APP_DEBUG=false`, generated `APP_KEY`, HTTPS `APP_URL`, trusted proxy list, `SESSION_SECURE_COOKIE=true`, `SESSION_ENCRYPT=true`, secure database user, private writable storage and nonpublic `.env`. Check effective values after config cache. The template uses root/blank database placeholders and `MAIL_MAILER=log`; replace them.
- Run migrations only on backed-up staging data. Test signup approval, trial expiry, grace/expired/suspended access, grandfathered merchant backfill, monthly/yearly purchase, late/duplicate UTR, receipt isolation, credit note and support recovery. Avoid publishing zero-priced seeded offers.
- Run queue worker and one scheduler on a monitored host; inspect webhook retries and failed jobs, DB/cache health, SSL certificate, logs, error monitoring, backup restore, permissions and storage capacity. Observe actual notification delivery.
- Use provider-owned authorized sandbox accounts to verify Paytm PG, PhonePe PG and Paytm Business response contracts and account ownership. Confirm commercial authorization separately with the providers; no such authorization was evidenced in this audit.
- Review terms, privacy, refund/cancellation, retention, merchant support, GST and payment-provider obligations with qualified owners/advisers before taking commercial payments.

## Scope limits

No production secrets were read or reported. No live provider, bank, email or tax authority confirmation occurred. Passing automated tests and staging suitability do not establish commercial, legal, RBI, NPCI or GST compliance. Phase 4 was not started.
