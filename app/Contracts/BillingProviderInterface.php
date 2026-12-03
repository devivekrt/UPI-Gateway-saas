<?php
namespace App\Contracts;
use App\Models\Invoice;
use App\Models\BillingPayment;
interface BillingProviderInterface
{
    public function createPaymentRequest(Invoice $invoice): array;
    public function fetchPaymentStatus(BillingPayment $payment): string;
    public function verifyPaymentAuthenticity(BillingPayment $payment, array $evidence): bool;
    public function processNotification(array $payload): array;
    public function handlePendingOrFailed(BillingPayment $payment): string;
}
