<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('subscription_ends_at')->nullable();
            $table->string('approval_status', 16)->default('approved')->index();
            $table->timestamp('approved_at')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('users')->whereNotNull('subscription_ends_at')->orWhereNotNull('approved_at')->orWhere('approval_status', '!=', 'approved')->exists()
            || (Schema::hasTable('subscriptions') && DB::table('subscriptions')->exists())) {
            throw new LogicException('Merchant access or subscription records exist; use a forward recovery migration.');
        }
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['approval_status']);
            $table->dropColumn(['subscription_ends_at', 'approval_status', 'approved_at']);
        });
    }
};
