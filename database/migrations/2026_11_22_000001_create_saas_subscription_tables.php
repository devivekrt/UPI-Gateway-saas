<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('slug')->unique();
            $t->text('description')->nullable();
            $t->boolean('trial_eligible')->default(true);
            $t->boolean('is_active')->default(true);
            $t->unsignedInteger('sort_order')->default(0);
            $t->timestamps();
        });
        Schema::create('plan_prices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('plan_id')->constrained()->restrictOnDelete();
            $t->string('interval', 8);
            $t->unsignedBigInteger('amount_minor');
            $t->string('currency', 3)->default('INR');
            $t->boolean('is_current')->default(true);
            $t->timestamps();
            $t->index(['plan_id', 'interval', 'is_current']);
        });
        Schema::create('plan_entitlements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('plan_id')->constrained()->cascadeOnDelete();
            $t->string('feature_key');
            $t->json('value');
            $t->timestamps();
            $t->unique(['plan_id', 'feature_key']);
        });
        Schema::create('subscriptions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('merchant_user_id')->constrained('users')->restrictOnDelete();
            $t->foreignId('plan_id')->constrained()->restrictOnDelete();
            $t->foreignId('plan_price_id')->nullable()->constrained()->restrictOnDelete();
            $t->string('status', 32);
            $t->string('billing_interval', 8)->nullable();
            $t->timestamp('starts_at')->nullable();
            $t->timestamp('ends_at')->nullable();
            $t->timestamp('trial_starts_at')->nullable();
            $t->timestamp('trial_ends_at')->nullable();
            $t->timestamp('grace_ends_at')->nullable();
            $t->timestamp('cancelled_at')->nullable();
            $t->unsignedBigInteger('version')->default(0);
            $t->timestamps();
            $t->index(['merchant_user_id', 'status']);
        });
        Schema::create('subscription_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('subscription_id')->constrained()->restrictOnDelete();
            $t->foreignId('merchant_user_id')->constrained('users')->restrictOnDelete();
            $t->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('event_type');
            $t->string('from_status', 32)->nullable();
            $t->string('to_status', 32);
            $t->text('reason');
            $t->json('metadata')->nullable();
            $t->timestamps();
        });
        Schema::create('usage_counters', function (Blueprint $t) {
            $t->id();
            $t->foreignId('merchant_user_id')->constrained('users')->restrictOnDelete();
            $t->string('feature_key');
            $t->timestamp('period_start');
            $t->timestamp('period_end');
            $t->unsignedBigInteger('used')->default(0);
            $t->timestamps();
            $t->unique(['merchant_user_id', 'feature_key', 'period_start'], 'usage_period_unique');
        });
        Schema::create('usage_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('merchant_user_id')->constrained('users')->restrictOnDelete();
            $t->foreignId('usage_counter_id')->constrained()->restrictOnDelete();
            $t->string('feature_key');
            $t->string('source_type');
            $t->string('source_id');
            $t->unsignedBigInteger('quantity')->default(1);
            $t->timestamps();
            $t->unique(['merchant_user_id', 'feature_key', 'source_type', 'source_id'], 'usage_source_unique');
        });
        $now = now('UTC');
        $planId = DB::table('plans')->insertGetId(['name' => 'Full access', 'slug' => 'full', 'description' => 'All gateway features', 'trial_eligible' => true, 'is_active' => true, 'sort_order' => 0, 'created_at' => $now, 'updated_at' => $now]);
        foreach (['monthly', 'yearly'] as $interval) {
            DB::table('plan_prices')->insert(['plan_id' => $planId, 'interval' => $interval, 'amount_minor' => 0, 'currency' => 'INR', 'is_current' => true, 'created_at' => $now, 'updated_at' => $now]);
        }
        foreach (['monthly_orders' => null, 'active_accounts' => null, 'api_requests_per_minute' => 1000, 'webhook_history_days' => 90, 'analytics' => true, 'sandbox' => true, 'team_members' => 1] as $key => $value) {
            DB::table('plan_entitlements')->insert(['plan_id' => $planId, 'feature_key' => $key, 'value' => json_encode($value), 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        foreach (['subscriptions', 'subscription_events', 'usage_counters', 'usage_events', 'invoices', 'billing_payments', 'credit_notes'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new LogicException('SaaS or financial records exist; use a forward recovery migration instead of rollback.');
            }
        }
        foreach (['usage_events', 'usage_counters', 'subscription_events', 'subscriptions', 'plan_entitlements', 'plan_prices', 'plans'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
