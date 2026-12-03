<?php

namespace App\Services\Billing;

use App\Models\BillingPayment;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\PaymentAccount;
use App\Models\PlanPrice;
use App\Models\User;
use App\Services\OrderService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SubscriptionCheckout
{
    private function platformAdmin(): Builder
    {
        return User::where('role', 'admin')->where('is_active', true)->where('id', function ($query) {
            $query->select('user_id')->from('installation_guards')->where('name', 'primary_admin');
        });
    }

    public function receivingAccount(): ?PaymentAccount
    {
        return $this->defaultAccount($this->platformAdmin()->first());
    }

    private function defaultAccount(?User $admin): ?PaymentAccount
    {
        $account = $admin?->paymentAccounts()->where('is_default', true)->first();
        if ($account?->provider === 'manual' && $account->is_active && filled($account->upi_id) && filled($account->payee_name)) {
            return $account;
        }

        return $this->automaticAccountAvailable($account) ? $account : null;
    }

    private function automaticAccountAvailable(?PaymentAccount $account): bool
    {
        return $account && $account->is_active && $account->supportsStatusVerification()
            && $account->paymentEnvironment() === Order::LIVE
            && ($account->provider !== 'paytm_business' || config('gateway.enable_paytm_business', true));
    }

    public function canCollect(Order $order): bool
    {
        return $this->automaticAccountAvailable($order->paymentAccount)
            && $this->platformAdmin()->whereKey($order->user_id)->exists()
            && Invoice::whereKey($order->subscription_invoice_id)->whereIn('status', ['unpaid', 'overdue'])
                ->whereDoesntHave('payments', fn ($query) => $query->where('status', 'requires_review'))->exists();
    }

    public function start(User $payer, Invoice|PlanPrice $purchase): Invoice|Order
    {
        if ($purchase instanceof Invoice) {
            abort_unless($purchase->merchant_user_id === $payer->id, 404);
        }

        return DB::transaction(function () use ($payer, $purchase) {
            // Provider settlement also locks the receiving admin before the buying merchant.
            $admin = $this->platformAdmin()->lockForUpdate()->first();
            $merchant = User::whereKey($payer->id)->lockForUpdate()->firstOrFail();
            if ($merchant->isAdmin() || ! $merchant->is_active || $merchant->approval_status !== 'approved'
                || $merchant->subscriptions()->latest('id')->value('status') === 'suspended') {
                throw ValidationException::withMessages(['billing' => 'An active, approved merchant account is required for checkout.']);
            }
            $account = $this->defaultAccount($admin);
            $invoice = $purchase instanceof Invoice ? $purchase
                : app(BillingService::class)->requestInvoice($merchant, $purchase, true, $account?->provider === 'manual');
            $invoice = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            if (! in_array($invoice->status, ['unpaid', 'overdue'], true)) {
                return $invoice;
            }

            if ($invoice->manual_upi_payee !== null || $invoice->payments()->where('status', 'requires_review')->exists()) {
                return $invoice;
            }
            $previous = $invoice->checkoutOrders()->latest('id')->first();
            if ($previous?->isPending() && $previous->expires_at?->isFuture()) {
                if ($admin && $previous->user_id === $admin->id && $this->automaticAccountAvailable($previous->paymentAccount)) {
                    return $previous;
                }
                throw ValidationException::withMessages(['billing' => 'The receiving account for the current checkout is unavailable. Contact the administrator.']);
            }
            if (! $account) {
                throw ValidationException::withMessages(['billing' => 'Subscription checkout requires an active default Live payment account for the primary administrator.']);
            }
            if ($account->provider === 'manual') {
                if ($previous) {
                    throw ValidationException::withMessages(['billing' => 'This invoice already has a gateway payment attempt. Contact billing to check its status before paying again.']);
                }
                if ($invoice->due_at?->lte(now('UTC'))) {
                    throw ValidationException::withMessages(['billing' => 'This invoice is past due. Choose a plan in Billing for a new UPI invoice.']);
                }
                if ($account->daily_limit !== null) {
                    $account = $admin->paymentAccounts()->whereKey($account->id)->withUsageToday()->firstOrFail();
                    if (! $account->canAccept($invoice->total_minor / 100)) {
                        throw ValidationException::withMessages(['billing' => 'The receiving account has reached its daily collection limit for this amount.']);
                    }
                }
                $invoice->update([
                    'manual_upi_account_id' => $account->id,
                    'manual_upi_payee' => ['upi_id' => $account->upi_id, 'name' => $account->payee_name],
                ]);

                return $invoice;
            }
            $order = app(OrderService::class)->create($admin, [
                'amount' => BillingMoney::display($invoice->total_minor),
                'payment_account_id' => $account->id,
                'note' => 'Subscription invoice '.$invoice->number,
            ]);
            $order->forceFill(['subscription_invoice_id' => $invoice->id])->save();

            return $order;
        }, 3);
    }

    /** Called inside OrderService's successful, provider-verified payment transaction. */
    public function settle(Order $order): void
    {
        if ($order->environment !== Order::LIVE || $order->status !== Order::PAID || $order->verified_by !== 'provider'
            || ! $order->paymentAccount->supportsStatusVerification() || ! $order->paid_at) {
            throw new \LogicException('Expected a provider-confirmed Live subscription checkout.');
        }
        $invoice = Invoice::findOrFail($order->subscription_invoice_id);
        $merchant = User::whereKey($invoice->merchant_user_id)->lockForUpdate()->firstOrFail();
        $invoice = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();
        if (BillingPayment::where('gateway_order_id', $order->id)->exists()) {
            return;
        }

        $reference = strtoupper(trim((string) ($order->utr ?: $order->provider_txn_id)));
        if ($reference === '') {
            throw new \LogicException('Missing verified provider reference.');
        }
        if (strlen($reference) > 80) {
            $reference = 'GW-'.hash('sha256', $reference);
        }
        $amount = BillingMoney::paise($order->amount);
        $canActivate = $this->platformAdmin()->whereKey($order->user_id)->exists()
            && $merchant->is_active && $merchant->approval_status === 'approved'
            && $merchant->subscriptions()->latest('id')->value('status') !== 'suspended'
            && in_array($invoice->status, ['unpaid', 'overdue'], true)
            && $invoice->currency === 'INR' && $amount === (int) $invoice->total_minor
            && ! BillingPayment::where('active_reference', $reference)->orWhere('verified_reference', $reference)->exists();

        // Keep late or duplicate collections visible for reconciliation without extending access twice.
        $payment = $invoice->payments()->create([
            'merchant_user_id' => $merchant->id, 'gateway_order_id' => $order->id,
            'status' => $canActivate ? 'verified' : 'requires_review',
            'reference' => $reference, 'reference_normalized' => $reference,
            'active_reference' => $canActivate ? $reference : null, 'verified_reference' => $canActivate ? $reference : null,
            'reported_paid_at' => $order->paid_at, 'verified_paid_at' => $order->paid_at, 'verified_amount_minor' => $amount,
        ]);
        if ($canActivate) {
            app(InvoiceSettlement::class)->activate($merchant, $invoice, $payment, null, 'gateway_payment_verified',
                'Payment confirmed by '.$order->paymentAccount->providerLabel().' for order '.$order->order_no.'.');
        }
    }
}
