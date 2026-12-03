<?php

namespace App\Services\Billing;

use App\Models\BillingPayment;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class BillingPaymentService
{
    public function submit(User $merchant, Invoice $invoice, string $reference, string $paidAt, ?UploadedFile $receipt): BillingPayment
    {
        $normalized = strtoupper(trim($reference));
        if (! preg_match('/^[A-Z0-9-]{6,80}$/', $normalized)) {
            throw ValidationException::withMessages(['reference' => 'Use 6–80 letters, numbers or hyphens.']);
        }
        $path = null;
        try {
            return DB::transaction(function () use ($merchant, $invoice, $reference, $normalized, $paidAt, $receipt, &$path) {
                User::whereKey($merchant->id)->lockForUpdate()->firstOrFail();
                $invoice = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();
                abort_unless($invoice->merchant_user_id === $merchant->id, 404);
                if ($invoice->paymentWindowExpired()) {
                    throw ValidationException::withMessages(['invoice' => 'The payment window has ended. If you already paid, contact billing with your UTR.']);
                }
                if ($invoice->checkoutOrders()->exists()) {
                    throw ValidationException::withMessages(['invoice' => 'This invoice uses gateway payment verification.']);
                }
                if (! in_array($invoice->status, ['unpaid', 'overdue'], true)) {
                    throw ValidationException::withMessages(['invoice' => 'Invoice is not open for payment submission.']);
                }
                if (BillingPayment::where('reference_normalized', $normalized)->whereIn('status', ['pending_verification', 'verified'])->exists()) {
                    throw ValidationException::withMessages(['reference' => 'This payment reference is already under review or verified.']);
                }
                if ($receipt) {
                    $extension = match ($receipt->getMimeType()) {
                        'application/pdf' => 'pdf','image/jpeg' => 'jpg','image/png' => 'png', default => null
                    };
                    if (! $extension) {
                        throw ValidationException::withMessages(['receipt' => 'Unsupported receipt type.']);
                    }
                    $path = $receipt->storeAs('billing/receipts', Str::random(40).'.'.$extension, 'local');
                    if (! $path) {
                        throw ValidationException::withMessages(['receipt' => 'Receipt could not be stored.']);
                    }
                }
                $payment = $invoice->payments()->create(['merchant_user_id' => $merchant->id, 'status' => 'pending_verification', 'reference' => $reference, 'reference_normalized' => $normalized, 'active_reference' => $normalized, 'reported_paid_at' => $paidAt, 'receipt_path' => $path]);
                $payment->attempts()->create(['action' => 'submitted', 'actor_user_id' => $merchant->id, 'note' => 'Merchant reported an external payment; unverified']);
                $invoice->update(['status' => 'pending_verification']);

                return $payment;
            });
        } catch (UniqueConstraintViolationException $e) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw ValidationException::withMessages(['reference' => 'This payment reference is already under review or verified.']);
        } catch (Throwable $e) {
            if ($path) {
                Storage::disk('local')->delete($path);
            } throw $e;
        }
    }

    public function cancel(User $merchant, BillingPayment $payment): void
    {
        DB::transaction(function () use ($merchant, $payment) {
            User::whereKey($merchant->id)->lockForUpdate()->firstOrFail();
            $invoice = Invoice::whereKey($payment->invoice_id)->lockForUpdate()->firstOrFail();
            abort_unless($invoice->merchant_user_id === $merchant->id, 404);
            $payment = BillingPayment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($payment->status !== 'pending_verification') {
                throw ValidationException::withMessages(['payment' => 'Only pending submissions can be cancelled.']);
            }
            $payment->update(['status' => 'cancelled', 'active_reference' => null]);
            $payment->attempts()->create(['action' => 'cancelled', 'actor_user_id' => $merchant->id, 'note' => 'Merchant cancelled submission']);
            $invoice->update(['status' => 'unpaid']);
        });
    }
}
