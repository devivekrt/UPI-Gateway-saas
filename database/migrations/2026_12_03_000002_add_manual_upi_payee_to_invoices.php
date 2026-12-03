<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->foreignId('manual_upi_account_id')->nullable()->constrained('payment_accounts')->restrictOnDelete();
            $table->json('manual_upi_payee')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('invoices')->whereNotNull('manual_upi_payee')->exists()) {
            throw new LogicException('Manual UPI invoice payment instructions are in use.');
        }

        Schema::table('invoices', function (Blueprint $table) {
            $table->dropConstrainedForeignId('manual_upi_account_id');
            $table->dropColumn('manual_upi_payee');
        });
    }
};
