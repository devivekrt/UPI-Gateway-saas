@extends('layouts.app')

@php
    $editPlan = $plans->firstWhere('id', request()->integer('edit'));
    $creating = request()->boolean('create');
    $editing = $creating || $editPlan !== null;
    $limits = [
        'monthly_orders' => 'Monthly orders',
        'active_accounts' => 'Active UPI accounts',
        'api_requests_per_minute' => 'API requests per minute',
        'webhook_history_days' => 'Webhook history (days)',
        'team_members' => 'Team members',
    ];
@endphp

@section('title', $creating ? 'Create plan' : ($editPlan ? 'Edit plan' : 'Plans'))
@if ($editing)
    @section('back', route('admin.saas.plans'))
@else
    @section('subtitle', 'Manage pricing, usage limits and access for merchant subscriptions.')
    @section('actions')
        <a class="btn btn-primary" href="{{ route('admin.saas.plans', ['create' => 1]) }}"><x-icon name="plus" class="w-4 h-4" /> Create plan</a>
    @endsection
@endif

@section('content')
@if ($editing)
    @include('admin.plan-form', ['plan' => $creating ? null : $editPlan])
@else
    <div class="section-caption"><h2>Plan catalog</h2><span class="count-pill">{{ $plans->count() }}</span></div>
    <div class="panel-stack">
        @forelse ($plans as $plan)
            <article class="catalog-card">
                <div class="plan-summary">
                    <div class="plan-topline">
                        <span class="plan-icon"><x-icon name="star" class="w-5 h-5" /></span>
                        <x-admin-state :value="$plan->is_active ? 'active' : 'inactive'" />
                    </div>
                    <h3>{{ $plan->name }}</h3>
                    @if ($plan->description)<p class="plan-description">{{ $plan->description }}</p>@endif
                    <dl class="plan-prices">
                        @foreach (['monthly', 'yearly'] as $interval)
                            @php $price = $plan->prices->where('is_current', true)->firstWhere('interval', $interval); @endphp
                            <div><dt>{{ ucfirst($interval) }}</dt><dd>{{ $price ? '₹'.\App\Services\Billing\BillingMoney::display($price->amount_minor) : 'Unset' }}</dd></div>
                        @endforeach
                    </dl>
                </div>
                <div class="plan-access">
                    <div class="section-caption"><h4>Usage limits</h4></div>
                    <dl class="limit-grid">
                        @foreach ($limits as $key => $label)
                            <div><dt>{{ $label }}</dt><dd>{{ $plan->limit($key) ?? (in_array($key, ['monthly_orders', 'active_accounts']) ? 'Unlimited' : '—') }}</dd></div>
                        @endforeach
                    </dl>
                    <div class="feature-list" aria-label="Plan features">
                        @foreach (['trial_eligible' => 'Trial', 'analytics' => 'Analytics', 'sandbox' => 'Sandbox'] as $key => $label)
                            @php $enabled = $key === 'trial_eligible' ? $plan->trial_eligible : $plan->limit($key); @endphp
                            <span @class(['feature-tag', 'enabled' => $enabled])><x-icon :name="$enabled ? 'check' : 'x'" class="w-4 h-4" />{{ $label }}<span class="sr-only">{{ $enabled ? ' enabled' : ' disabled' }}</span></span>
                        @endforeach
                    </div>
                </div>
                <footer class="catalog-footer">
                    <span>Slug <code>{{ $plan->slug }}</code></span>
                    <a class="btn btn-secondary btn-sm" href="{{ route('admin.saas.plans', ['edit' => $plan->id]) }}" aria-label="Edit plan {{ $plan->name }}">Edit plan <x-icon name="arrow-right" class="w-4 h-4" /></a>
                </footer>
            </article>
        @empty
            <div class="card"><x-empty icon="star" title="No plans yet" text="Create a plan to set merchant pricing and access." /></div>
        @endforelse
    </div>
@endif
@endsection
