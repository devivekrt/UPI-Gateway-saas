@extends('layouts.app')
@php
    $hour = now()->hour;
    $greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
    $inr = fn ($v) => '₹'.number_format((float) $v, 2);
    $done = collect($checklist)->where(1, true)->count();
    $orderListRoute = $merchantPreview ? 'admin.merchants.orders' : 'orders.index';
    $orderFilters = array_filter(['merchant' => $merchantPreview, 'environment' => $environment]);
@endphp
@if ($merchantPreview)
    @section('back', route('admin.merchants'))
    @section('title', $dashboardOwner->displayName())
    @section('subtitle', 'Merchant dashboard · Read-only preview')
@else
    @section('title', $greeting.', '.Str::before($dashboardOwner->name, ' '))
    @section('subtitle', 'Here is what is happening with your payments today.')
@endif
@section('actions')
    <a href="{{ route($orderListRoute, $orderFilters) }}" class="btn btn-secondary">View orders</a>
    @if (! $merchantPreview && $environment === 'live' && ($dashboardOwner->isAdmin() || $dashboardOwner->approval_status === 'approved'))<a href="{{ route('orders.create') }}" class="btn btn-primary"><x-icon name="plus" class="w-4 h-4" /> Payment link</a>@endif
@endsection

@if (! $dashboardOwner->isAdmin())
    @push('head')
        <link rel="stylesheet" href="{{ asset('css/merchant-billing.css') }}">
    @endpush
@endif

@section('content')
@if (! $dashboardOwner->isAdmin())
@if ($renewalReminder)
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3 rounded-xl bg-amber-50 px-5 py-4 text-amber-900 ring-1 ring-amber-200">
        <strong>{{ $renewalReminder->message() }}</strong>
        @unless ($merchantPreview)
            <a href="{{ route('billing.index') }}" class="btn btn-secondary">Renew plan</a>
        @endunless
    </div>
@endif
@if ($dashboardOwner->approval_status === 'pending')
<div class="mb-6 rounded-xl bg-amber-50 px-5 py-4 text-amber-900 ring-1 ring-amber-200">
    <div class="font-semibold">Your account is awaiting approval</div>
    <p class="mt-1 text-sm">You can set up your payment account now. After approval, visit Billing to check your plan and payment options.</p>
</div>
@elseif ($dashboardOwner->approval_status === 'rejected')
<div class="mb-6 rounded-xl bg-red-50 px-5 py-4 text-red-900 ring-1 ring-red-200">
    <div class="font-semibold">Your signup was not approved</div>
    <p class="mt-1 text-sm">Contact the platform administrator if you believe this is a mistake.</p>
</div>
@endif
@php
    $awaitingApproval = $dashboardOwner->approval_status === 'pending';
    $trialEnd = $saasSubscription?->status === 'trialing' ? $saasSubscription->trial_ends_at : null;
    $accessEnd = $trialEnd ?? $dashboardOwner->subscription_ends_at;
@endphp
<section class="merchant-billing dashboard-plan mb-6" aria-labelledby="dashboard-plan-name">
    <div class="billing-panel dashboard-plan-card">
        <header class="dashboard-plan-identity">
            <p class="membership-label"><x-icon name="star" /> Your SaaS plan</p>
            <div class="billing-inline">
                <h2 id="dashboard-plan-name">{{ $saasPlan['name'] }}</h2>
                <x-billing-state :value="$saasStatus" />
            </div>
            <a class="dashboard-plan-link" href="{{ $merchantPreview ? route('admin.merchants.subscription', $orderFilters) : route('subscription') }}">Subscription details <x-icon name="arrow-right" /></a>
        </header>
        <dl class="dashboard-plan-metrics">
            <div>
                <dt><x-icon name="receipt" /> Live orders this month</dt>
                <dd>{{ number_format($monthOrders) }} <small>{{ $orderQuota === null ? '· No limit' : 'of '.number_format($orderQuota) }}</small></dd>
            </div>
            <div>
                <dt><x-icon name="qr" /> Active UPI account limit</dt>
                <dd>{{ $accountQuota === null ? 'Unlimited' : number_format($accountQuota) }}</dd>
            </div>
            <div>
                <dt><x-icon name="clock" /> {{ $awaitingApproval || ! $accessEnd ? 'Access period' : ($trialEnd ? 'Trial ends' : 'Access until') }}</dt>
                <dd>
                    @if ($awaitingApproval)
                        Awaiting approval
                    @elseif ($accessEnd)
                        <time datetime="{{ $accessEnd->toDateString() }}" @class(['billing-error' => $accessEnd->isPast()])>{{ $accessEnd->format('d M Y') }}</time>
                    @else
                        No expiry date
                    @endif
                </dd>
            </div>
        </dl>
    </div>
