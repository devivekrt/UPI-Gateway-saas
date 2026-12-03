<?php

namespace App\Services\Billing;

use App\Models\AdminAuditLog;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreditNoteService
{
    public function issue(Invoice $invoice, User $admin, string $amount, string $externalRefundReference, string $reason, string $ip): CreditNote
    {
        abort_unless($admin->isAdmin(), 403);

        return DB::transaction(function () use ($invoice, $admin, $amount, $externalRefundReference, $reason, $ip) {
            $invoice = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            if (! in_array($invoice->status, ['paid', 'refunded'], true)) {
                throw ValidationException::withMessages(['invoice' => 'Only paid invoices can receive a credit note.']);
            }
            $minor = BillingMoney::paise($amount);
            $credited = (int) $invoice->creditNotes()->sum('amount_minor');
            if ($minor < 1 || $minor > $invoice->total_minor - $credited) {
                throw ValidationException::withMessages(['amount' => 'Credit exceeds remaining invoice amount.']);
            }
            if (CreditNote::where('external_refund_reference', $externalRefundReference)->exists()) {
                throw ValidationException::withMessages(['external_refund_reference' => 'Refund reference already recorded.']);
            }
            $note = $invoice->creditNotes()->create(['merchant_user_id' => $invoice->merchant_user_id, 'admin_user_id' => $admin->id, 'amount_minor' => $minor, 'currency' => 'INR', 'external_refund_reference' => $externalRefundReference, 'reason' => $reason, 'issued_at' => now('UTC'), 'refund_status' => 'unverified']);
            $note->update(['number' => sprintf('CN-%s-%08d', now('UTC')->format('Y'), $note->id)]);
            AdminAuditLog::create(['admin_id' => $admin->id, 'action' => 'billing_credit_note_issued', 'subject_type' => 'credit_note', 'subject_id' => $note->id, 'meta' => ['invoice_id' => $invoice->id, 'amount_minor' => $minor, 'reason' => $reason, 'external_refund_reference' => $externalRefundReference], 'ip' => $ip]);

            return $note;
        });
    }

    public function verifyRefund(CreditNote $creditNote, User $admin, array $evidence, string $ip): CreditNote
    {
        abort_unless($admin->isAdmin(), 403);
        foreach (['reference', 'amount', 'date', 'record_locator', 'reason'] as $field) {
            if (! filled(trim((string) ($evidence[$field] ?? '')))) {
                throw ValidationException::withMessages([$field => 'Independent refund record evidence is required.']);
            }
        }
        if (($evidence['source'] ?? null) !== 'bank_or_provider_record'
            || ! filter_var($evidence['record_checked'] ?? false, FILTER_VALIDATE_BOOLEAN)
            || ! filter_var($evidence['reference_checked'] ?? false, FILTER_VALIDATE_BOOLEAN)
            || ! filter_var($evidence['amount_checked'] ?? false, FILTER_VALIDATE_BOOLEAN)
            || ! filter_var($evidence['date_checked'] ?? false, FILTER_VALIDATE_BOOLEAN)
            || mb_strlen($evidence['record_locator']) < 6 || mb_strlen($evidence['reason']) < 10) {
            throw ValidationException::withMessages(['evidence' => 'Complete the independent refund record checklist and reason.']);
        }
        if (strtotime($evidence['date']) === false || strtotime($evidence['date']) > now()->timestamp) {
            throw ValidationException::withMessages(['date' => 'Refund record date must be valid and not in the future.']);
        }

        return DB::transaction(function () use ($creditNote, $admin, $evidence, $ip) {
            $invoice = Invoice::whereKey($creditNote->invoice_id)->lockForUpdate()->firstOrFail();
            $note = CreditNote::whereKey($creditNote->id)->lockForUpdate()->firstOrFail();
            if (strtoupper(trim($evidence['reference'])) !== strtoupper(trim($note->external_refund_reference))
                || BillingMoney::paise($evidence['amount']) !== (int) $note->amount_minor) {
                throw ValidationException::withMessages(['refund' => 'Refund record reference and exact amount must match the credit note.']);
            }
            if ($note->refund_status === 'verified') {
                return $note;
            }
            if ($note->refund_status !== 'unverified') {
                throw ValidationException::withMessages(['refund' => 'Only unverified refunds can be confirmed.']);
            }
            $note->update(['refund_status' => 'verified', 'refund_record_date' => $evidence['date'], 'refund_evidence_source' => 'bank_or_provider_record', 'refund_record_locator' => $evidence['record_locator'], 'refund_verification_reason' => $evidence['reason'], 'refund_verified_by' => $admin->id, 'refund_verified_at' => now('UTC')]);
            if ((int) $invoice->creditNotes()->where('refund_status', 'verified')->sum('amount_minor') === (int) $invoice->total_minor) {
                $invoice->update(['status' => 'refunded']);
            }
            AdminAuditLog::create(['admin_id' => $admin->id, 'action' => 'billing_refund_verified', 'subject_type' => 'credit_note', 'subject_id' => $note->id, 'meta' => ['invoice_id' => $invoice->id, 'amount_minor' => $note->amount_minor, 'record_locator' => $evidence['record_locator'], 'reason' => $evidence['reason']], 'ip' => $ip]);

            return $note;
        });
    }
}
