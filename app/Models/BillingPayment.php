<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BillingPayment extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['reported_paid_at' => UtcDateTime::class, 'verified_paid_at' => UtcDateTime::class];
    }

    public function gatewayOrder(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'gateway_order_id');
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'merchant_user_id');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(BillingPaymentAttempt::class);
    }

    public function verifications(): HasMany
    {
        return $this->hasMany(BillingPaymentVerification::class);
    }
}
