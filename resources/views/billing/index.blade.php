@extends('layouts.app')
@section('title', 'Billing')
@section('subtitle', 'Choose a subscription plan and track your invoices.')
@push('head')
    <link rel="stylesheet" href="{{ asset('css/merchant-billing.css') }}">
@endpush

@section('content')
<div class="merchant-billing">
    <section class="billing-panel billing-overview" aria-label="Current subscription">
        <div class="billing-inline">
            <span class="billing-icon"><x-icon name="star" /></span>
            <div><p class="billing-caption">Current subscription</p>
                <div class="billing-inline"><h2>{{ $accessStatus === 'awaiting_payment' ? 'No active plan' : ($subscription?->plan?->name ?? 'Legacy access') }}</h2><x-billing-state :value="$accessStatus" /></div>
            </div>
        </div>
        <div class="billing-inline">
            <div><p class="billing-caption">Access ends</p><strong>{{ ($subscription?->ends_at ?? auth()->user()->subscription_ends_at)?->format('d M Y') ?? 'No expiry' }}</strong></div>
            <a class="btn btn-secondary" href="{{ route('subscription') }}">View subscription <x-icon name="arrow-right" /></a>
        </div>
    </section>

    <section aria-labelledby="plans-heading">
        <div class="billing-section-title"><h2 id="plans-heading">Available plans</h2></div>
        @unless ($receiver)
            <p class="billing-notice"><x-icon name="clock" /><span>Subscription checkout is awaiting setup by the platform administrator.</span></p>
        @endunless
        <div class="billing-list">
            @forelse ($plans as $plan)
                <article class="billing-panel offer">
                    <header>
                        <h3>{{ $plan->name }}</h3>
                        @if ($plan->description)<p class="billing-muted">{{ $plan->description }}</p>@endif
                    </header>
                    <div class="price-grid">
                        @forelse ($plan->prices->sortBy('interval') as $price)
                            <form method="POST" action="{{ route('billing.invoices.request') }}" class="price-option">
                                @csrf
                                <input type="hidden" name="plan_id" value="{{ $plan->id }}">
                                <input type="hidden" name="interval" value="{{ $price->interval }}">
                                <p class="billing-caption">{{ ucfirst($price->interval) }}</p>
                                <strong class="billing-price">₹{{ \App\Services\Billing\BillingMoney::display($price->amount_minor) }}</strong>
                                <button type="submit" class="btn btn-primary" aria-label="Pay {{ $price->interval }} for {{ $plan->name }}" @disabled($price->amount_minor < 1 || ! $receiver)>Pay {{ $price->interval }} <x-icon name="arrow-right" /></button>
                            </form>
                        @empty
                            <p class="billing-muted">No billing intervals available.</p>
                        @endforelse
                    </div>
                </article>
            @empty
                <div class="billing-panel billing-empty">No subscription plans are available.</div>
            @endforelse
        </div>
        @if ($receiver && $plans->isNotEmpty())
            <p class="billing-footnote"><x-icon name="shield" />
                {{ $receiver->provider === 'manual' ? 'Pay via UPI and submit your bank UTR. Your plan activates after the administrator verifies the payment.' : 'Your subscription activates after the provider confirms payment.' }}
            </p>
        @endif
    </section>

    <section class="billing-panel" aria-labelledby="history-heading">
        <div class="billing-panel-heading"><h2 id="history-heading">Invoice history</h2></div>
        @if ($invoices->isEmpty())
            <p class="billing-empty">No invoices yet.</p>
        @else
            <div class="invoice-list">
                <div class="invoice-columns invoice-labels" aria-hidden="true"><span>Invoice</span><span>Billing interval</span><span>Status</span><span>Total</span></div>
                @foreach ($invoices as $invoice)
                    <a class="invoice-columns invoice-entry" href="{{ route('billing.show', $invoice) }}">
                        <span class="invoice-identity"><x-icon name="receipt" /><span><strong>{{ $invoice->number }}</strong>@if ($invoice->issued_at)<small>{{ $invoice->issued_at->format('d M Y') }}</small>@endif</span></span>
                        <span class="invoice-interval">{{ ucfirst($invoice->billing_interval) }}</span>
                        <span class="invoice-status"><x-billing-state :value="$invoice->displayStatus()" /></span>
                        <span class="invoice-total">₹{{ \App\Services\Billing\BillingMoney::display($invoice->total_minor) }} <x-icon name="arrow-right" /></span>
                    </a>
                @endforeach
            </div>
            @if ($invoices->hasPages())<div class="billing-pagination">{{ $invoices->links() }}</div>@endif
        @endif
    </section>

    @if ($notices->isNotEmpty())
        <section class="billing-panel">
            <div class="billing-panel-heading"><h2>Billing notices</h2></div>
            <ul>@foreach ($notices as $notice)<li class="billing-notice-item">{{ $notice->message }}</li>@endforeach</ul>
        </section>
    @endif
</div>
@endsection
