# SaaS architecture (Phase 0, 2026-11-21)

## Scope and business boundary

This is a modular Laravel monolith. Each merchant owns its payment provider account and receives customer settlement directly. The platform bills merchants separately for software access. No platform pooled settlement, split settlement, or custody ledger is proposed. Provider contracts and Indian legal/tax treatment require specialist confirmation before launch.

The inspected checkout and order flow stays intact: `OrderService`, provider verifiers, `CheckoutController`, `WebhookOutboxService`, and `SendWebhook`. The existing `orders.user_id` and `payment_accounts.user_id` remain the tenant boundary. A later `organizations`/`organization_memberships` layer can map an owner user to a team; retain `user_id` as immutable payment owner until all APIs, jobs, and reports accept an explicit organization context.

## Current state

| Area | Status | Evidence |
|---|---|---|
| Framework | Implemented | `composer.json`: Laravel `^12.0`, PHP `^8.2`; deployment may use PHP 8.4, runtime not verified |
| Self signup and manual approval | Implemented | `AuthController::register`, `AdminController::approveMerchant/rejectMerchant`, `users.approval_status` |
| One Full Access label and expiry gate | Partially implemented | `config/saas.php`, `MerchantEntitlements`, `users.subscription_ends_at` |
| Merchant billing, invoices, subscription payments | Not implemented | No billing routes, models, or migrations |
| Order and payment account tenant scoping | Implemented at inspected entry points | `OrderController::authorizeOwnerOnly`, `PaymentAccountController::authorizeOwner`, `OrderService::resolveAccount` |
| Production workers/scheduler | Requires runtime verification | `routes/console.php`, `docs/VPS.md`, `docs/CPANEL.md` |
| Provider production permissions and settlement contracts | Requires provider/legal confirmation | `PaytmPgVerifier`, `PhonePePgVerifier`, `PaytmBusinessVerifier` |

## Module boundaries

| Module | Responsibility | Existing entry point / proposed owner |
|---|---|---|
| Merchant Management | Registration, approval, owner identity, credential lifecycle | `AuthController`, `AdminController`, `User`; later Merchant service |
| Subscription and Billing | Catalogue, checkout, immutable invoices, payment reconciliation, renewal, cancellation | New service and tables; never use customer `orders` as subscription payments |
| Entitlements and Usage | Authoritative access decision, quotas, atomic reservations/counters | Replace `MerchantEntitlements` internals incrementally |
| Payment Processing | Customer orders, status transitions, UTR review, settlement to merchant | Preserve `OrderService` and `Order` |
| Provider Integrations | Paytm PG, PhonePe PG, Paytm Business, manual verifier | Preserve `app/Services/Verifiers/*` |
| Webhook Delivery | Merchant event snapshot, signature, retry, audit | Preserve `WebhookOutboxService`, `WebhookOutboxDispatcher`, `SendWebhook` |
| Analytics | Merchant scoped reporting and aggregates | `DashboardController`, new read models as needed |
| Notifications | Merchant billing and operational notices | New notifications/outbox; mail transport must be configured |
| Support | Tickets and admin responses | New tenant scoped module |
| Admin Operations | Approval, billing override, audit trail | `AdminController`, `AdminAuditLog`; add explicit billing audit actions |

Use MySQL as primary relational store, Redis for shared cache/locks/rate limits and queues where operationally available, supervised queue workers, and one Laravel Scheduler runner. Current database queue/cache settings can support a small deployment if locking and worker health are proven. Run billing reconciliation independently from payment order verification; make webhook processing idempotent.

## Access decision

Define a single authoritative `canUseLivePayments(merchant, now)` decision: active merchant, approved, and an active/trial/grace subscription with the required entitlement. Evaluate it inside the same transaction as order creation, with a merchant/subscription lock. Sandbox permission should be an explicit product decision. A canceled or expired subscription must not silently become unlimited because a nullable legacy field is unset. Existing `subscription_ends_at` needs a documented compatibility mapping during rollout, not an immediate deletion.

## Required operational checks

Verify actual MySQL schema/version, Redis availability, queue worker supervision, scheduler heartbeat, mail delivery, TLS/proxy headers, backup restoration, provider production accounts, and direct merchant settlement in a staging environment. Source inspection cannot establish those facts.