</section>
@endif
<div class="mb-6 flex items-center justify-between gap-4">
    <div class="inline-flex rounded-lg bg-slate-100 p-1 text-sm font-medium">
        <a href="?environment=live" class="rounded-md px-4 py-2 {{ $environment === 'live' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-500' }}">Live</a>
        <a href="?environment=sandbox" class="rounded-md px-4 py-2 {{ $environment === 'sandbox' ? 'bg-amber-400 text-amber-950 shadow-sm' : 'text-slate-500' }}">Sandbox · TEST</a>
    </div>
    @if ($environment === 'sandbox')
        <span class="rounded-full bg-amber-100 px-3 py-1 text-xs font-bold tracking-wide text-amber-800">SIMULATED DATA</span>
    @endif
</div>
@if ($stats['review_count'])
    <a href="{{ route($orderListRoute, $orderFilters + ['status' => 'review']) }}" class="mb-6 flex items-center gap-4 rounded-xl bg-sky-50 ring-1 ring-sky-200 px-5 py-4 hover:bg-sky-100/70 transition">
        <span class="grid place-items-center w-10 h-10 rounded-lg bg-sky-500 text-white shrink-0"><x-icon name="shield" class="w-5 h-5" /></span>
        <div class="flex-1">
            <div class="font-semibold text-sky-900">{{ $stats['review_count'] }} {{ Str::plural('payment', $stats['review_count']) }} waiting for your review</div>
            <div class="text-sm text-sky-800/80">Customers submitted UTRs. Match them with your bank/UPI app to approve.</div>
        </div>
        <x-icon name="arrow-right" class="w-5 h-5 text-sky-700" />
    </a>
@endif

{{-- Stats --}}
<div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4 mb-6">
    @foreach ([
        [$environment === 'sandbox' ? 'Simulated today' : 'Collected today', $inr($stats['today_amount']), $stats['today_count'].' '.Str::plural('payment', $stats['today_count']), 'banknotes', 'bg-emerald-50 text-emerald-600'],
        [$environment === 'sandbox' ? 'Total simulated' : 'Total collected', $inr($stats['total_amount']), $stats['paid_count'].' successful '.Str::plural('payment', $stats['paid_count']), 'chart', 'bg-brand-50 text-brand-600'],
        ['Pending orders', $stats['pending_count'], 'Waiting for customer payment', 'clock', 'bg-amber-50 text-amber-600'],
        ['Success rate', $stats['success_rate'] === null ? '—' : $stats['success_rate'].'%', 'Paid vs expired orders', 'check-circle', 'bg-sky-50 text-sky-600'],
    ] as [$label, $value, $hint, $icon, $tone])
        <div class="card p-5">
            <div class="flex items-center justify-between">
                <div class="text-sm font-medium text-slate-500">{{ $label }}</div>
                <div class="grid place-items-center w-9 h-9 rounded-lg {{ $tone }}"><x-icon :name="$icon" class="w-5 h-5" /></div>
            </div>
            <div class="mt-3 text-2xl font-bold tracking-tight text-slate-900">{{ $value }}</div>
            <div class="mt-1 text-xs text-slate-500">{{ $hint }}</div>
        </div>
    @endforeach
</div>

