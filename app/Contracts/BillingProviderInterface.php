<?php

namespace App\Contracts;

use App\Models\BillingPayment;
use App\Models\Invoice;

interface BillingProviderInterface
{
    public function createPaymentRequest(Invoice $invoice): array;

    public function fetchPaymentStatus(BillingPayment $payment): string;

    public function verifyPaymentAuthenticity(BillingPayment $payment, array $evidence): bool;

    public function processNotification(array $payload): array;

    public function handlePendingOrFailed(BillingPayment $payment): string;
}
