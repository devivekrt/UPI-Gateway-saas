# SaaS database design (proposal only)

No migration was created or executed in Phase 0. Use bigint foreign keys matching `users.id`, integer minor currency units, `INR` currency code, UTC timestamps, and unique provider/idempotency references. Retain `orders.user_id` and `payment_accounts.user_id` as current tenant owner keys. Billing tables use `merchant_user_id -> users.id`; subscription payment records never point to customer orders.

| Table | Essential columns and relationships | Constraints / purpose |
|---|---|---|
| `plans` | id, code, name, status, description, sort_order | unique code; one Full Access plan can have two prices |
| `plan_prices` | id, plan_id, interval(month/year), amount_minor, currency, effective_from/to, provider_price_ref | immutable price versions; unique plan/interval/effective_from |
| `plan_entitlements` | id, plan_id, feature_key, value_type, value_json | unique plan/feature; explicit unlimited value |
| `subscriptions` | id, merchant_user_id, plan_id, plan_price_id, status, starts_at, trial_ends_at, current_period_start/end, grace_ends_at, cancel_at_period_end, canceled_at, provider_subscription_ref, version | indexed merchant/status; one current subscription enforced in service plus DB strategy for MySQL |
| `subscription_events` | id, subscription_id, merchant_user_id, type, old/new status, actor_user_id nullable, source_ref, metadata_json, occurred_at | append only transition/audit trail; unique source_ref where supplied |
| `invoices` | id, merchant_user_id, subscription_id, number, status, currency, subtotal_minor, discount_minor, tax_minor, total_minor, due_at, issued_at, paid_at, billing_snapshot_json | unique number and provider invoice ref; immutable issued amounts |
| `invoice_items` | id, invoice_id, plan_price_id nullable, description, quantity, unit_amount_minor, tax_minor, total_minor, service_from/to | invoice snapshot; no recalculation from mutable plan |
| `billing_payments` | id, merchant_user_id, invoice_id, provider, provider_payment_ref, amount_minor, currency, status, verified_at, raw_ref | unique provider/ref; separately verified subscription money |
| `billing_webhook_events` | id, provider, provider_event_id, signature_status, payload_hash, received_at, processed_at, status, error_code | unique provider/event; replay and reconciliation ledger |
| `usage_counters` | id, merchant_user_id, feature_key, period_start/end, used, reserved, version | unique merchant/feature/period; atomic quota checks |
| `usage_events` | id, merchant_user_id, feature_key, quantity, source_type/id, occurred_at | unique source/feature; reversible audit record |
| `coupons` | id, code, discount_type, value, starts/ends_at, max_redemptions, per_merchant_limit, active | unique code; amount/currency rules |
| `coupon_redemptions` | id, coupon_id, merchant_user_id, invoice_id, discount_minor, redeemed_at | unique coupon/invoice, transactional limit handling |
| `merchant_notifications` | id, merchant_user_id, type, channel, payload_json, read_at, sent_at, status | tenant scoped; avoid secret payloads |
| `support_tickets` | id, merchant_user_id, subject, status, priority, assigned_admin_id nullable, created/closed_at | tenant scoped; messages can be a later child table |

## Relationships and migration order

1. Create catalogue tables (`plans`, `plan_prices`, `plan_entitlements`) and seed only after deployment review; do not delete `config/saas.php` yet.
2. Create `subscriptions` and `subscription_events`, then backfill merchants from `approval_status` and `subscription_ends_at` with a reviewed rule. Null legacy expiry must be mapped explicitly; never infer paid status. Preserve admin accounts separately.
3. Create invoices and invoice items, then billing payments and inbound billing webhook events. Keep provider payment identifiers unique and store verified amounts as minor units.
4. Create usage counters/events with transactionally enforced quota updates.
5. Create coupons/redemptions and notification/support tables.
6. Switch entitlement reads behind a feature flag after parity checks; only later deprecate legacy `users.subscription_ends_at`.

Historical invoices and subscription events should be append only. Restrict foreign key deletes to preserve financial records: prefer `restrictOnDelete` for merchant, subscription, and invoice parents. Add indexes on all tenant foreign keys and time range lookups. Add retention, encryption, and access rules for billing webhook payloads and customer PII before deploying.
