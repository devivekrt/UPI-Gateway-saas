# Phase 3 payment and billing regression audit

Audit date: 2026-11-21. The payment engine was reviewed and tested without changing it. Provider credentials and live network calls were unavailable; provider behavior remains unverified outside mocks and source inspection.

## Gateway regression matrix

| Area | Result | Evidence and limit |
| --- | --- | --- |
| Paytm PG and PhonePe PG | Automated suite passed; live behavior unverified | Provider verifier and order tests ran in SQLite suite. Amount, order ID, currency, reference and evidence age checks are present in verifiers. No production provider call was made. |
| Paytm Business status | Automated suite passed; provider dependency remains | Status lookup depends on provider endpoint/account configuration and response format. Confirm with an authorized merchant account in staging. |
| Manual UTR | Automated suite passed; human confirmation required | `OrderService::approveCustomerUtr()` is a manual verification path. UTR entry alone does not prove settlement. |
| Order creation, rotation and daily limits | Automated suite passed | Existing order/account tests and MySQL monthly quota race test passed. No destructive load test performed. |
| Sandbox/live separation | Automated suite passed | Environment-specific keys and test coverage. Validate real provider credentials and callbacks separately. |
| Webhook outbox/delivery | Automated suite passed with SQLite skips | Signature, replay, SSRF and retry tests passed where supported. Queue/scheduler uptime and merchant receiver behavior were not observed. |
| Merchant API compatibility | No source-level breaking change confirmed | Existing API suite passed. External client contract tests and live integrations were not run. |

## Billing findings

| ID | Severity | Status | Component | Evidence and impact | Recommended action |
| --- | --- | --- | --- | --- | --- |
| PAY-01 | High | Verified | `app/Services/Billing/InvoiceService.php:23-43`, `database/migrations/2026_11_23_000001_create_manual_billing_tables.php:11-18` | A positive plan price is enough to issue an invoice; seller legal name/address and payment instructions may remain null. Merchant can receive an unpayable/incomplete invoice. | Gate invoice issuance on complete, reviewed billing settings and tax configuration. |
| PAY-02 | High | Verified design/control gap | `app/Services/Billing/PaymentVerificationService.php:17-50` | Matching an admin-entered reference and amount to a merchant claim is not independent bank confirmation; approval activates the subscription. | Record independent bank evidence and use a second reviewer where appropriate. |
| PAY-03 | High | Verified operational/accounting gap | `app/Services/Billing/CreditNoteService.php:11-25`, `database/migrations/2026_11_23_000001_create_manual_billing_tables.php:63-68` | Credit note uses an admin-entered external refund reference; no external refund confirmation is performed. Full credit marks invoice refunded but does not reverse subscription. | Define refund and access policy, verify actual refund, and reconcile credit notes with ledger/tax treatment. |
| PAY-04 | Medium | Verified | `app/Models/InvoiceItem.php:9-12` | Item creation after issue is not blocked by model guard; invoice and item totals may diverge through internal code. | Block create and verify totals transactionally. |
| PAY-05 | Medium | Verified operational gap | `app/Services/Billing/PaymentVerificationService.php:49`, `app/Http/Controllers/BillingController.php:20` | Approval/rejection notification is a DB row; dashboard shows only newest ten, with no delivery or acknowledgement guarantee. | Add reliable delivery, monitoring and a complete merchant notification history. |

## Manual billing flow verification

The 11 `ManualBillingTest` cases passed on SQLite and again on MySQL. They covered monthly/yearly paise and tax snapshots, issued invoice field immutability, merchant ownership of PDF/receipts, duplicate reference rejection, rejected payments, exact amount/reference checks, credit cap, and that submission alone does not activate access. MySQL also passed `MySqlBillingConcurrencyTest` (two concurrent admin approvals extend only once) and temporary isolated tests for concurrent same-price invoice requests (one invoice) and concurrent quota=1 live orders (one order, one rejection, counter=1). The temporary tests were removed afterward. No bank statement, real refund, PDF statutory review or provider live settlement was tested.
