<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_reminder_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('merchant_user_id')->constrained('users')->cascadeOnDelete();
            $table->dateTime('deadline');
            $table->unsignedTinyInteger('days_before');
            $table->timestamp('sent_at')->nullable();
            $table->unique(['merchant_user_id', 'deadline', 'days_before'], 'merchant_renewal_window');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_reminder_deliveries');
    }
};
