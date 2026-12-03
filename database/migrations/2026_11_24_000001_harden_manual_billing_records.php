<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('billing_settings', function (Blueprint $table) {
            $table->string('contact_email')->nullable();
            $table->string('contact_phone', 40)->nullable();
        });
        Schema::table('billing_payment_verifications', function (Blueprint $table) {
            $table->string('evidence_source', 40)->nullable();
            $table->string('bank_record_locator', 255)->nullable();
            $table->string('receiving_account', 120)->nullable();
            $table->json('checklist')->nullable();
            $table->timestamp('verified_at')->nullable();
        });
        Schema::table('credit_notes', function (Blueprint $table) {
            $table->string('refund_status', 24)->default('unverified')->index();
            $table->timestamp('refund_record_date')->nullable();
            $table->string('refund_evidence_source', 40)->nullable();
            $table->string('refund_record_locator', 255)->nullable();
            $table->text('refund_verification_reason')->nullable();
            $table->foreignId('refund_verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('refund_verified_at')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('invoices')->exists() || DB::table('billing_payment_verifications')->exists() || DB::table('credit_notes')->exists()) {
            throw new LogicException('Financial verification history exists; use a forward recovery migration.');
        }
        Schema::table('credit_notes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('refund_verified_by');
            $table->dropIndex(['refund_status']);
            $table->dropColumn(['refund_status', 'refund_record_date', 'refund_evidence_source', 'refund_record_locator', 'refund_verification_reason', 'refund_verified_at']);
        });
        Schema::table('billing_payment_verifications', fn (Blueprint $table) => $table->dropColumn(['evidence_source', 'bank_record_locator', 'receiving_account', 'checklist', 'verified_at']));
        Schema::table('billing_settings', fn (Blueprint $table) => $table->dropColumn(['contact_email', 'contact_phone']));
    }
};
