# Billing schema and data rules

Base SaaS/billing migrations: `2026_11_21_000001`, `2026_11_22_000001`, `2026_11_23_000001`. Phase 3.1 forward migration: `2026_11_24_000001_harden_manual_billing_records.php`. Existing invoices and credit notes retain historical values; the new migration does not fabricate seller data or mark old refunds verified.

| Table | Data and constraints |
| --- | --- |
| `billing_settings` | One seller configuration: legal name, address, contact email/phone, payment instructions, optional GSTIN, tax mode and basis points. Required fields are checked at paid invoice issuance. |
| `invoices` / `invoice_items` | Merchant/plan/price foreign keys; unique invoice number; integer paise totals, tax breakdown, seller/buyer JSON snapshots, issue/due/paid times. New seller snapshot contains contact, payment instructions and applicable tax rates. Issued core fields are model immutable; existing item model still guards update/delete. |
| `billing_payments` | Merchant reference, globally unique active/verified references, private receipt path, verified amount/date/admin and status. |
| `billing_payment_verifications` | Admin decision and reason; approved row additionally records bank-statement source, record locator, receiving account, exact amount/reference/date, checklist JSON and `verified_at`. Rejections retain their reason. |
| `billing_payment_attempts` / `billing_reconciliation_records` | Append-style action and reconciliation notes with actor. |
| `credit_notes` | Unique number and proposed external refund reference, invoice/merchant/admin FKs, paise amount and issue date. Separate `refund_status` defaults to `unverified`; verified refund adds date, bank/provider source, locator, reviewer, reason and timestamp. Existing records migrate as unverified. |
| `merchant_notifications` | Merchant-scoped approval/rejection notices. |

The financial foreign keys use `restrictOnDelete`; the SaaS `plan_entitlements` relationship alone uses `cascadeOnDelete` for plan configuration. Invoice and subscription references restrict removal of plans with history. Phase 1/2 migration `down()` methods check for commercial rows before dropping tables; Phase 3.1 `down()` refuses to remove fields while invoices or verification/credit records exist. Rollback guards do not replace a tested backup. Use forward corrective migrations for financial schema changes.

Invoice numbers derive from inserted IDs. `active_reference` and `verified_reference` are unique. The payment approval transaction locks merchant, invoice and payment; repeat approval does not extend twice. Credit verification locks invoice and credit note; repeat verification is idempotent. The database stores admin-entered evidence metadata, **not** a bank-confirmed transaction feed. This schema does not establish GST-compliant invoices, automatic refunds or payment-provider authorization.
