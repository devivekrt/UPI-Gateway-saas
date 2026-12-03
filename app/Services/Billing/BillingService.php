<?php

namespace App\Services\Billing;

use App\Models\Invoice;
use App\Models\PlanPrice;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BillingService
{
    public function __construct(private InvoiceService $invoices) {}

    public function requestInvoice(User $merchant, PlanPrice $price, bool $gatewayCheckout = false, bool $manualUpi = false): Invoice
    {
        return DB::transaction(function () use ($merchant, $price, $gatewayCheckout, $manualUpi) {
            $merchant = User::whereKey($merchant->id)->lockForUpdate()->firstOrFail();
            if ($merchant->isAdmin() || $merchant->approval_status !== 'approved') {
                throw ValidationException::withMessages(['subscription' => 'Merchant approval is required before billing.']);
            }
            $merchant->invoices()->where('plan_price_id', $price->id)->dueForManualExpiry()->update(['status' => 'expired']);
            $open = $merchant->invoices()->where('plan_price_id', $price->id)->whereIn('status', ['unpaid', 'pending_verification', 'overdue']);
            if ($manualUpi) {
                // Keep reports and gateway attempts attached to their original invoices.
                $open->where(fn ($q) => $q->where('status', 'pending_verification')->orWhereNull('due_at')
                    ->orWhere('due_at', '>', now('UTC'))->orWhereHas('checkoutOrders')
                    ->orWhereHas('payments', fn ($payments) => $payments->where('status', 'requires_review')));
            }
            if ($existing = $open->latest('id')->first()) {
                return $existing;
            }

            return $this->invoices->issue($merchant, $price, $gatewayCheckout);
        });
    }
}
