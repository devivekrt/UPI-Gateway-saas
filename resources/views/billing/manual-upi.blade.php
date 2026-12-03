@php($payee = $invoice->manual_upi_payee)
<div class="manual-upi">
    @if ($upiLink)
        <h3>Pay ₹{{ \App\Services\Billing\BillingMoney::display($invoice->total_minor) }} via UPI</h3>
        <img class="manual-upi-qr" src="{{ $qrImage }}" width="200" height="200" alt="Scan to pay this invoice with a UPI app">
        <p>{{ $payee['name'] }}<br><strong>{{ $payee['upi_id'] }}</strong></p>
        <a class="btn btn-secondary" href="{{ $upiLink }}">Open UPI app</a>
    @else
        <p class="billing-notice">This receiving account has changed or is unavailable. If you already paid {{ $payee['upi_id'] }}, submit your UTR below. For a new payment, contact billing.</p>
    @endif
    <form method="POST" action="{{ route('billing.payments.submit', $invoice) }}" enctype="multipart/form-data">
        @csrf
        <h3>Report your payment</h3>
        <p class="billing-muted">After paying, enter the UTR from your bank or UPI app. Your plan activates after an administrator verifies the credit.</p>
        <label for="billing-utr">Bank UTR / reference</label>
        <input class="input" id="billing-utr" name="reference" value="{{ old('reference') }}" required minlength="6" maxlength="80" pattern="[A-Za-z0-9\-]{6,80}">
        <label for="billing-paid-at">Payment date and time ({{ config('app.timezone') }})</label>
        <input class="input" id="billing-paid-at" name="paid_at" type="datetime-local" value="{{ old('paid_at') }}" required>
        <label for="billing-receipt">Receipt (optional)</label>
        <input id="billing-receipt" name="receipt" type="file" accept="image/jpeg,image/png,application/pdf" aria-describedby="receipt-help">
        <small id="receipt-help" class="billing-muted">PDF, JPG or PNG, up to 5 MB.</small>
        <button class="btn btn-primary" type="submit">Submit UTR for review</button>
    </form>
</div>
