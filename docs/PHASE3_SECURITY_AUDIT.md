# Phase 3 security audit

Audit date: 2026-11-21. Scope: current Phase 0–2 worktree, read-only source review and isolated automated tests. Findings describe this revision, including uncommitted work. No production configuration, credentials, provider account, or deployed environment was inspected.

## Findings

| ID | Severity | Status | Component | Evidence and impact | Recommended action |
| --- | --- | --- | --- | --- | --- |
| SEC-01 | High | Verified source gap | `app/Services/Billing/PaymentVerificationService.php:17-50`, `app/Http/Controllers/Admin/BillingAdminController.php` | Admin-entered bank reference and amount are compared to merchant submission and invoice, but the application has no independent bank record feed or evidence attachment. A mistaken or dishonest admin can attest to a nonexistent transfer and activate access. Reproduce safely by approving a pending test payment using the same reference and exact amount without any bank integration. | Require recorded bank-statement evidence and independent reconciliation before approval; use separate reviewer for material amounts. Keep approval manual until independently verified. |
| SEC-02 | Medium | Verified source gap | `app/Models/InvoiceItem.php:9-12` | Issued items reject Eloquent update/delete, but no `creating` guard exists. Application code with model access can append an item after issue, making item totals disagree with immutable invoice totals. No exposed merchant route was found. | Enforce issued-item immutability for create as well, and reconcile item sum to invoice total. |
| SEC-03 | Medium | Verified source gap | `app/Http/Controllers/Admin/AdminController.php:104-131` | Access expiry, subscription, event, and audit writes are outside one database transaction. A later failure can leave a partially updated entitlement or missing audit record. | Lock merchant/subscription and make the complete change and audit atomic. |
| SEC-04 | Medium | Verified source/operational risk | `.env.example:66`, `config/mail.php:17`, `app/Services/Billing/PaymentVerificationService.php:49` | Default mail driver is `log`; billing approval creates an in-app notification only. Password recovery and billing decisions have no verified delivery channel in a fresh production setup. | Configure real mail transport, monitor delivery failures, and verify recovery and billing messages in staging. |
| SEC-05 | Medium | Verified source/retention gap | `app/Services/OrderService.php:396`, `app/Models/Order.php:52`, `database/migrations/2026_09_25_000002_create_orders_table.php:26` | Provider response is stored as JSON on orders; no field-level encryption or specific retention rule was found. Payload contents vary by provider, so exposure of personal data is a risk rather than a confirmed secret leak. | Minimize and redact provider payloads, define retention, restrict DB access, and encrypt sensitive fields where needed. |
| SEC-06 | Low | Verified configuration dependency | `config/session.php:50`, `.env.example:46` | Session encryption falls back to false if the production template is not applied. | Verify effective `SESSION_ENCRYPT=true`, secure cookies, HTTPS, and proxy settings after deployment. |

## Controls examined

- Authentication and tenant isolation: billing invoice, PDF, payment cancellation, and receipt routes check `merchant_user_id` (`BillingController.php:29-58`); admin billing routes are inside `auth`, `admin`, and recent password confirmation (`routes/web.php:207-218`). Cross-merchant and non-admin tests passed. No practical IDOR was confirmed in these paths.
- API keys: `AuthenticateApiKey.php:41-46` selects live/sandbox keys and uses `hash_equals`; rate limits are applied per key/IP. Stored API keys are readable to the application, so database confidentiality and rotation are operational requirements. Invalid-key and isolation coverage passed in the full suite.
- CSRF, XSS, SQL injection: web routes use Laravel web middleware; reviewed billing/admin paths use request validation, Eloquent/query builder and escaped Blade output. No practical injection path was confirmed. This is source/test coverage, not a penetration-test guarantee.
- Uploads: billing receipts require `pdf/jpg/jpeg/png`, maximum 5 MB (`BillingController.php:42`), are stored on private local disk (`config/filesystems.php:33-35`), and download checks merchant ownership. MIME validation and private storage do not replace file scanning or storage retention.
- Webhooks: outbound HMAC signatures and replay contract, URL validation, private-IP and redirect blocking are covered by `WebhookReplayProtectionTest` and `WebhookSsrfTest`. Receiver-side event deduplication remains the merchant receiver's responsibility. Manual SaaS billing has no incoming provider webhook.
- Errors/logs: production template sets `APP_DEBUG=false`, `LOG_LEVEL=error`; actual deployed values and logging sink were not inspected. Existing webhook tests cover omission of HTTP response bodies from logs.

## Test limits

Full isolated SQLite run: 629 tests, 3600 assertions, 21 skipped, zero failures. Disposable MySQL run: 14 tests, 76 assertions, zero failures. These do not establish deployed secret handling, independent bank confirmation, real mail delivery, or third-party provider authorization.
