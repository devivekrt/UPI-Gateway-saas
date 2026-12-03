@extends('layouts.app')
@section('title', $invoice->number)
@section('subtitle', 'Subscription invoice')
@section('back', route('billing.index'))
@section('actions')
    <a href="{{ route('billing.pdf', $invoice) }}" class="btn btn-secondary"><x-icon name="receipt" /> Download PDF</a>
@endsection
@push('head')
    <link rel="stylesheet" href="{{ asset('css/merchant-billing.css') }}">
@endpush

@section('content')
<div class="merchant-billing">
    <div class="statement-layout">
        <section class="billing-panel statement-summary" aria-labelledby="summary-heading">
            <h2 id="summary-heading">Payment summary</h2>
            <dl class="summary-fields">
                <div><dt>Status</dt><dd><x-billing-state :value="$invoice->displayStatus()" /></dd></div>
                <div><dt>Billing interval</dt><dd>{{ ucfirst($invoice->billing_interval) }}</dd></div>
                <div><dt>Issued</dt><dd>{{ $invoice->issued_at?->format('d M Y') ?? '—' }}</dd></div>
                <div><dt>Due date</dt><dd>{{ $invoice->due_at?->format('d M Y') ?? '—' }}</dd></div>
                @if ($invoice->paid_at)<div><dt>Paid on</dt><dd>{{ $invoice->paid_at->format('d M Y') }}</dd></div>@endif
            </dl>
            @if (in_array($invoice->displayStatus(), ['unpaid', 'overdue'], true))
                <div class="statement-checkout">
                    @if ($invoice->payments->contains('status', 'requires_review'))
                        <p class="billing-notice"><x-icon name="clock" /><span>Your provider payment is under review by the platform administrator.</span></p>
                    @elseif ($invoice->manual_upi_payee)
                        @include('billing.manual-upi')
                    @elseif ($receiver?->provider === 'manual' && ! $lastCheckout && $invoice->due_at?->lte(now('UTC')))
                        <p class="billing-notice">This invoice is past due. If you already paid, contact billing with your UTR. For a new payment, choose a plan in Billing.</p>
                    @elseif ($checkoutAvailable)
                        @if ($lastCheckout?->expires_at?->isPast())
                            <p class="billing-notice"><x-icon name="clock" /><span>If you already paid, wait for provider confirmation before starting another payment.</span></p>
                        @endif
                        <form method="POST" action="{{ route('billing.checkout', $invoice) }}">
                            @csrf
                            <button type="submit" class="btn btn-primary">{{ $receiver?->provider === 'manual' && ! $lastCheckout ? 'Continue to UPI payment' : 'Pay ₹'.\App\Services\Billing\BillingMoney::display($invoice->total_minor).' via gateway' }} <x-icon name="arrow-right" /></button>
                        </form>
                    @elseif ($lastCheckout)
                        <p class="billing-notice"><x-icon name="clock" /><span>This invoice has a gateway payment attempt. Contact billing to check its status before paying again.</span></p>
                    @else
                        <p class="billing-notice"><x-icon name="clock" /><span>Subscription checkout is awaiting setup by the platform administrator.</span></p>
                    @endif
                </div>
            @elseif ($invoice->paymentWindowExpired())
                <p class="billing-notice mt-4">The payment window has ended. If you already paid, contact billing with your UTR. Otherwise, choose a plan in Billing to get a new invoice.</p>
            @elseif ($invoice->displayStatus() === 'pending_verification')
                <p class="billing-notice mt-4"><x-icon name="clock" /><span>Your UTR is awaiting administrator verification. You can track it in Payment reports below.</span></p>
            @endif
        </section>

        <section class="billing-panel statement" aria-labelledby="details-heading">
            <div class="billing-panel-heading"><h2 id="details-heading">Invoice details</h2></div>
            <div class="statement-seller">
                <p class="billing-caption">Issued by</p>
                <strong>{{ $invoice->seller_snapshot['legal_name'] ?? 'Not recorded' }}</strong>
                <p>{{ $invoice->seller_snapshot['legal_address'] ?? '' }}</p>
                @if (!empty($invoice->seller_snapshot['contact_email']))<p>{{ $invoice->seller_snapshot['contact_email'] }}</p>@endif
                @if (!empty($invoice->seller_snapshot['gstin']))<p>GSTIN {{ $invoice->seller_snapshot['gstin'] }}</p>@endif
            </div>
            <div class="statement-items">
                <div class="statement-row statement-labels"><span>Item</span><span>Amount</span></div>
                @foreach ($invoice->items as $item)
                    <div class="statement-row"><span>{{ $item->description }}</span><strong>₹{{ \App\Services\Billing\BillingMoney::display($item->subtotal_minor) }}</strong></div>
                @endforeach
            </div>
            <dl class="statement-totals">
                <div><dt>Subtotal</dt><dd>₹{{ \App\Services\Billing\BillingMoney::display($invoice->subtotal_minor) }}</dd></div>
                @foreach ($invoice->tax_breakdown ?? [] as $key => $minor)
                    <div><dt>{{ strtoupper($key) }}</dt><dd>₹{{ \App\Services\Billing\BillingMoney::display($minor) }}</dd></div>
                @endforeach
                <div class="statement-total"><dt>Total</dt><dd>₹{{ \App\Services\Billing\BillingMoney::display($invoice->total_minor) }}</dd></div>
            </dl>
        </section>

    </div>

    <section class="billing-panel" aria-labelledby="reports-heading">
        <div class="billing-panel-heading"><h2 id="reports-heading">Payment reports</h2></div>
        @forelse ($invoice->payments as $payment)
            <article class="payment-report">
                <div class="billing-inline"><strong>{{ $payment->reference }}</strong><x-billing-state :value="$payment->status" /></div>
                @if ($payment->reported_paid_at)<p class="billing-muted">{{ $payment->reported_paid_at->format('d M Y, H:i') }} UTC</p>@endif
                @if ($payment->rejection_reason)<p class="billing-error">Rejected: {{ $payment->rejection_reason }}</p>@endif
                @if ($payment->receipt_path || $payment->status === 'pending_verification')
                    <div class="report-actions">
                        @if ($payment->receipt_path)
                            <a class="btn btn-secondary" href="{{ route('billing.payments.receipt', $payment) }}">Download receipt</a>
                        @endif
                        @if ($payment->status === 'pending_verification')
                            <form method="POST" action="{{ route('billing.payments.cancel', $payment) }}">
                                @csrf
                                <button type="submit" class="btn btn-secondary">Cancel report</button>
                            </form>
                        @endif
                    </div>
                @endif
            </article>
        @empty
            <p class="billing-empty">No payment reports.</p>
        @endforelse
    </section>
</div>
@endsection