<div class="grid grid-cols-1 xl:grid-cols-3 gap-6 mb-6">
    {{-- 7-day chart --}}
    @if ($analyticsAccess)
    <div class="card xl:col-span-2">
        <div class="card-header">
            <div>
                <div class="card-title">{{ $environment === 'sandbox' ? 'Simulated payments' : 'Collections' }} · last 7 days</div>
                <div class="text-2xl font-bold tracking-tight text-slate-900 mt-1">{{ $inr($weekTotal) }}</div>
            </div>
        </div>
        @php $max = max($chart->max('amount'), 1); @endphp
        <div class="px-5 pt-6 pb-5">
            <div class="collections-chart flex items-end gap-3 h-48">
                @foreach ($chart as $day)
                    @php $h = $day['amount'] > 0 ? max(4, $day['amount'] / $max * 100) : 0; @endphp
                    <div class="group relative flex-1 h-full flex flex-col justify-end items-center">
                        <div class="absolute -top-1 left-1/2 -translate-x-1/2 -translate-y-full opacity-0 group-hover:opacity-100 transition pointer-events-none whitespace-nowrap rounded-md bg-slate-900 text-white text-xs px-2 py-1 z-10">
                            {{ $day['date'] }} · {{ $inr($day['amount']) }} · {{ $day['count'] }} paid
                        </div>
                        <div class="w-full max-w-12 rounded-t-md {{ $loop->last ? 'bg-brand-600' : 'bg-brand-200 group-hover:bg-brand-400' }} transition-all" style="height: {{ $h }}%"></div>
                        <div class="w-full max-w-12 h-px bg-slate-200"></div>
                    </div>
                @endforeach
            </div>
            <div class="flex gap-3 mt-2">
                @foreach ($chart as $day)
                    <div class="flex-1 text-center text-xs {{ $loop->last ? 'font-semibold text-slate-900' : 'text-slate-500' }}">{{ $loop->last ? 'Today' : $day['label'] }}</div>
                @endforeach
            </div>
        </div>
    </div>
    @else
    <div class="card xl:col-span-2 p-5">Analytics is not included in your current plan. Historical orders remain available.</div>
    @endif

    {{-- Setup checklist --}}
    <div class="card">
        <div class="card-header">
            <div class="card-title">Getting started</div>
            <span class="text-xs font-medium text-slate-500">{{ $done }}/{{ count($checklist) }} done</span>
        </div>
        <div class="px-5 pt-4">
            <div class="h-1.5 rounded-full bg-slate-100 overflow-hidden">
                <div class="h-full bg-emerald-500 rounded-full" style="width: {{ $done / count($checklist) * 100 }}%"></div>
            </div>
        </div>
        <ul class="p-3">
            @foreach ($checklist as [$label, $isDone, $url])
                @php $canOpen = ! $merchantPreview && ! $isDone && $url; @endphp
                <li>
                    <a @if ($canOpen) href="{{ $url }}" @endif class="flex items-center gap-3 rounded-lg px-2 py-2.5 {{ $canOpen ? 'hover:bg-slate-50' : '' }}">
                        @if ($isDone)
                            <span class="grid place-items-center w-6 h-6 rounded-full bg-emerald-500 text-white"><x-icon name="check" class="w-3.5 h-3.5" /></span>
                            <span class="text-sm text-slate-400 line-through">{{ $label }}</span>
                        @else
                            <span class="w-6 h-6 rounded-full ring-2 ring-inset ring-slate-300"></span>
                            <span class="text-sm font-medium text-slate-800 flex-1">{{ $label }}</span>
                            @if ($canOpen)<x-icon name="arrow-right" class="w-4 h-4 text-slate-400" />@endif
                        @endif
                    </a>
                </li>
            @endforeach
        </ul>
    </div>
</div>

{{-- Recent orders --}}
<div class="card overflow-hidden">
    <div class="card-header">
        <div class="card-title">Recent orders</div>
        <a href="{{ route($orderListRoute, $orderFilters) }}" class="text-sm font-medium text-brand-600 hover:text-brand-700 inline-flex items-center gap-1">View all <x-icon name="arrow-right" class="w-4 h-4" /></a>
    </div>
    @include('orders._table', ['orders' => $recentOrders])
</div>
@endsection
