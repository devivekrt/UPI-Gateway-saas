<?php

namespace App\Services\Billing;

use App\Models\AdminAuditLog;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class BillingReconciliationService
{
    public function markOverdue(): int
    {
        return Invoice::where('status', 'unpaid')->where('due_at', '<', now('UTC'))->update(['status' => 'overdue', 'updated_at' => now('UTC')]);
    }

    public function record(Invoice $invoice, User $admin, string $result, string $note, ?int $paymentId, string $ip): void
    {
        abort_unless($admin->isAdmin(), 403);
        DB::transaction(function () use ($invoice, $admin, $result, $note, $paymentId, $ip) {
            $invoice = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            if ($paymentId !== null) {
                abort_unless($invoice->payments()->whereKey($paymentId)->exists(), 422);
            }
            DB::table('billing_reconciliation_records')->insert(['invoice_id' => $invoice->id, 'billing_payment_id' => $paymentId, 'admin_user_id' => $admin->id, 'result' => $result, 'note' => $note, 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
            AdminAuditLog::create(['admin_id' => $admin->id, 'action' => 'billing_reconciled', 'subject_type' => 'invoice', 'subject_id' => $invoice->id, 'meta' => ['result' => $result, 'note' => $note, 'payment_id' => $paymentId], 'ip' => $ip]);
        });
    }
}
