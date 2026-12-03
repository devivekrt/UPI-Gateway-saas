<?php

namespace App\Services\Billing;

use App\Models\BillingPayment;
use App\Models\Invoice;
use App\Models\Subscription;
use App\Models\User;
use App\Services\SubscriptionManager;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class InvoiceSettlement
{
    /** The caller holds the merchant and invoice locks and has verified the payment. */
    public function activate(User $merchant, Invoice $invoice, BillingPayment $payment, ?User $actor, string $event, string $reason): Subscription
    {
        $now = CarbonImmutable::now('UTC');
        $subscription = $merchant->subscriptions()->latest('id')->lockForUpdate()->first();
        $from = $subscription?->status;
        if (! $subscription) {
            $subscription = $merchant->subscriptions()->make(['starts_at' => $now]);
        }
        $base = $from === 'active' && $subscription->ends_at?->greaterThan($now) ? $subscription->ends_at : $now;
        $end = $invoice->billing_interval === 'yearly' ? $base->addYearNoOverflow() : $base->addMonthNoOverflow();
        $subscription->fill([
            'plan_id' => $invoice->plan_id, 'plan_price_id' => $invoice->plan_price_id,
            'billing_interval' => $invoice->billing_interval, 'status' => 'active',
            'starts_at' => $subscription->starts_at ?? $now, 'ends_at' => $end,
            'grace_ends_at' => null, 'cancelled_at' => null,
        ]);
        $subscription->version = ($subscription->version ?? 0) + 1;
        $subscription->save();
        $merchant->update(['subscription_ends_at' => $end]);
        $invoice->update(['status' => 'paid', 'paid_at' => $now]);
        app(SubscriptionManager::class)->event($subscription, $actor, $event, $from, $reason, [
            'invoice_id' => $invoice->id, 'payment_id' => $payment->id, 'period_end' => $end->toIso8601String(),
        ]);
        DB::table('merchant_notifications')->insert([
            'merchant_user_id' => $merchant->id, 'type' => 'billing_payment_approved',
            'message' => 'Payment verified for invoice '.$invoice->number.'. Subscription active until '.$end->format('Y-m-d').'.',
            'created_at' => $now, 'updated_at' => $now,
        ]);

        return $subscription;
    }
}
