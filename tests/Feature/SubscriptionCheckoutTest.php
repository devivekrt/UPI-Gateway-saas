<?php

namespace Tests\Feature;

use App\Models\BillingSetting;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\PaymentAccount;
use App\Models\Plan;
use App\Models\PlanPrice;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Services\SubscriptionManager;
use App\Services\Verifiers\VerificationResult;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SubscriptionCheckoutTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $merchant;

    private PlanPrice $price;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->merchant = User::factory()->create(['approval_status' => 'approved']);
        app(SubscriptionManager::class)->startTrial($this->merchant);
        $this->price = Plan::where('slug', 'full')->firstOrFail()->prices()->where('interval', 'monthly')->where('is_current', true)->firstOrFail();
        $this->price->update(['amount_minor' => 10000]);
        BillingSetting::findOrFail(1)->update([
            'legal_name' => 'Example seller', 'legal_address' => '1 Example Lane', 'contact_email' => 'billing@example.test',
            'tax_mode' => 'intra', 'cgst_bps' => 900, 'sgst_bps' => 900, 'gstin' => 'TEST00000000000',
        ]);
        $this->actingAs($this->merchant);
    }

    private function account(User $owner, array $overrides = []): PaymentAccount
    {
        return $owner->paymentAccounts()->create($overrides + [
            'provider' => 'paytm_business', 'is_active' => true, 'is_default' => true, 'upi_id' => 'example@upi',
            'label' => 'Test account', 'payee_name' => 'Test payee', 'credentials' => ['mid' => 'TESTMID'],
        ]);
    }

    private function buy(array $extra = [])
    {
        return $this->post(route('billing.invoices.request'), $extra + ['plan_id' => $this->price->plan_id, 'interval' => 'monthly']);
    }

    public function test_checkout_uses_admin_account_and_invoice_total_and_provider_confirmation_renews_once(): void
    {
        $account = $this->account($this->admin);
        $other = $this->account($this->merchant);
        $response = $this->buy(['payment_account_id' => $other->id, 'amount' => '1.00']);
        $order = Order::sole();
        $invoice = Invoice::sole();
        $response->assertRedirect($order->paymentUrl());
        $this->assertEquals($account->id, $order->payment_account_id);
        $this->assertEquals($this->admin->id, $order->user_id);
        $this->assertEquals($this->merchant->id, $invoice->merchant_user_id);
        $this->assertSame('118.00', $order->amount);
        $this->assertSame('unpaid', $invoice->status);
        $this->get($order->paymentUrl())->assertOk()->assertSee('118.00');
        $this->get(route('pay.qr', $order))->assertOk();
        $this->buy()->assertRedirect($order->paymentUrl());
        $this->post(route('billing.checkout', $invoice))->assertRedirect($order->paymentUrl());
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('invoices', 1);

        Http::fake(['*' => Http::sequence()
            ->push(['STATUS' => 'PENDING'])
            ->push(['STATUS' => 'TXN_SUCCESS', 'TXNAMOUNT' => '118.00', 'ORDERID' => $order->order_no,
                'CURRENCY' => 'INR', 'BANKTXNID' => '412345678901', 'TXNID' => 'DEMO-PROVIDER-01',
                'TXNDATE' => now()->format('Y-m-d H:i:s')])]);
        $this->get(route('pay.return', $order).'?STATUS=TXN_SUCCESS')->assertRedirect($order->paymentUrl());
        $this->assertSame('trialing', $this->merchant->subscriptions()->sole()->status);
        $this->get(route('pay.return', $order))->assertRedirect(route('billing.show', $invoice));
        $this->get(route('pay.status', $order))->assertJsonPath('status', 'paid');
        $this->get(route('billing.show', $invoice))->assertOk()->assertSee('412345678901');
        $this->assertSame('paid', $invoice->fresh()->status);
        $this->assertSame('active', $this->merchant->subscriptions()->sole()->status);
        $this->assertSame(1, $this->merchant->subscriptions()->sole()->events()->where('event_type', 'gateway_payment_verified')->count());
        $this->assertDatabaseHas('billing_payments', ['gateway_order_id' => $order->id, 'status' => 'verified', 'verified_amount_minor' => 11800, 'verified_by' => null]);
    }

    public function test_no_fallback_to_unconfigured_manual_sandbox_non_default_or_other_users_accounts(): void
    {
        $this->account($this->merchant);
        $this->account($this->admin, ['is_default' => false]);
        $this->account(User::factory()->create(['role' => 'admin']));
        $this->buy()->assertSessionHasErrors('billing');
        $default = $this->account($this->admin, ['provider' => 'manual', 'upi_id' => null]);
        $this->buy()->assertSessionHasErrors('billing');
        $default->update(['provider' => 'paytm_pg', 'credentials' => ['environment' => 'sandbox']]);
        $this->buy()->assertSessionHasErrors('billing');
        $default->update(['is_active' => false, 'credentials' => ['environment' => 'production']]);
        $this->buy()->assertSessionHasErrors('billing');
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('invoices', 0);
    }

    public function test_manual_subscription_uses_primary_upi_and_activates_once_after_bank_review(): void
    {
        $account = $this->account($this->admin, ['provider' => 'manual']);
        $this->get(route('billing.index'))->assertOk()->assertSee('submit your bank UTR')->assertDontSee('awaiting setup');
        $response = $this->buy(['amount' => '1.00', 'upi_id' => 'different@upi']);
        $invoice = Invoice::sole();
        $response->assertRedirect(route('billing.show', $invoice));
        $this->buy()->assertRedirect(route('billing.show', $invoice));
        $this->assertSame($account->id, $invoice->manual_upi_account_id);
        $this->assertSame('example@upi', $invoice->manual_upi_payee['upi_id']);
        $this->get(route('billing.show', $invoice))->assertOk()->assertSee('example@upi')->assertSee('am=118.00')
            ->assertSee('data:image/svg+xml;base64,', false)->assertSee('Submit UTR for review');
        $this->assertDatabaseCount('orders', 0);

        $when = now()->subMinutes(5)->startOfMinute();
        $report = ['reference' => '412345678987', 'paid_at' => $when->format('Y-m-d\TH:i')];
        $this->actingAs(User::factory()->create())->post(route('billing.payments.submit', $invoice), $report)->assertNotFound();
        $this->actingAs($this->merchant)->post(route('billing.payments.submit', $invoice), $report)->assertSessionHasNoErrors();
        $payment = $invoice->payments()->sole();
        $this->assertTrue($payment->reported_paid_at->equalTo($when));
        $this->assertSame('pending_verification', $invoice->fresh()->status);
        $this->assertSame('trialing', $this->merchant->subscriptions()->sole()->status);
        $this->get(route('billing.show', $invoice))->assertOk()->assertSee('awaiting administrator verification')->assertDontSee('Open UPI app');
        $this->post(route('billing.payments.submit', $invoice), $report)->assertSessionHasErrors('invoice');

        $this->actingAs($this->admin)->withSession(['auth.password_confirmed_at' => time()]);
        $this->get(route('admin.billing.show', $invoice))->assertOk()->assertSee('example@upi')->assertSee($report['reference']);
        $evidence = [
            'bank_reference' => $payment->reference, 'amount' => '118.00', 'paid_at' => $when->toDateTimeString(),
            'receiving_account' => 'Bank ending 1234', 'bank_record_locator' => 'Statement row 15',
            'reason' => 'Matched credited amount and UTR in bank statement.', 'evidence_source' => 'bank_statement',
            'bank_record_checked' => 1, 'reference_checked' => 1, 'amount_checked' => 1,
            'date_checked' => 1, 'receiving_account_checked' => 1,
        ];
        $approval = route('admin.billing.payments.approve', $payment);
        $this->post($approval, ['amount' => '100.00'] + $evidence)->assertSessionHasErrors('amount');
        $this->assertSame('pending_verification', $invoice->fresh()->status);
        $this->post($approval, $evidence)->assertSessionHasNoErrors();
        $this->post($approval, $evidence)->assertSessionHasNoErrors();
        $this->assertSame('paid', $invoice->fresh()->status);
        $this->assertTrue($payment->fresh()->verified_paid_at->equalTo($when));
        $subscription = $this->merchant->subscriptions()->sole();
        $this->assertSame('active', $subscription->status);
        $this->assertSame(1, $subscription->events()->where('event_type', 'manual_payment_verified')->count());
    }

    public function test_manual_recipient_survives_default_change_without_offering_another_payment(): void
    {
        $account = $this->account($this->admin, ['provider' => 'manual']);
        $this->buy()->assertSessionHasNoErrors();
        $invoice = Invoice::sole();
        $account->update(['is_default' => false]);
        $this->account($this->admin);
        $this->post(route('billing.checkout', $invoice))->assertRedirect(route('billing.show', $invoice));
        $this->get(route('billing.show', $invoice))->assertSee('example@upi')->assertSee('Submit UTR for review')
            ->assertDontSee('Open UPI app')->assertDontSee('data:image/svg+xml;base64,', false);
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_manual_subscription_respects_and_reserves_the_receiving_accounts_daily_limit(): void
    {
        $account = $this->account($this->admin, ['provider' => 'manual', 'daily_limit' => 117]);
        $this->buy()->assertSessionHasErrors('billing');
        $this->assertDatabaseCount('invoices', 0);
        $account->update(['daily_limit' => 118]);
        $this->buy()->assertSessionHasNoErrors();
        $this->assertEquals(0, PaymentAccount::withUsageToday()->findOrFail($account->id)->remainingToday());
        $this->buy()->assertRedirect(route('billing.show', Invoice::sole()));
    }

    public function test_due_manual_invoice_releases_limit_and_cannot_be_paid_but_submitted_utr_keeps_its_reservation(): void
    {
        $account = $this->account($this->admin, ['provider' => 'manual', 'daily_limit' => 118]);
        $this->buy()->assertSessionHasNoErrors();
        $first = Invoice::sole();
        $this->travelTo($first->due_at);
        $this->assertEquals(118, PaymentAccount::withUsageToday()->findOrFail($account->id)->remainingToday());
        $this->get(route('billing.show', $first))->assertSee('payment window has ended')->assertDontSee('Submit UTR for review');
        $report = ['reference' => '123456789012', 'paid_at' => now()->subMinute()->toDateTimeString()];
        $this->post(route('billing.payments.submit', $first), $report)->assertSessionHasErrors('invoice');
        $this->buy()->assertSessionHasNoErrors();
        $this->assertSame('expired', $first->fresh()->status);
        $second = Invoice::latest('id')->firstOrFail();
        $this->post(route('billing.payments.submit', $second), $report)->assertSessionHasNoErrors();
        $this->travelTo($second->due_at->addDay());
        $this->artisan('billing:mark-overdue')->assertSuccessful();
        $this->assertSame('pending_verification', $second->fresh()->status);
        $this->assertEquals(0, PaymentAccount::withUsageToday()->findOrFail($account->id)->remainingToday());
        $this->post(route('billing.payments.cancel', $second->payments()->sole()))->assertSessionHasNoErrors();
        $this->artisan('billing:mark-overdue')->assertSuccessful();
        $this->assertSame('expired', $second->fresh()->status);
    }

    public function test_selecting_a_plan_with_an_old_unbound_overdue_invoice_issues_a_fresh_manual_checkout(): void
    {
        BillingSetting::findOrFail(1)->update(['payment_instructions' => 'Historical wire transfer']);
        $old = app(BillingService::class)->requestInvoice($this->merchant, $this->price);
        $this->travelTo($old->due_at->addHour());
        $this->account($this->admin, ['provider' => 'manual']);
        $this->post(route('billing.checkout', $old))->assertSessionHasErrors('billing');
        $this->buy()->assertSessionHasNoErrors();
        $new = Invoice::latest('id')->firstOrFail();
        $this->assertNotEquals($old->id, $new->id);
        $this->assertNull($old->fresh()->manual_upi_payee);
        $this->assertNotNull($new->manual_upi_payee);
    }

    public function test_previous_gateway_attempt_cannot_be_switched_to_a_manual_invoice(): void
    {
        $receiver = $this->account($this->admin);
        $this->buy()->assertSessionHasNoErrors();
        $invoice = Invoice::sole();
        $order = Order::sole();
        $receiver->update(['is_default' => false]);
        $this->account($this->admin, ['provider' => 'manual']);
        $this->post(route('billing.checkout', $invoice))->assertRedirect($order->paymentUrl());
        $this->travel(20)->minutes();
        $this->post(route('billing.checkout', $invoice))->assertSessionHasErrors('billing');
        $this->assertNull($invoice->fresh()->manual_upi_payee);
        $this->get(route('billing.show', $invoice))->assertSee('Contact billing')->assertDontSee('Submit UTR for review');
    }

    public function test_old_invoice_uses_same_checkout_and_duplicate_late_payment_is_recorded_for_review(): void
    {
        $this->account($this->admin, ['provider' => 'phonepe_pg', 'credentials' => ['environment' => 'production']]);
        BillingSetting::findOrFail(1)->update(['payment_instructions' => 'Historical transfer instructions']);
        $invoice = app(BillingService::class)->requestInvoice($this->merchant, $this->price);
        $this->actingAs(User::factory()->create())->post(route('billing.checkout', $invoice))->assertNotFound();
        $this->actingAs($this->merchant)->post(route('billing.checkout', $invoice))->assertRedirect();
        $first = Order::sole();
        $this->post(route('billing.payments.submit', $invoice), ['reference' => 'FAKEREF1', 'paid_at' => now()->subMinute()->toDateTimeString()])
            ->assertSessionHasErrors('invoice');

        $this->travel(20)->minutes();
        $this->post(route('billing.checkout', $invoice))->assertRedirect();
        $second = $invoice->checkoutOrders()->latest('id')->firstOrFail();
        $this->assertNotEquals($first->id, $second->id);
        $this->markProviderPaid($first, VerificationResult::fromPhonePePg($first, '118.00', '412345678902', 'TXN-OLD'));
        $this->get($second->paymentUrl())->assertRedirect(route('billing.show', $invoice));
        $this->markProviderPaid($second, VerificationResult::fromPhonePePg($second, '118.00', '412345678903', 'TXN-NEW'));
        $this->assertDatabaseHas('billing_payments', ['gateway_order_id' => $second->id, 'status' => 'requires_review']);
        $this->assertSame(1, $this->merchant->subscriptions()->sole()->events()->where('event_type', 'gateway_payment_verified')->count());
    }
}
