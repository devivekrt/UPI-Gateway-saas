<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\AdminController;
use App\Models\AdminAuditLog;
use App\Models\BillingSetting;
use App\Models\Invoice;
use App\Models\Plan;
use App\Models\User;
use App\Services\Billing\BillingPaymentService;
use App\Services\Billing\BillingService;
use App\Services\Billing\PaymentVerificationService;
use App\Services\OrderService;
use App\Services\SubscriptionManager;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class MySqlBillingConcurrencyTest extends TestCase
{
    use RefreshDatabase;

    // Forked connections must see committed fixtures; this test uses only a
    // dedicated disposable database and intentionally skips test transactions.
    public function beginDatabaseTransaction(): void {}

    protected function setUp(): void
    {
        if (getenv('DB_CONNECTION') !== 'mysql' || ! str_starts_with((string) getenv('DB_DATABASE'), 'upi_saas_phase2_test_') || ! extension_loaded('pcntl')) {
            $this->markTestSkipped('Requires dedicated upi_saas_phase2_test_* MySQL database and pcntl.');
        }
        parent::setUp();
    }

    protected function tearDown(): void
    {
        // This test needs committed rows visible to forked connections. Wipe
        // only its guarded disposable database, then force the next test to
        // migrate afresh instead of inheriting those financial fixtures.
        if ($this->app && getenv('DB_CONNECTION') === 'mysql'
            && str_starts_with((string) getenv('DB_DATABASE'), 'upi_saas_phase2_test_')) {
            try {
                $this->app->make(ConsoleKernel::class)->call('migrate:fresh', ['--force' => true]);
            } finally {
                RefreshDatabaseState::$migrated = false;
            }
        }
        parent::tearDown();
    }

    public function test_two_admin_approvals_extend_paid_period_only_once(): void
    {
        $merchant = User::factory()->create(['role' => 'merchant', 'approval_status' => 'approved']);
        $admin = User::factory()->create(['role' => 'admin']);
        app(SubscriptionManager::class)->startTrial($merchant);
        $price = Plan::where('slug', 'full')->firstOrFail()->prices()->where('interval', 'monthly')->firstOrFail();
        $price->update(['amount_minor' => 10000]);
        BillingSetting::findOrFail(1)->update(['legal_name' => 'Example Seller', 'legal_address' => '10 Example Street', 'contact_email' => 'billing@example.test', 'payment_instructions' => 'Transfer to platform bank account']);
        $invoice = app(BillingService::class)->requestInvoice($merchant, $price);
        $payment = app(BillingPaymentService::class)->submit($merchant, $invoice, 'CONCURRENTPAY123', now('UTC')->subMinute()->format('Y-m-d H:i:s'), null);
        $children = [];
        for ($i = 0; $i < 2; $i++) {
            $pid = pcntl_fork();
            if ($pid === -1) {
                $this->fail('Could not fork approval worker.');
            }
            if ($pid === 0) {
                try {
                    DB::disconnect('mysql');
                    DB::purge('mysql');
                    app(PaymentVerificationService::class)->approve($payment, $admin, ['bank_reference' => 'CONCURRENTPAY123', 'amount' => '100.00', 'paid_at' => now('UTC')->format('Y-m-d H:i:s'), 'receiving_account' => 'Bank ending 1234', 'bank_record_locator' => 'Test statement row 001', 'reason' => 'Matched dedicated test bank record', 'evidence_source' => 'bank_statement', 'bank_record_checked' => true, 'reference_checked' => true, 'amount_checked' => true, 'date_checked' => true, 'receiving_account_checked' => true], '127.0.0.1');
                    exit(0);
                } catch (\Throwable $e) {
                    fwrite(STDERR, $e->getMessage()."\n");
                    exit(2);
                }
            }
            $children[] = $pid;
        }
        foreach ($children as $pid) {
            pcntl_waitpid($pid, $status);
            $this->assertSame(0, pcntl_wexitstatus($status));
        }
        DB::disconnect('mysql');
        DB::purge('mysql');
        $this->assertSame('paid', $invoice->fresh()->status);
        $this->assertSame(1, $payment->verifications()->where('decision', 'approved')->count());
        $this->assertSame(1, $merchant->subscriptions()->firstOrFail()->events()->where('event_type', 'manual_payment_verified')->count());
        $this->assertTrue($merchant->subscriptions()->firstOrFail()->ends_at->between(now('UTC')->addMonth()->subMinute(), now('UTC')->addMonth()->addMinute()));
    }

    public function test_forked_issued_invoice_item_write_is_rejected(): void
    {
        $merchant = User::factory()->create(['role' => 'merchant', 'approval_status' => 'approved']);
        app(SubscriptionManager::class)->startTrial($merchant);
        $price = Plan::where('slug', 'full')->firstOrFail()->prices()->where('interval', 'monthly')->firstOrFail();
        $price->update(['amount_minor' => 10000]);
        BillingSetting::findOrFail(1)->update(['legal_name' => 'Example Seller', 'legal_address' => '10 Example Street', 'contact_email' => 'billing@example.test', 'payment_instructions' => 'Synthetic bank transfer']);
        $invoice = app(BillingService::class)->requestInvoice($merchant, $price);
        $item = $invoice->items()->firstOrFail();
        $pid = pcntl_fork();
        if ($pid === -1) {
            $this->fail('Could not fork item writer.');
        }
        if ($pid === 0) {
            DB::disconnect('mysql');
            DB::purge('mysql');
            try {
                $item->update(['description' => 'Unauthorized late edit']);
                exit(2);
            } catch (\LogicException $expected) {
                exit(0);
            } catch (\Throwable $error) {
                fwrite(STDERR, $error->getMessage()."\n");
                exit(3);
            }
        }
        pcntl_waitpid($pid, $status);
        $this->assertSame(0, pcntl_wexitstatus($status));
        DB::disconnect('mysql');
        DB::purge('mysql');
        $this->assertSame($price->amount_minor, (int) $invoice->fresh()->total_minor);
        $this->assertNotSame('Unauthorized late edit', $item->fresh()->description);
    }

    public function test_item_edit_cannot_race_invoice_issuance(): void
    {
        $merchant = User::factory()->create(['role' => 'merchant', 'approval_status' => 'approved']);
        app(SubscriptionManager::class)->startTrial($merchant);
        $price = Plan::where('slug', 'full')->firstOrFail()->prices()->where('interval', 'monthly')->firstOrFail();
        $price->update(['amount_minor' => 10000]);
        BillingSetting::findOrFail(1)->update(['legal_name' => 'Example Seller', 'legal_address' => '10 Example Street', 'contact_email' => 'billing@example.test', 'payment_instructions' => 'Synthetic bank transfer']);
        $issued = app(BillingService::class)->requestInvoice($merchant, $price);
        $draft = $issued->replicate();
        $draft->number = null;
        $draft->issued_at = null;
        $draft->status = 'draft';
        $draft->save();
        $item = $draft->items()->create($issued->items()->firstOrFail()->only(['description', 'quantity', 'unit_amount_minor', 'subtotal_minor', 'tax_minor', 'total_minor']));
        $signal = sys_get_temp_dir().'/upi-invoice-race-'.$draft->id.'-'.getmypid();
        $issuer = pcntl_fork();
        if ($issuer === -1) {
            $this->fail('Could not fork invoice issuer.');
        }
        if ($issuer === 0) {
            DB::disconnect('mysql');
            DB::purge('mysql');
            try {
                DB::transaction(function () use ($draft, $signal) {
                    $locked = Invoice::whereKey($draft->id)->lockForUpdate()->firstOrFail();
                    $locked->update(['issued_at' => now('UTC'), 'status' => 'unpaid']);
                    touch($signal);
                    usleep(500000);
                });
                exit(0);
            } catch (\Throwable $error) {
                fwrite(STDERR, $error->getMessage()."\n");
                exit(3);
            }
        }
        $deadline = microtime(true) + 5;
        while (! file_exists($signal) && microtime(true) < $deadline) {
            usleep(10000);
        }
        $this->assertFileExists($signal);
        $writer = pcntl_fork();
        if ($writer === -1) {
            $this->fail('Could not fork invoice item worker.');
        }
        if ($writer === 0) {
            DB::disconnect('mysql');
            DB::purge('mysql');
            try {
                $item->update(['description' => 'Racing edit']);
                exit(2);
            } catch (\LogicException $expected) {
                exit(0);
            } catch (\Throwable $error) {
                fwrite(STDERR, $error->getMessage()."\n");
                exit(3);
            }
        }
        pcntl_waitpid($issuer, $issuerStatus);
        pcntl_waitpid($writer, $writerStatus);
        @unlink($signal);
        $this->assertSame(0, pcntl_wexitstatus($issuerStatus));
        $this->assertSame(0, pcntl_wexitstatus($writerStatus));
        DB::disconnect('mysql');
        DB::purge('mysql');
        $this->assertNotSame('Racing edit', $item->fresh()->description);
        $this->assertNotNull($draft->fresh()->issued_at);
    }

    public function test_concurrent_admin_access_updates_keep_user_and_subscription_aligned(): void
    {
        $merchant = User::factory()->create(['role' => 'merchant', 'approval_status' => 'approved']);
        $admin = User::factory()->create(['role' => 'admin']);
        app(SubscriptionManager::class)->startTrial($merchant, $admin);
        $children = [];
        for ($i = 0; $i < 2; $i++) {
            $pid = pcntl_fork();
            if ($pid === -1) {
                $this->fail('Could not fork access worker.');
            }
            if ($pid === 0) {
                DB::disconnect('mysql');
                DB::purge('mysql');
                try {
                    $request = Request::create('/admin/merchants/'.$merchant->id.'/access', 'POST', ['subscription_ends_at' => now()->addDays(30 + $i)->toDateString(), 'reason' => 'Synthetic concurrent access update']);
                    $request->setUserResolver(fn () => $admin);
                    app(AdminController::class)->updateMerchantAccess($request, $merchant);
                    exit(0);
                } catch (\Throwable $error) {
                    fwrite(STDERR, $error->getMessage()."\n");
                    exit(2);
                }
            }
            $children[] = $pid;
        }
        foreach ($children as $pid) {
            pcntl_waitpid($pid, $status);
            $this->assertSame(0, pcntl_wexitstatus($status));
        }
        DB::disconnect('mysql');
        DB::purge('mysql');
        $this->assertSame($merchant->fresh()->subscription_ends_at->toDateString(), $merchant->subscriptions()->latest('id')->firstOrFail()->ends_at->toDateString());
        $this->assertSame(2, AdminAuditLog::where('action', 'merchant_access_updated')->where('subject_id', $merchant->id)->count());
    }

    public function test_two_concurrent_orders_respect_one_order_quota(): void
    {
        $merchant = User::factory()->create(['role' => 'merchant', 'approval_status' => 'approved']);
        $merchant->paymentAccounts()->create(['provider' => 'manual', 'label' => 'Synthetic Live', 'upi_id' => 'synthetic@upi', 'payee_name' => 'Synthetic', 'is_active' => true, 'is_default' => true]);
        app(SubscriptionManager::class)->startTrial($merchant);
        Plan::where('slug', 'full')->firstOrFail()->entitlements()->where('feature_key', 'monthly_orders')->firstOrFail()->update(['value' => 1]);

        $children = [];
        for ($i = 0; $i < 2; $i++) {
            $pid = pcntl_fork();
            if ($pid === -1) {
                $this->fail('Could not fork quota worker.');
            }
            if ($pid === 0) {
                DB::disconnect('mysql');
                DB::purge('mysql');
                try {
                    app(OrderService::class)->create($merchant, ['amount' => 100, 'client_order_id' => 'QUOTA-FORK-'.$i]);
                    exit(0);
                } catch (ValidationException $e) {
                    exit(isset($e->errors()['subscription']) ? 3 : 4);
                } catch (\Throwable $e) {
                    fwrite(STDERR, $e->getMessage()."\n");
                    exit(4);
                }
            }
            $children[] = $pid;
        }
        $results = [];
        foreach ($children as $pid) {
            pcntl_waitpid($pid, $status);
            $results[] = pcntl_wexitstatus($status);
        }
        sort($results);
        $this->assertSame([0, 3], $results);
        DB::disconnect('mysql');
        DB::purge('mysql');
        $this->assertSame(1, $merchant->orders()->count());
        $this->assertSame(1, DB::table('usage_events')->where('merchant_user_id', $merchant->id)->where('feature_key', 'monthly_orders')->count());
    }
}
