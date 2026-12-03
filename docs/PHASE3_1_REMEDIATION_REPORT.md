# Phase 3.1 commercial blocker remediation

Date: 2026-11-21. Scope: four Phase 3 high-priority findings. No production data, external billing provider, autopay, deployment, commit or push was involved.

| Finding | Implementation | Verification | Remaining risk |
| --- | --- | --- | --- |
| PAY-01 seller details | Paid invoice issuance now requires legal name, address, contact email and payment instructions; applicable GSTIN required for taxable mode. Seller contact, bank instructions and tax rates are frozen in invoice JSON. Merchant view and multi-page PDF use snapshots. | Missing-details, snapshot-change, long-instruction PDF content and download tests. | Tax treatment and statutory PDF format need professional review; historical invoices retain their original content. |
| SEC-01 / PAY-02 independent payment evidence | Approval requires statement source, row locator, receiving account, amount/reference/date checks, complete checklist, reason and reviewer. All persisted in the approval transaction; duplicate/concurrent approvals stay idempotent. | Incomplete evidence, amount/reference mismatch, duplicate reference and MySQL concurrent-admin tests. | Manual admin attestation cannot prove the statement is genuine. Independent operational review and reconciliation remain essential. |
| PAY-03 refunds | Credit note starts with `unverified` refund state and does not mark invoice refunded. Separate bank/provider record verification requires matching exact reference/amount, date, locator, checklist and reason; records reviewer/time. | Incomplete/mismatched evidence, verified transition and idempotency tests. | No funds move; provider/bank confirmation is human-entered, and subscription access is handled separately. Credit-note tax compliance is unreviewed. |
| DB-02 rollback | Phase 1/2 `down()` guards reject populated commercial tables. Phase 3.1 is a forward migration, and its rollback guards populated invoice/verification/credit tables. Backup and forward recovery procedure documented. | SQLite/MySQL guard tests; actual disposable MySQL `migrate:rollback --step=1` refused while invoice existed and preserved invoice and migration row. | Backup/restore drill and operational access controls still need staging verification. |

## Test evidence

- Full SQLite suite on PHP 8.2.29, with `CACHE_LIMITER=array`: **636 tests, 3635 assertions, 21 skipped, 0 failures**. The skipped tests require MySQL/pcntl and were not all rerun here. A generated long-instruction invoice was parsed with `pypdf` (two pages; expected seller, contact, instructions and total extracted).
- Disposable MySQL 9.4.0 focused run: **19 tests, 106 assertions, 0 skipped, 0 failures** (18 manual billing cases and one concurrent approval case). Actual rollback command returned the expected error; invoice count remained 1 and the latest migration record remained present.
- A first unisolated full-suite attempt hit persisted file-rate-limit state and yielded unrelated 429 responses. Isolating limiter state produced the clean run above. These results do not prove live provider settlement, actual bank transfers, mail delivery, legal/tax compliance or full MySQL-suite behavior.

## Verdict

**READY FOR STAGING RE-VERIFICATION.** Commercial review remains gated on real bank/refund reconciliation procedures, invoice/tax review, backup restore drill, provider authorization and staged end-to-end testing. No commercial production readiness claim is made.
