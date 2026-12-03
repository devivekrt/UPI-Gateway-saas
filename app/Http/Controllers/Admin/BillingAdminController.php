<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAuditLog;
use App\Models\BillingPayment;
use App\Models\BillingSetting;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Services\Billing\BillingReconciliationService;
use App\Services\Billing\CreditNoteService;
use App\Services\Billing\InvoicePdf;
use App\Services\Billing\InvoiceService;
use App\Services\Billing\PaymentVerificationService;
use App\Services\Billing\SubscriptionCheckout;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class BillingAdminController extends Controller
{
    public function index(Request $request)
    {
        $invoices = Invoice::with('merchant', 'payments')->latest('id');
        if ($request->filled('status')) {
            $invoices->where('status', $request->string('status'));
        }
        if ($request->filled('merchant_id')) {
            $invoices->where('merchant_user_id', $request->integer('merchant_id'));
        }

        return view('admin.billing.index', ['invoices' => $invoices->paginate(25), 'pending' => BillingPayment::whereIn('status', ['pending_verification', 'requires_review'])->with('invoice', 'merchant')->latest('id')->limit(50)->get(), 'totalBilled' => Invoice::whereNotIn('status', ['draft', 'cancelled', 'expired'])->sum('total_minor'), 'verifiedCollections' => BillingPayment::where('status', 'verified')->sum('verified_amount_minor'), 'pendingAmount' => Invoice::where('status', 'pending_verification')->sum('total_minor'), 'overdueCount' => Invoice::where('status', 'overdue')->count(), 'rejectedCount' => BillingPayment::where('status', 'rejected')->count()]);
    }

    public function show(Invoice $invoice)
    {
        return view('admin.billing.show', ['invoice' => $invoice->load('merchant', 'plan', 'items', 'payments.verifications', 'payments.gatewayOrder', 'creditNotes', 'price')]);
    }

    public function pdf(Invoice $invoice, InvoicePdf $pdf)
    {
        return response($pdf->render($invoice), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$invoice->number.'.pdf"', 'Cache-Control' => 'private, no-store']);
    }

    public function settings(SubscriptionCheckout $checkout)
    {
        return view('admin.billing.settings', ['settings' => BillingSetting::findOrFail(1), 'receivingAccount' => $checkout->receivingAccount()]);
    }

    public function saveSettings(Request $request)
    {
        $data = $request->validate(['payment_instructions' => ['nullable', 'string', 'max:4000'], 'legal_name' => ['nullable', 'string', 'max:255'], 'legal_address' => ['nullable', 'string', 'max:2000'], 'contact_email' => ['nullable', 'email', 'max:255'], 'contact_phone' => ['nullable', 'string', 'max:40'], 'gstin' => ['nullable', 'string', 'regex:/^[0-9A-Z]{15}$/'], 'tax_mode' => ['required', Rule::in(['none', 'intra', 'inter'])], 'cgst_bps' => ['required', 'integer', 'min:0', 'max:10000'], 'sgst_bps' => ['required', 'integer', 'min:0', 'max:10000'], 'igst_bps' => ['required', 'integer', 'min:0', 'max:10000']]);
        if ($data['cgst_bps'] + $data['sgst_bps'] > 10000) {
            return back()->withErrors(['tax' => 'Combined tax rate cannot exceed 100%.']);
        }
        if ($data['tax_mode'] !== 'none' && (empty($data['legal_name']) || empty($data['gstin']))) {
            return back()->withErrors(['tax' => 'Seller legal name and GSTIN are required when tax is configured.']);
        }
        DB::transaction(function () use ($request, $data) {
            BillingSetting::whereKey(1)->lockForUpdate()->firstOrFail()->update($data);
            $this->audit($request, 'billing_settings_updated', 'billing_settings', 1, ['tax_mode' => $data['tax_mode']]);
        });

        return back()->with('status', 'Billing settings saved. Review tax treatment with an accountant before use.');
    }

    public function approve(Request $request, BillingPayment $payment, PaymentVerificationService $service)
    {
        $data = $request->validate(['bank_reference' => ['required', 'string', 'regex:/^[A-Za-z0-9-]{6,80}$/'], 'amount' => ['required', 'string', 'regex:/^\d+(?:\.\d{1,2})?$/'], 'paid_at' => ['required', 'date', 'before_or_equal:now'], 'reason' => ['required', 'string', 'min:10', 'max:500'], 'receiving_account' => ['required', 'string', 'min:4', 'max:120'], 'bank_record_locator' => ['required', 'string', 'min:6', 'max:255'], 'evidence_source' => ['required', Rule::in(['bank_statement'])], 'bank_record_checked' => ['required', 'accepted'], 'reference_checked' => ['required', 'accepted'], 'amount_checked' => ['required', 'accepted'], 'date_checked' => ['required', 'accepted'], 'receiving_account_checked' => ['required', 'accepted']]);
        $service->approve($payment, $request->user(), $data, (string) $request->ip());

        return back()->with('status', 'Bank-verified payment approved and subscription updated.');
    }

    public function reject(Request $request, BillingPayment $payment, PaymentVerificationService $service)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:500']]);
        $service->reject($payment, $request->user(), $data['reason'], (string) $request->ip());

        return back()->with('status', 'Payment report rejected.');
    }

    public function receipt(Request $request, BillingPayment $payment)
    {
        abort_unless($payment->receipt_path && Storage::disk('local')->exists($payment->receipt_path), 404);
        $this->audit($request, 'billing_receipt_downloaded', 'billing_payment', $payment->id, []);

        return Storage::disk('local')->download($payment->receipt_path, 'receipt-'.$payment->id.'.'.pathinfo($payment->receipt_path, PATHINFO_EXTENSION), ['Cache-Control' => 'private, no-store']);
    }

    public function reconcile(Request $request, Invoice $invoice, BillingReconciliationService $service)
    {
        $data = $request->validate(['result' => ['required', Rule::in(['matched', 'unmatched', 'needs_review'])], 'note' => ['required', 'string', 'min:10', 'max:500'], 'billing_payment_id' => ['nullable', 'integer']]);
        $service->record($invoice, $request->user(), $data['result'], $data['note'], $data['billing_payment_id'] ?? null, (string) $request->ip());

        return back()->with('status', 'Reconciliation note recorded.');
    }

    public function credit(Request $request, Invoice $invoice, CreditNoteService $service)
    {
        $data = $request->validate(['amount' => ['required', 'string', 'regex:/^\d+(?:\.\d{1,2})?$/'], 'external_refund_reference' => ['required', 'string', 'min:6', 'max:80'], 'reason' => ['required', 'string', 'min:10', 'max:500']]);
        $service->issue($invoice, $request->user(), $data['amount'], $data['external_refund_reference'], $data['reason'], (string) $request->ip());

        return back()->with('status', 'Credit note recorded as unverified. Confirm the actual refund against an independent bank or provider record.');
    }

    public function verifyRefund(Request $request, CreditNote $creditNote, CreditNoteService $service)
    {
        $data = $request->validate(['reference' => ['required', 'string', 'min:6', 'max:80'], 'amount' => ['required', 'string', 'regex:/^\d+(?:\.\d{1,2})?$/'], 'date' => ['required', 'date', 'before_or_equal:now'], 'record_locator' => ['required', 'string', 'min:6', 'max:255'], 'reason' => ['required', 'string', 'min:10', 'max:500'], 'source' => ['required', Rule::in(['bank_or_provider_record'])], 'record_checked' => ['required', 'accepted'], 'reference_checked' => ['required', 'accepted'], 'amount_checked' => ['required', 'accepted'], 'date_checked' => ['required', 'accepted']]);
        $service->verifyRefund($creditNote, $request->user(), $data, (string) $request->ip());

        return back()->with('status', 'Refund independently confirmed and recorded.');
    }

    public function cancelInvoice(Request $request, Invoice $invoice, InvoiceService $service)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:500']]);
        $service->cancel($invoice, $request->user(), $data['reason'], (string) $request->ip());

        return back()->with('status', 'Unpaid invoice cancelled.');
    }

    private function audit(Request $request, string $action, string $type, int $id, array $meta): void
    {
        AdminAuditLog::create(['admin_id' => $request->user()->id, 'action' => $action, 'subject_type' => $type, 'subject_id' => $id, 'meta' => $meta, 'ip' => $request->ip()]);
    }
}
