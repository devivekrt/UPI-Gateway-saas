<?php

namespace App\Services\Billing;

use App\Contracts\BillingProviderInterface;
use App\Models\BillingPayment;
use App\Models\Invoice;
use LogicException;

class ManualBillingProvider implements BillingProviderInterface
{
    public function createPaymentRequest(Invoice $invoice): array
    {
        return ['method' => 'manual', 'instructions' => $invoice->seller_snapshot['payment_instructions'] ?? null, 'amount_minor' => $invoice->total_minor, 'currency' => 'INR'];
    }

    public function fetchPaymentStatus(BillingPayment $payment): string
    {
        return $payment->status;
    }

    public function verifyPaymentAuthenticity(BillingPayment $payment, array $evidence): bool
    {
        return false;
    }

    public function processNotification(array $payload): array
    {
        throw new LogicException('Manual billing has no trusted automatic notification.');
    }

    public function handlePendingOrFailed(BillingPayment $payment): string
    {
        return $payment->status;
    }
}
