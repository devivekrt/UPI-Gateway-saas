# Billing operations and recovery

## Before taking payment

Set a real positive plan price, complete seller identity/address/contact and platform bank payment instructions. Review tax mode/rates, invoice format, GST treatment and credit-note treatment with a qualified adviser; the software does not establish tax or regulatory compliance. Do not advertise the seeded ₹0 prices. Verify the downloadable invoice PDF and merchant payment page in staging.

## Payment verification checklist

For each merchant report, open the **platform receiving bank statement independently**. Record a bank statement row/transaction locator, receiving account identifier (masked where possible), credited reference, exact INR amount, transaction date, reviewer, verification timestamp and decision reason. Check each item against the invoice and the platform account before ticking the admin checklist. A merchant UTR or receipt is never independent bank evidence. Reject an unmatched or incomplete report. The admin's attestation can still be false; use supervisory review and periodic reconciliation for material payments. No bank feed is integrated.

## Refund verification checklist

First issue the credit note as an accounting record; its refund remains `unverified`. Do not infer that money moved from a credit note or an entered refund reference. Separately inspect the bank/provider refund record, match its reference and exact amount to the credit note, check the date, record a durable locator and reason, then use **Record verified refund**. The application does not execute refunds. The original paid subscription remains until a separate audited subscription decision. Review the ratio of credits to verified refunds daily.

## Reconciliation and monitoring

**Admin → Billing** shows billed, verified, pending, overdue and rejected figures. Record matched/unmatched/needs-review notes. The scheduler runs `billing:mark-overdue` hourly. After the due time, an unpaid manual UPI invoice releases its reservation and stops accepting new payments and UTRs. A submitted UTR stays under review and reserves the amount until a decision. If a merchant paid before the deadline and missed the reporting window, reconcile the bank record before requesting another payment. Review pending reports and reconciliation exceptions daily. Keep actual bank/provider evidence in controlled external storage keyed by the recorded locator. Configure mail delivery, queue worker, scheduler, error monitoring, receipt retention and private storage access logs before commercial use.

## Renewal reminders

The merchant dashboard shows a Billing link during the final seven days of a trial, paid term or grace period. The hourly `billing:send-renewal-reminders` command emails the merchant once in the seven-day window and once in the final 24 hours. It follows the current expiry date, skips inactive merchants and retries failed deliveries while the reminder is relevant. Configure a delivering mail transport and an HTTPS `APP_URL` on the host. The local `log` and `array` transports leave reminder deliveries pending.

## Backup and recovery

Before every migration, take a consistent MySQL backup of schema and data, record migration batch/version and verify the backup can be restored to an isolated database. Keep private receipt files and encryption keys in the recovery plan. Rehearse restore and compare counts/checksums for invoices, payments, verifications, subscription events and credit notes. Phase 1/2/3.1 rollback guards intentionally refuse to drop populated commercial tables; do not bypass them or disable foreign keys. For a failed deploy, stop writes, preserve evidence, restore the tested backup to an isolated environment, then use a reviewed **forward corrective migration** or controlled restore. Never run `migrate:fresh`, `db:wipe` or ad hoc table drops against production.

Admin billing routes require admin role and recent password confirmation. Receipts remain on private storage, with authorized downloads and audit entries. MySQL concurrency and rollback tests must run against a disposable database before release. Provider payment integrations remain separate from SaaS manual billing; no external billing provider or automatic renewal is implemented.
