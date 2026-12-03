<?php

namespace Tests;

use App\Models\Order;
use App\Services\OrderService;
use App\Services\VerificationLease;
use App\Services\Verifiers\VerificationResult;
use App\Support\SafeUrl;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

abstract class TestCase extends BaseTestCase
{
    protected function tearDown(): void
    {
        // DatabaseMigrations tests exercise real commits. Their disposable fixtures
        // must be removed before the production-safe SaaS rollback guards run.
        $disposableMySql = $this->app && DB::getDefaultConnection() === 'mysql'
            && str_starts_with((string) DB::connection()->getDatabaseName(), 'upi_saas_phase2_test_');
        if ($this->app && in_array(DatabaseMigrations::class, class_uses_recursive($this), true)
            && ((DB::getDefaultConnection() === 'sqlite' && DB::connection()->getDatabaseName() === ':memory:') || $disposableMySql)) {
            foreach (['merchant_notifications', 'credit_notes', 'billing_reconciliation_records', 'billing_payment_verifications', 'billing_payment_attempts', 'billing_payments', 'invoice_items', 'invoices', 'usage_events', 'usage_counters', 'subscription_events', 'subscriptions'] as $table) {
                if (Schema::hasTable($table)) {
                    DB::table($table)->delete();
                }
            }
            if (Schema::hasTable('users')) {
                DB::table('users')->update(['subscription_ends_at' => null, 'approval_status' => 'approved', 'approved_at' => null]);
            }
        }
        parent::tearDown();
    }

    protected function verificationLease(Order $order): VerificationLease
    {
        $lease = app(OrderService::class)->acquireVerificationLease($order);
        $this->assertNotNull($lease, 'Expected the test order to acquire a provider verification lease.');

        return $lease;
    }

    protected function markProviderPaid(Order $order, VerificationResult $result): Order
    {
        return app(OrderService::class)->markPaid($order, $result, $this->verificationLease($order));
    }

    protected function expireOrder(Order $order): Order
    {
        return app(OrderService::class)->expire($order, $this->verificationLease($order));
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        $installedPath = storage_path('framework/testing/installed-'.getmypid());
        config(['installer.installed_path' => $installedPath]);
        if (! is_dir(dirname($installedPath))) {
            mkdir(dirname($installedPath), 0775, true);
        }
        file_put_contents($installedPath, 'test installation');

        // Disable rate limiting in tests by setting very high limits.
        config([
            'gateway.api_key_rate_limit' => 100000,
            'gateway.api_ip_rate_limit' => 100000,
        ]);

        $this->app->bind(SafeUrl::class, fn () => new SafeUrl(
            resolver: fn (string $host) => ['93.184.216.34']
        ));
    }
}
