<?php

namespace App\Services\Billing;

use App\Models\AdminAuditLog;
use App\Models\BillingSetting;
use App\Models\Invoice;
use App\Models\PlanPrice;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InvoiceService
{
    public function cancel(Invoice $invoice, User $admin, string $reason, string $ip): void
    {
        abort_unless($admin->isAdmin(), 403);
        DB::transaction(function () use ($invoice, $admin, $reason, $ip) {
            $invoice = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            if (! in_array($invoice->status, ['unpaid', 'overdue'], true)) {
                throw ValidationException::withMessages(['invoice' => 'Only unpaid invoices can be cancelled.']);
            }
            $invoice->update(['status' => 'cancelled']);
            AdminAuditLog::create(['admin_id' => $admin->id, 'action' => 'billing_invoice_cancelled', 'subject_type' => 'invoice', 'subject_id' => $invoice->id, 'meta' => ['reason' => $reason], 'ip' => $ip]);
        });
    }

    public function issue(User $merchant, PlanPrice $price, bool $gatewayCheckout = false): Invoice
    {
        return DB::transaction(function () use ($merchant, $price, $gatewayCheckout) {
            $price = PlanPrice::with('plan')->whereKey($price->id)->lockForUpdate()->firstOrFail();
            if (! $price->is_current || ! $price->plan->is_active || ! in_array($price->interval, ['monthly', 'yearly'], true) || $price->amount_minor < 1) {
                throw ValidationException::withMessages(['plan' => 'This plan price is not available for manual billing.']);
            }
            $settings = BillingSetting::whereKey(1)->lockForUpdate()->firstOrFail();
            if (! filled(trim((string) $settings->legal_name)) || ! filled(trim((string) $settings->legal_address))
                || (! $gatewayCheckout && ! filled(trim((string) $settings->payment_instructions)))
                || ! filled(trim((string) $settings->contact_email))
                || ($settings->tax_mode !== 'none' && ! filled(trim((string) $settings->gstin)))) {
                throw ValidationException::withMessages(['billing' => 'Seller identity, address, contact email, payment instructions and applicable GSTIN must be configured before issuing paid invoices.']);
            }
            $tax = $this->taxBreakdown((int) $price->amount_minor, $settings);
            $total = (int) $price->amount_minor + array_sum($tax);
            $now = now('UTC');
            $invoice = Invoice::create([
                'merchant_user_id' => $merchant->id, 'plan_id' => $price->plan_id, 'plan_price_id' => $price->id,
                'billing_interval' => $price->interval, 'status' => 'draft', 'currency' => 'INR',
                'subtotal_minor' => $price->amount_minor, 'tax_minor' => array_sum($tax), 'total_minor' => $total,
                'tax_breakdown' => $tax,
                'seller_snapshot' => ['legal_name' => $settings->legal_name, 'legal_address' => $settings->legal_address, 'contact_email' => $settings->contact_email, 'contact_phone' => $settings->contact_phone, 'payment_instructions' => $gatewayCheckout ? 'Open this invoice in Billing for payment instructions.' : $settings->payment_instructions, 'gstin' => $settings->gstin, 'tax_mode' => $settings->tax_mode, 'cgst_bps' => (int) $settings->cgst_bps, 'sgst_bps' => (int) $settings->sgst_bps, 'igst_bps' => (int) $settings->igst_bps],
                'buyer_snapshot' => ['name' => $merchant->name, 'business_name' => $merchant->business_name, 'email' => $merchant->email],
                'due_at' => $now->copy()->addDays(7),
            ]);
            $invoice->items()->create(['description' => $price->plan->name.' '.$price->interval.' subscription', 'quantity' => 1, 'unit_amount_minor' => $price->amount_minor, 'subtotal_minor' => $price->amount_minor, 'tax_minor' => array_sum($tax), 'total_minor' => $total]);
            $invoice->update(['number' => sprintf('BILL-%s-%08d', $now->format('Y'), $invoice->id), 'status' => 'unpaid', 'issued_at' => $now]);

            return $invoice->load('items', 'plan');
        });
    }

    public function taxBreakdown(int $base, BillingSetting $settings): array
    {
        $mode = $settings->tax_mode;
        $rates = match ($mode) {
            'none' => [],
            'intra' => ['cgst' => (int) $settings->cgst_bps, 'sgst' => (int) $settings->sgst_bps],
            'inter' => ['igst' => (int) $settings->igst_bps],
            default => throw ValidationException::withMessages(['tax' => 'Invalid tax configuration.']),
        };
        if (array_sum($rates) > 10000 || min($rates ?: [0]) < 0) {
            throw ValidationException::withMessages(['tax' => 'Invalid tax rates.']);
        }
        $result = [];
        foreach ($rates as $component => $bps) {
            $result[$component] = intdiv($base * $bps + 5000, 10000);
        }

        return $result;
    }
}
