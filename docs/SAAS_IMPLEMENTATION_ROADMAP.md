# SaaS implementation roadmap

This is a proposed sequence. Phase 0 is documentation only; no application code is authorized by this document.

| Phase | Dependencies | Acceptance criteria | Required tests |
|---|---|---|---|
| 0 — audit | Source access; provider documentation review | Four audit documents, evidence based findings, preserved flow map | No tests claimed; read only review and document validation |
| 1 — subscription catalogue and entitlements | Approved schema/backfill policy, merchant ownership rules | One Full Access plan with monthly/yearly immutable prices; approved trial; atomic active/grace/expired decisions; admin overrides audited; legacy merchants mapped explicitly | Migration/backfill tests, state machine matrix, expiry boundary, concurrent order/expiry, tenant isolation, admin authorization |
| 2 — billing and renewal | Selected subscription billing provider, contract/legal/tax review, verified webhook contract | Separate SaaS checkout; signed replay safe webhook ingestion; invoices and payment reconciliation; failed payment grace and renewal; cancellation; optional coupons | Forged/replayed/out of order webhooks, duplicate payments, amount/currency mismatch, invoice arithmetic, grace expiry, renewal concurrency |
| 3 — merchant dashboard | Phase 1/2 read model and permissions | Subscription status, prices, invoices, payment history, cancellation, notifications; no other merchant data | Cross merchant IDOR matrix, invoice download permissions, accessibility and browser flows |
| 4 — developer platform | Stable API contract and webhook delivery | Versioned docs, API key management, sandbox tools, webhook retries/diagnostics, optional Laravel SDK as separate package | Contract tests, signature vectors, key rotation, sandbox/live isolation, webhook retry ordering |
| 5 — production readiness | Staging with MySQL/Redis/workers/provider accounts | Observability, backups/restore, queue and scheduler health, security review, load limits, incident playbooks | Staging end to end provider tests, failure injection, restore drill, load and race tests |

## Phase 1 implementation plan

1. Agree legacy merchant policy: which currently approved merchants receive a trial, grandfathered access, or explicit admin assigned subscription. Record this before backfill.
2. Add catalogue and subscription migrations in dependency order from `SAAS_DATABASE_DESIGN.md`; preserve current owner IDs and existing payment tables.
3. Add an explicit transition service with allowed states (`pending`, `trialing`, `active`, `past_due`, `grace`, `canceled`, `expired`) and immutable events. Use database transactions and version/row locks.
4. Add a central entitlement query/service, including explicit sandbox policy and quota reservation semantics. Replace only the call sites after parity tests; preserve provider verifiers and webhook flow.
5. Add admin subscription controls with password confirmation and `AdminAuditLog`; add read only merchant subscription view.
6. Run new tenant, lifecycle, concurrency, and regression tests on SQLite and staging MySQL. Verify scheduler and queue behavior before enabling enforcement.

Phase 1 must not claim automatic recurring billing. That starts in Phase 2 after provider selection and verification design.
