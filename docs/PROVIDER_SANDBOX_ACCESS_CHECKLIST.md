# Provider sandbox access checklist

Status: **BLOCKED** for Paytm and PhonePe external tests. No authorized sandbox credentials supplied, no provider request sent, and no provider response or live settlement claimed.

| Check | Paytm PG | PhonePe PG |
|---|---|---|
| Authorized sandbox merchant account | BLOCKED | BLOCKED |
| Required credentials | MID, merchant key; sandbox website name (defaults to `WEBSTAGING` in code) | Client ID, client secret, client version |
| Account configuration | Payment account `provider=paytm_pg`, `environment=sandbox` | Payment account `provider=phonepe_pg`, `environment=sandbox` |
| Environment URLs | `PAYTM_PG_SANDBOX_URL` optional override; default `https://securestage.paytmpayments.com` | Fixed token URL `https://api-preprod.phonepe.com/apis/pg-sandbox/v1/oauth/token`, base `https://api-preprod.phonepe.com/apis/pg-sandbox` |
| Authentication/signing | Signed JSON request using `PaytmChecksum` and merchant key; status response verification in adapter | OAuth client credentials token; `O-Bearer` authorization, token refresh on 401; status response checks in adapter |
| Callback | `/pay/{order}/return` route; provider must reach an approved public HTTPS origin | Same return route via `merchantUrls.redirectUrl` |
| Status verification | Signed `/v3/order/status`; checks order ID, amount, currency, transaction reference and timestamp | `/checkout/v2/order/{order_no}/status`; checks order ID, amount, currency, transaction reference and timestamp |
| Test execution | BLOCKED | BLOCKED |

## Before authorized external tests

1. Obtain sandbox credentials directly through each provider's approved developer or merchant channel, plus permission to use the sandbox account. Keep secrets out of git, docs and logs.
2. Confirm provider-specific callback registration and the currently documented signature/status schema against official provider material. Existing adapters were inspected but provider service behavior was not verified here.
3. Approve and configure an HTTPS callback tunnel with path filtering. Do not publish admin, installer, diagnostic, dashboard or database routes. No tunnel is active.
4. Use synthetic amounts/orders only. Test checkout initiation, pending/success/failure, mismatched amount/order, duplicate callback, delayed status, signature failure, timeout, retry and idempotency. Record provider transaction IDs and sanitized evidence.
5. Keep merchant outbound webhook delivery separate from provider callback verification. The code exposes a return/status-check route; a dedicated PhonePe server-to-server receiver was not found in this audit and must not be claimed verified.

No environment variable in the local staging `.env` contains a provider key. Provider credentials belong in encrypted payment account settings only after explicit authorization for external tests.
