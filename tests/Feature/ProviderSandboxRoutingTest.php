<?php

namespace Tests\Feature;

use App\Jobs\SendWebhook;
use App\Models\Order;
use App\Models\PaymentAccount;
use App\Models\User;
use App\Models\WebhookOutbox;
use App\Services\WebhookOutboxDispatcher;
use App\Support\PaytmChecksum;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ProviderSandboxRoutingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Http::preventStrayRequests();
    }

    private function merchant(): User
    {
        $merchant = User::factory()->create(['role' => 'merchant', 'approval_status' => 'approved', 'subscription_ends_at' => null]);
        $merchant->regenerateApiCredentials();
        $merchant->regenerateSandboxApiCredentials();

        return $merchant;
    }

    private function account(User $merchant, string $provider, string $environment): PaymentAccount
    {
        return $merchant->paymentAccounts()->create([
            'provider' => $provider, 'label' => 'Synthetic '.$provider, 'payee_name' => 'Synthetic merchant', 'is_active' => true,
            'credentials' => ['environment' => $environment, 'mid' => 'TESTMID123', 'merchant_key' => 'abcd1234EFGH5678',
                'website_name' => 'WEBSTAGING', 'client_id' => 'TESTCLIENT', 'client_secret' => 'TESTSECRET', 'client_version' => '1'],
        ]);
    }

    private function create(User $merchant, int $accountId): Order
    {
        $response = $this->postJson('/api/v1/orders', ['amount' => '100.00', 'client_order_id' => 'TEST-'.random_int(1000, 999999), 'payment_account_id' => $accountId], [
            'X-Api-Key' => $merchant->sandbox_api_key, 'X-Api-Secret' => $merchant->sandbox_api_secret,
        ])->assertCreated()->assertJsonPath('data.environment', 'sandbox')->assertJsonPath('data.test', true);

        return Order::where('order_no', $response->json('data.order_id'))->firstOrFail();
    }

    public function test_hosted_sandbox_account_requires_explicit_owned_account_and_never_rotates_live(): void
    {
        $merchant = $this->merchant();
        $other = $this->merchant();
        $live = $this->account($merchant, 'paytm_pg', 'production');
        $sandbox = $this->account($merchant, 'paytm_pg', 'sandbox');
        $foreign = $this->account($other, 'paytm_pg', 'sandbox');
        foreach ([$live->id, $foreign->id] as $id) {
            $this->postJson('/api/v1/orders', ['amount' => 100, 'client_order_id' => 'BAD-'.$id, 'payment_account_id' => $id], [
                'X-Api-Key' => $merchant->sandbox_api_key, 'X-Api-Secret' => $merchant->sandbox_api_secret,
            ])->assertUnprocessable()->assertJsonValidationErrors('payment_account_id');
        }
        $simulated = $this->postJson('/api/v1/orders', ['amount' => 100, 'client_order_id' => 'SIMULATED'], [
            'X-Api-Key' => $merchant->sandbox_api_key, 'X-Api-Secret' => $merchant->sandbox_api_secret,
        ])->assertCreated();
        $this->assertNull(Order::where('order_no', $simulated->json('data.order_id'))->firstOrFail()->payment_account_id);
        $order = $this->create($merchant, $sandbox->id);
        $this->assertSame($sandbox->id, $order->payment_account_id);
        $this->assertStringContainsString('/pay/', $order->paymentUrl());
        $this->get(route('sandbox.pay.show', $order))->assertNotFound();
        $this->postJson(route('sandbox.pay.simulate', $order), ['outcome' => 'success'])->assertNotFound();
        $this->assertSame(Order::PENDING, $order->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_paytm_sandbox_status_requires_valid_signature_and_duplicate_return_is_idempotent(): void
    {
        $merchant = $this->merchant();
        $account = $this->account($merchant, 'paytm_pg', 'sandbox');
        $order = $this->create($merchant, $account->id);
        $body = ['resultInfo' => ['resultStatus' => 'TXN_SUCCESS'], 'orderId' => $order->order_no, 'txnAmount' => '100.00',
            'currency' => 'INR', 'txnId' => 'SANDBOXTXN123', 'txnDate' => now()->format('Y-m-d H:i:s')];
        Http::fake([
            'securegw-stage.paytmpayments.in/v3/order/status' => Http::sequence()
                ->push(['body' => $body, 'head' => ['signature' => 'bad']])
                ->push(['body' => $body, 'head' => ['signature' => PaytmChecksum::generate(json_encode($body, JSON_UNESCAPED_SLASHES), 'abcd1234EFGH5678')]])
                ->push(['body' => $body, 'head' => ['signature' => PaytmChecksum::generate(json_encode($body, JSON_UNESCAPED_SLASHES), 'abcd1234EFGH5678')]]),
        ]);
        $this->get(route('pay.return', $order))->assertRedirect();
        $this->assertSame(Order::PENDING, $order->fresh()->status);
        $this->get(route('pay.return', $order))->assertRedirect();
        $this->assertSame(Order::PAID, $order->fresh()->status);
        $this->get(route('pay.return', $order))->assertRedirect();
        $this->assertSame(1, WebhookOutbox::where('order_id', $order->id)->where('event', 'order.paid')->count());
        app(WebhookOutboxDispatcher::class)->dispatchDue();
        Queue::assertPushed(SendWebhook::class, fn ($job) => $job->order->environment === Order::SANDBOX);
        Http::assertSent(fn ($request) => $request->url() === 'https://securegw-stage.paytmpayments.in/v3/order/status');
    }

    public function test_phonepe_sandbox_uses_preprod_oauth_and_status_without_live_credentials(): void
    {
        $merchant = $this->merchant();
        $account = $this->account($merchant, 'phonepe_pg', 'sandbox');
        $order = $this->create($merchant, $account->id);
        Http::fake([
            'api-preprod.phonepe.com/apis/pg-sandbox/v1/oauth/token' => Http::response(['access_token' => 'SYNTHETIC_TOKEN', 'expires_at' => time() + 3600]),
            'api-preprod.phonepe.com/apis/pg-sandbox/checkout/v2/pay' => Http::response(['orderId' => 'PHONEPE_TEST_1', 'redirectUrl' => 'https://sandbox.example.test/checkout', 'expireAt' => (time() + 900) * 1000]),
            'api-preprod.phonepe.com/apis/pg-sandbox/checkout/v2/order/*/status*' => Http::response([
                'orderId' => 'PHONEPE_TEST_1', 'state' => 'COMPLETED', 'amount' => 10000, 'currency' => 'INR',
                'paymentDetails' => [['state' => 'COMPLETED', 'transactionId' => 'PHONEPE_TEST_TXN', 'completedAt' => now()->getTimestampMs()]],
            ]),
        ]);
        $this->post(route('pay.start', $order))->assertRedirect('https://sandbox.example.test/checkout');
        $this->get(route('pay.return', $order))->assertRedirect();
        $this->assertSame(Order::PAID, $order->fresh()->status);
        $this->assertSame('provider', $order->fresh()->verified_by);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'api-preprod.phonepe.com/apis/pg-sandbox'));
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'api.phonepe.com'));
    }

    public function test_status_http_error_and_missing_paytm_sandbox_signature_fail_closed(): void
    {
        $merchant = $this->merchant();
        $account = $this->account($merchant, 'paytm_pg', 'sandbox');
        $order = $this->create($merchant, $account->id);
        $body = ['resultInfo' => ['resultStatus' => 'TXN_SUCCESS'], 'orderId' => $order->order_no, 'txnAmount' => '100.00',
            'currency' => 'INR', 'txnId' => 'SYNTHETIC_TXN', 'txnDate' => now()->format('Y-m-d H:i:s')];
        Http::fake(['securegw-stage.paytmpayments.in/v3/order/status' => Http::sequence()
            ->push(['body' => $body], 500)
            ->push(['body' => $body])]);
        $this->get(route('pay.return', $order))->assertRedirect();
        $this->get(route('pay.return', $order))->assertRedirect();
        $this->assertSame(Order::PENDING, $order->fresh()->status);
        $this->assertNull($order->fresh()->paid_at);
    }
}
