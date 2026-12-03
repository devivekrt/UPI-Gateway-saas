# Phase 3.3 PhonePe PG sandbox verification

**Observed at:** 2026-11-21 20:14 IST. **Target:** PhonePe Standard Checkout v2 UAT sandbox. **Access:** no approved staging host, sandbox client ID/secret/version or test merchant account was supplied. No PhonePe API call or payment was made.

| Verification | Status | Evidence required to change status |
| --- | --- | --- |
| Merchant ownership and sandbox credentials | **BLOCKED** | Authorized owner confirms sandbox client ID, secret, version and dashboard access through a secret manager. |
| OAuth authentication | **BLOCKED** | Redacted token request outcome/expiry from sandbox endpoint; never record token or secret. |
| Initiate hosted payment | **BLOCKED** | Test merchant order ID, sandbox checkout response/redirect and timestamp. |
| Successful payment and status API | **BLOCKED** | Provider-issued test result and server-side order ID, amount in paise, INR, transaction reference and timestamp match. |
| Failed/pending status | **BLOCKED** | Provider-issued cases showing no false `paid` transition. |
| Browser return and duplicate return | **BLOCKED** | HTTPS return request IDs, status recheck and exactly one order transition. |
| Invalid signature/authentication | **NOT TESTED** | Current application has no PhonePe S2S webhook route. An official UAT negative case and separately reviewed receiver would be required; do not fabricate provider responses. |
| Outbound merchant webhook | **BLOCKED** | Controlled staging merchant receiver verifies gateway event signature, retry and deduplication. Distinct from a PhonePe S2S webhook. |

**Code/regression evidence: PASS in automated tests, not provider sandbox verification.** `PhonePePgVerifier` obtains a sandbox OAuth token, initiates Standard Checkout and uses server-side status validation. Phase 3.2's mocked `PgProvidersTest`, environment-isolation and webhook tests passed. PhonePe's official docs describe the sandbox token endpoint, client credentials, webhook setup, HTTPS and duplicate-event handling. [PhonePe authorization](https://developer.phonepe.com/payment-gateway/website-integration/standard-checkout/api-integration/api-reference/authorization), [PhonePe UAT sandbox](https://developer.phonepe.com/payment-gateway/uat-testing-go-live/uat-sandbox), [PhonePe webhook guidance](https://developer.phonepe.com/payment-gateway/website-integration/standard-checkout/api-integration/api-reference/webhook).

**Important scope:** the app's `/pay/{order}/return` is a browser/provider return that triggers status checking; it is **not** an inbound PhonePe authenticated S2S webhook. Do not claim incoming PhonePe webhook signature, replay or duplicate-callback verification from the existing outbound merchant webhook tests. A provider S2S webhook, if required by the selected PhonePe product/account, needs a separately reviewed implementation; Phase 3.3 does not add one.

**Execution sequence once dependencies exist:** configure a staging-only `phonepe_pg` merchant payment account with approved UAT credentials; confirm OAuth; initiate synthetic checkout; exercise provider-supported success/fail/pending cases; compare server status fields and final order state; repeat returns; validate one signed gateway-to-merchant webhook at a controlled staging receiver. Record redacted test IDs/status codes, timestamps and evidence links. If a scenario is not offered by PhonePe's UAT account, mark **NOT TESTED**.

**Verdict for PhonePe:** **BLOCKED**. No external integration success or real settlement has been observed.
