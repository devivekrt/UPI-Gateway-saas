<?php

namespace App\Services\Billing;

use App\Models\AdminAuditLog;
use App\Models\BillingPayment;
use App\Models\Invoice;
use App\Models\Subscription;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PaymentVerificationService
{
    public function approve(BillingPayment $payment, User $admin, array $evidence, string $ip): Subscription
    {
        abort_unless($admin->isAdmin(), 403);
        foreach (['bank_reference', 'amount', 'paid_at', 'receiving_account', 'bank_record_locator', 'reason'] as $field) {
            if (! filled(trim((string) ($evidence[$field] ?? '')))) {
                throw ValidationException::withMessages([$field => 'Independent bank-record evidence is required.']);
            }
        }
        if (($evidence['evidence_source'] ?? null) !== 'bank_statement'
            || ! filter_var($evidence['bank_record_checked'] ?? false, FILTER_VALIDATE_BOOLEAN)
            || ! filter_var($evidence['reference_checked'] ?? false, FILTER_VALIDATE_BOOLEAN)
            || ! filter_var($evidence['amount_checked'] ?? false, FILTER_VALIDATE_BOOLEAN)
            || ! filter_var($evidence['date_checked'] ?? false, FILTER_VALIDATE_BOOLEAN)
            || ! filter_var($evidence['receiving_account_checked'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            throw ValidationException::withMessages(['evidence' => 'Complete the independent bank statement checklist before approval.']);
        }
        $bankReference = strtoupper(trim($evidence['bank_reference']));
        $amount = $evidence['amount'];
        $paidAt = $evidence['paid_at'];
        $reason = $evidence['reason'];
        if (mb_strlen($reason) < 10 || mb_strlen($evidence['bank_record_locator']) < 6 || mb_strlen($evidence['receiving_account']) < 4
            || strtotime($paidAt) === false || strtotime($paidAt) > now()->timestamp) {
            throw ValidationException::withMessages(['evidence' => 'Record a valid bank date, receiving account, decision reason and statement locator.']);
        }

        return DB::transaction(function () use ($payment, $admin, $bankReference, $amount, $paidAt, $reason, $ip, $evidence) {
            $merchant = User::whereKey($payment->merchant_user_id)->lockForUpdate()->firstOrFail();
            $invoice = Invoice::whereKey($payment->invoice_id)->lockForUpdate()->firstOrFail();
            $payment = BillingPayment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if (strtoupper(trim($bankReference)) !== $payment->reference_normalized) {
                throw ValidationException::withMessages(['bank_reference' => 'Bank record reference does not match merchant submission.']);
            }
            $paise = BillingMoney::paise($amount);
            if ($paise !== (int) $invoice->total_minor) {
                throw ValidationException::withMessages(['amount' => 'Verified bank amount must exactly match the invoice total.']);
            }
            if ($payment->status === 'verified' && $invoice->status === 'paid') {
                return $merchant->subscriptions()->latest('id')->firstOrFail();
            }
            if ($payment->status !== 'pending_verification' || $invoice->status !== 'pending_verification') {
                throw ValidationException::withMessages(['payment' => 'Only a pending invoice payment can be approved.']);
            }
            if ($invoice->manual_upi_payee !== null) {
                if (! $merchant->is_active || $merchant->approval_status !== 'approved'
                    || $merchant->subscriptions()->latest('id')->value('status') === 'suspended') {
                    throw ValidationException::withMessages(['payment' => 'Resolve the merchant account status before activating this subscription.']);
                }
                $paidAt = CarbonImmutable::parse($paidAt, config('app.timezone'))->utc()->toDateTimeString();
            }
            if (BillingPayment::where('verified_reference', $payment->reference_normalized)->where('id', '!=', $payment->id)->exists()) {
                throw ValidationException::withMessages(['bank_reference' => 'Reference has already been approved.']);
            }
            $now = CarbonImmutable::now('UTC');
            $payment->update(['status' => 'verified', 'verified_reference' => $payment->reference_normalized, 'verified_amount_minor' => $paise, 'verified_paid_at' => $paidAt, 'verified_by' => $admin->id]);
            $payment->verifications()->create(['admin_user_id' => $admin->id, 'decision' => 'approved', 'bank_evidence_reference' => $bankReference, 'reason' => $reason, 'verified_amount_minor' => $paise, 'verified_paid_at' => $paidAt, 'evidence_source' => 'bank_statement', 'bank_record_locator' => $evidence['bank_record_locator'], 'receiving_account' => $evidence['receiving_account'], 'checklist' => json_encode(['bank_record_checked' => true, 'reference_checked' => true, 'amount_checked' => true, 'date_checked' => true, 'receiving_account_checked' => true]), 'verified_at' => $now]);
            $payment->attempts()->create(['action' => 'approved', 'actor_user_id' => $admin->id, 'note' => $reason]);
            $subscription = app(InvoiceSettlement::class)->activate($merchant, $invoice, $payment, $admin, 'manual_payment_verified', $reason);
            $this->audit($admin, 'billing_payment_approved', $payment->id, ['invoice_id' => $invoice->id, 'reason' => $reason, 'bank_reference' => $bankReference], $ip);

            return $subscription;
        });
    }

    public function reject(BillingPayment $payment, User $admin, string $reason, string $ip): void
    {
        abort_unless($admin->isAdmin(), 403);
        DB::transaction(function () use ($payment, $admin, $reason, $ip) {
            User::whereKey($payment->merchant_user_id)->lockForUpdate()->firstOrFail();
            $invoice = Invoice::whereKey($payment->invoice_id)->lockForUpdate()->firstOrFail();
            $payment = BillingPayment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($payment->status !== 'pending_verification') {
                throw ValidationException::withMessages(['payment' => 'Only pending submissions can be rejected.']);
            }
            $payment->update(['status' => 'rejected', 'active_reference' => null, 'rejection_reason' => $reason, 'verified_by' => $admin->id]);
            $payment->verifications()->create(['admin_user_id' => $admin->id, 'decision' => 'rejected', 'reason' => $reason]);
            $payment->attempts()->create(['action' => 'rejected', 'actor_user_id' => $admin->id, 'note' => $reason]);
            $invoice->update(['status' => 'unpaid']);
            DB::table('merchant_notifications')->insert(['merchant_user_id' => $payment->merchant_user_id, 'type' => 'billing_payment_rejected', 'message' => 'Payment report for invoice '.$invoice->number.' was rejected: '.$reason, 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
            $this->audit($admin, 'billing_payment_rejected', $payment->id, ['invoice_id' => $invoice->id, 'reason' => $reason], $ip);
        });
    }

    private function audit(User $admin, string $action, int $id, array $meta, string $ip): void
    {
        AdminAuditLog::create(['admin_id' => $admin->id, 'action' => $action, 'subject_type' => 'billing_payment', 'subject_id' => $id, 'meta' => $meta, 'ip' => $ip]);
    }
}
