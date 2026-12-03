<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('billing_settings', function (Blueprint $t) {
            $t->id();
            $t->text('payment_instructions')->nullable();
            $t->string('legal_name')->nullable();
            $t->text('legal_address')->nullable();
            $t->string('gstin', 15)->nullable();
            $t->string('tax_mode', 16)->default('none');
            $t->unsignedInteger('cgst_bps')->default(0);
            $t->unsignedInteger('sgst_bps')->default(0);
            $t->unsignedInteger('igst_bps')->default(0);
            $t->timestamps();
        });
        DB::table('billing_settings')->insert(['id' => 1, 'tax_mode' => 'none', 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
        Schema::create('invoices', function (Blueprint $t) {
            $t->id();
            $t->string('number')->nullable()->unique();
            $t->foreignId('merchant_user_id')->constrained('users')->restrictOnDelete();
            $t->foreignId('plan_id')->constrained()->restrictOnDelete();
            $t->foreignId('plan_price_id')->constrained()->restrictOnDelete();
            $t->string('billing_interval', 8);
            $t->string('status', 32)->default('draft');
            $t->string('currency', 3)->default('INR');
            $t->unsignedBigInteger('subtotal_minor');
            $t->unsignedBigInteger('tax_minor');
            $t->unsignedBigInteger('total_minor');
            $t->json('tax_breakdown');
            $t->json('seller_snapshot');
            $t->json('buyer_snapshot');
            $t->timestamp('issued_at')->nullable();
            $t->timestamp('due_at')->nullable();
            $t->timestamp('paid_at')->nullable();
            $t->timestamps();
            $t->index(['merchant_user_id', 'status']);
            $t->index(['status', 'due_at']);
        });
        Schema::create('invoice_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('invoice_id')->constrained()->restrictOnDelete();
            $t->string('description');
            $t->unsignedInteger('quantity');
            $t->unsignedBigInteger('unit_amount_minor');
            $t->unsignedBigInteger('subtotal_minor');
            $t->unsignedBigInteger('tax_minor');
            $t->unsignedBigInteger('total_minor');
            $t->timestamps();
        });
        Schema::create('billing_payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('invoice_id')->constrained()->restrictOnDelete();
            $t->foreignId('merchant_user_id')->constrained('users')->restrictOnDelete();
            $t->string('status', 32)->default('pending_verification');
            $t->string('reference', 80);
            $t->string('reference_normalized', 80);
            $t->string('active_reference', 80)->nullable()->unique();
            $t->string('verified_reference', 80)->nullable()->unique();
            $t->timestamp('reported_paid_at');
            $t->timestamp('verified_paid_at')->nullable();
            $t->unsignedBigInteger('verified_amount_minor')->nullable();
            $t->string('receipt_path')->nullable();
            $t->text('rejection_reason')->nullable();
            $t->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['status', 'created_at']);
            $t->index('reference_normalized');
        });
        Schema::create('billing_payment_attempts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('billing_payment_id')->constrained()->restrictOnDelete();
            $t->string('action', 32);
            $t->text('note')->nullable();
            $t->foreignId('actor_user_id')->constrained('users')->restrictOnDelete();
            $t->timestamps();
        });
        Schema::create('billing_payment_verifications', function (Blueprint $t) {
            $t->id();
            $t->foreignId('billing_payment_id')->constrained()->restrictOnDelete();
            $t->foreignId('admin_user_id')->constrained('users')->restrictOnDelete();
            $t->string('decision', 16);
            $t->text('bank_evidence_reference')->nullable();
            $t->text('reason')->nullable();
            $t->unsignedBigInteger('verified_amount_minor')->nullable();
            $t->timestamp('verified_paid_at')->nullable();
            $t->timestamps();
        });
        Schema::create('billing_reconciliation_records', function (Blueprint $t) {
            $t->id();
            $t->foreignId('invoice_id')->constrained()->restrictOnDelete();
            $t->foreignId('billing_payment_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreignId('admin_user_id')->constrained('users')->restrictOnDelete();
            $t->string('result', 32);
            $t->text('note');
            $t->timestamps();
        });
        Schema::create('credit_notes', function (Blueprint $t) {
            $t->id();
            $t->string('number')->nullable()->unique();
            $t->foreignId('invoice_id')->constrained()->restrictOnDelete();
            $t->foreignId('merchant_user_id')->constrained('users')->restrictOnDelete();
            $t->foreignId('admin_user_id')->constrained('users')->restrictOnDelete();
            $t->unsignedBigInteger('amount_minor');
            $t->string('currency', 3)->default('INR');
            $t->string('external_refund_reference')->nullable()->unique();
            $t->text('reason');
            $t->timestamp('issued_at');
            $t->timestamps();
        });
        Schema::create('merchant_notifications', function (Blueprint $t) {
            $t->id();
            $t->foreignId('merchant_user_id')->constrained('users')->restrictOnDelete();
            $t->string('type', 64);
            $t->text('message');
            $t->timestamp('read_at')->nullable();
            $t->timestamps();
            $t->index(['merchant_user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        foreach (['invoices', 'billing_payments', 'billing_payment_verifications', 'billing_payment_attempts', 'billing_reconciliation_records', 'credit_notes', 'merchant_notifications'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new LogicException('Billing records exist; use a forward recovery migration instead of rollback.');
            }
        }
        foreach (['merchant_notifications', 'credit_notes', 'billing_reconciliation_records', 'billing_payment_verifications', 'billing_payment_attempts', 'billing_payments', 'invoice_items', 'invoices', 'billing_settings'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
