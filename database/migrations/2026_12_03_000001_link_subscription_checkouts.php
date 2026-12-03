<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('subscription_invoice_id')->nullable()->constrained('invoices')->restrictOnDelete();
        });
        Schema::table('billing_payments', function (Blueprint $table) {
            $table->foreignId('gateway_order_id')->nullable()->unique()->constrained('orders')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('orders')->whereNotNull('subscription_invoice_id')->exists()) {
            throw new LogicException('Subscription checkout records exist. Keep their invoice links intact.');
        }
        Schema::table('billing_payments', function (Blueprint $table) {
            $table->dropForeign(['gateway_order_id']);
            $table->dropUnique(['gateway_order_id']);
            $table->dropColumn('gateway_order_id');
        });
        Schema::table('orders', fn (Blueprint $table) => $table->dropConstrainedForeignId('subscription_invoice_id'));
    }
};
