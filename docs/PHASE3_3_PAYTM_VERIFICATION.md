# Phase 3.3 Paytm PG sandbox verification

**Observed at:** 2026-11-21 20:14 IST. **Target:** authorized Paytm Payment Gateway test environment, not Paytm Business unofficial status lookup. **Access:** no approved staging host, test MID/key/website configuration or test account was supplied. No Paytm API call or payment was made.

| Verification | Status | Evidence required to change status |
| --- | --- | --- |
| Sandbox account ownership and test credentials | **BLOCKED** | Merchant owner confirms test MID, merchant key, website name, permitted test instruments and staging return URL through a secret manager. Do not copy production values. |
| Request signing and authentication | **BLOCKED** | Redacted request ID and Paytm test API result; no key or raw signed payload in report. |
| Initiate hosted payment | **BLOCKED** | Test order ID, initiate response code and hosted checkout observation. |
| Successful status | **BLOCKED** | Test transaction/order IDs and server-side status match on amount, INR, reference, timestamp and merchant account. No live-settlement claim. |
| Failed and pending statuses | **BLOCKED** | Separate provider-issued test cases; verify no false `paid` transition. |
| Return/callback and duplicate return | **BLOCKED** | HTTPS `/pay/{order}/return` request IDs and one final order transition. The return route triggers server-side verification; it is not proof of settlement by itself. |
| Invalid signature | **BLOCKED** | An official UAT negative case, if Paytm provides one, plus automated forged-response tests. Do not fabricate a provider response for external evidence. |
| Outbound merchant webhook | **BLOCKED** | Staging receiver event ID, signature verification, retry and deduplication evidence. This is the gateway's merchant webhook, separate from Paytm's return. |

**Code/regression evidence: PASS in automated tests, not provider sandbox verification.** `PaytmPgVerifier` selects the configured sandbox host, signs initiate/status requests and checks server status before accepting payment. Phase 3.2's full SQLite suite and `PgProvidersTest`/payment-flow mocks exercised signed flow, forged callback and amount mismatch. A test response created by `Http::fake` cannot establish Paytm authentication, current response shape or settlement. Paytm describes separate test API details in its dashboard and a server-side transaction status check after checkout. [Paytm test API details](https://business.paytm.com/blog/integration-python-server-sdk-paytm/), [Paytm payment flow](https://business.paytm.com/docs/miniapps/payment-flow).

**Execution sequence once dependencies exist:** record authorized test account owner; configure a staging-only `paytm_pg` merchant payment account with its test environment and credentials via the secured admin flow; create a synthetic order; initiate checkout; exercise success/fail/pending test instruments supported by that account; observe a repeated browser return; compare server status and order/event history; verify one signed outbound webhook at a controlled staging receiver. Capture only redacted IDs/status codes and timestamps. If Paytm's test dashboard lacks a requested state or invalid-signature case, mark it **NOT TESTED** with reason, rather than fabricating a provider response.

**Verdict for Paytm:** **BLOCKED**. No external integration success or real settlement has been observed.
