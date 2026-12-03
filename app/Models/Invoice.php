<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class Invoice extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['tax_breakdown' => 'array', 'seller_snapshot' => 'array', 'buyer_snapshot' => 'array', 'manual_upi_payee' => 'array', 'manual_upi_account_id' => 'integer', 'issued_at' => UtcDateTime::class, 'due_at' => UtcDateTime::class, 'paid_at' => UtcDateTime::class];
    }

    protected static function booted(): void
    {
        static::updating(function (self $invoice) {
            if ($invoice->getRawOriginal('manual_upi_payee') !== null && $invoice->isDirty(['manual_upi_payee', 'manual_upi_account_id'])) {
                throw new LogicException('An invoice’s manual UPI recipient cannot be changed.');
            }
            if ($invoice->getRawOriginal('issued_at') === null && $invoice->isDirty('issued_at') && $invoice->issued_at !== null) {
                $totals = $invoice->items()->selectRaw('COUNT(*) as item_count, COALESCE(SUM(subtotal_minor),0) as subtotal, COALESCE(SUM(tax_minor),0) as tax, COALESCE(SUM(total_minor),0) as total')->first();
                if (! $totals || (int) $totals->item_count < 1
                    || (int) $totals->subtotal !== (int) $invoice->subtotal_minor
                    || (int) $totals->tax !== (int) $invoice->tax_minor
                    || (int) $totals->total !== (int) $invoice->total_minor
                    || (int) $invoice->total_minor !== (int) $invoice->subtotal_minor + (int) $invoice->tax_minor) {
                    throw new LogicException('Invoice item totals must match before issuance.');
                }
            }
            if ($invoice->getRawOriginal('issued_at') !== null) {
                foreach (['number', 'merchant_user_id', 'plan_id', 'plan_price_id', 'billing_interval', 'currency', 'subtotal_minor', 'tax_minor', 'total_minor', 'tax_breakdown', 'seller_snapshot', 'buyer_snapshot', 'issued_at', 'due_at'] as $field) {
                    if ($invoice->isDirty($field)) {
                        throw new LogicException('Issued invoice financial details are immutable.');
                    }
                }
            }
        });
        static::deleting(fn (self $invoice) => $invoice->issued_at === null || throw new LogicException('Issued invoices cannot be deleted.'));
    }

    public function scopeDueForManualExpiry(Builder $query): Builder
    {
        return $query->whereNotNull('manual_upi_account_id')->whereIn('status', ['unpaid', 'overdue'])
            ->whereNotNull('due_at')->where('due_at', '<=', now('UTC'));
    }

    public function paymentWindowExpired(): bool
    {
        return $this->status === 'expired' || ($this->manual_upi_account_id !== null
            && in_array($this->status, ['unpaid', 'overdue'], true)
            && $this->due_at && $this->due_at->lessThanOrEqualTo(now('UTC')));
    }

    public function displayStatus(): string
    {
        return $this->paymentWindowExpired() ? 'expired' : $this->status;
    }

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'merchant_user_id');
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function price(): BelongsTo
    {
        return $this->belongsTo(PlanPrice::class, 'plan_price_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }

    public function checkoutOrders(): HasMany
    {
        return $this->hasMany(Order::class, 'subscription_invoice_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(BillingPayment::class);
    }

    public function creditNotes(): HasMany
    {
        return $this->hasMany(CreditNote::class);
    }
}
