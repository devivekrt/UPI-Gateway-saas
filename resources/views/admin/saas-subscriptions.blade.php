@extends('layouts.app')
@section('title', 'Subscriptions')
@section('subtitle', 'Review merchant access, trial dates and subscription status.')

@section('content')
<div class="panel-stack">
    <section class="card table-panel" aria-label="Merchant subscriptions">
        <form method="GET" class="filter-bar">
            <label>Status<select name="status" class="input"><option value="">All statuses</option>
                @foreach (['trialing','active','past_due','cancelled','expired','suspended','legacy_grandfathered'] as $s)
                    <option value="{{ $s }}" @selected(request('status') === $s)>{{ ucfirst(str_replace('_', ' ', $s)) }}</option>
                @endforeach
            </select></label>
            <label>Plan<select name="plan_id" class="input"><option value="">All plans</option>
                @foreach ($plans as $plan)<option value="{{ $plan->id }}" @selected(request('plan_id') == $plan->id)>{{ $plan->name }}</option>@endforeach
            </select></label>
            <button class="btn btn-secondary">Filter</button>
        </form>
        @if ($subscriptions->isEmpty())
            <x-empty icon="clock" title="No subscriptions found" />
        @else
            <div class="overflow-x-auto"><table>
                <thead><tr><th class="th">Merchant</th><th class="th">Plan</th><th class="th">Status</th><th class="th">Trial ends</th></tr></thead>
                <tbody>@foreach ($subscriptions as $sub)
                    <tr><td class="td"><a class="record-link" href="{{ route('admin.saas.subscription', $sub->merchant) }}">{{ $sub->merchant->displayName() }}</a></td>
                        <td class="td">{{ $sub->plan->name }}</td><td class="td"><x-admin-state :value="$sub->status" /></td><td class="td">{{ $sub->trial_ends_at?->format('d M Y') ?? '—' }}</td></tr>
                @endforeach</tbody>
            </table></div>
        @endif
        @if ($subscriptions->hasPages())<div class="p-4">{{ $subscriptions->links() }}</div>@endif
    </section>
    @if ($unbackfilledLegacy->isNotEmpty())
        <section class="card table-panel">
            <div class="card-header"><h2 class="card-title">Legacy merchants awaiting review</h2></div>
            <div class="overflow-x-auto"><table>
                <thead><tr><th class="th">Merchant</th><th class="th">Email</th><th class="th">Access until</th></tr></thead>
                <tbody>@foreach ($unbackfilledLegacy as $merchant)
                    <tr><td class="td"><a class="record-link" href="{{ route('admin.saas.subscription', $merchant) }}">{{ $merchant->displayName() }}</a></td><td class="td">{{ $merchant->email }}</td><td class="td">{{ $merchant->subscription_ends_at?->format('d M Y') ?? 'No expiry' }}</td></tr>
                @endforeach</tbody>
            </table></div>
        </section>
    @endif
</div>
@endsection
