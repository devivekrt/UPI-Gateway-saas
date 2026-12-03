@extends('layouts.app')
@section('title', $merchant->displayName().' subscription')
@section('back', route('admin.saas.subscriptions'))
@section('content')
<div class="panel-stack editor">
    <section class="card">
        <div class="card-header"><h2 class="card-title">Current access</h2>
            @if ($subscription)<x-admin-state :value="$subscription->status" />@else<span>Legacy access, not yet backfilled</span>@endif
        </div>
        <dl class="facts">
            <div><dt>Plan</dt><dd>{{ $subscription?->plan?->name ?? 'Full access' }}</dd></div>
            <div><dt>Trial ends</dt><dd>{{ $subscription?->trial_ends_at?->format('d M Y H:i') ?? '—' }}</dd></div>
            <div><dt>Ends</dt><dd>{{ $subscription?->ends_at?->format('d M Y H:i') ?? 'No expiry' }}</dd></div>
        </dl>
    </section>
    <form method="POST" action="{{ route('admin.saas.subscription.change', $merchant) }}" class="card editor">
        @csrf
        <fieldset><legend>Change subscription</legend><div class="field-grid">
            <label>Action<select name="action" class="input">
                @foreach (['activate','suspend','cancel','extend','plan','past_due'] as $action)<option value="{{ $action }}" @selected(old('action') === $action)>{{ ucfirst(str_replace('_',' ',$action)) }}</option>@endforeach
            </select></label>
            <label>Plan<select name="plan_id" class="input"><option value="">Keep current</option>
                @foreach ($plans as $plan)<option value="{{ $plan->id }}" @selected(old('plan_id') == $plan->id)>{{ $plan->name }}</option>@endforeach
            </select></label>
            <label>End or grace date (UTC)<input type="datetime-local" name="ends_at" class="input" value="{{ old('ends_at') }}"></label>
            <label class="wide">Reason<textarea name="reason" required minlength="10" class="input">{{ old('reason') }}</textarea></label>
        </div></fieldset>
        <div class="editor-actions"><button class="btn btn-primary">Apply change</button></div>
    </form>
    <section class="card table-panel">
        <div class="card-header"><h2 class="card-title">History</h2></div>
        @if ($subscription?->events->isNotEmpty())
            <div class="overflow-x-auto"><table>
                <thead><tr><th class="th">Date</th><th class="th">Event</th><th class="th">Reason</th></tr></thead>
                <tbody>@foreach ($subscription->events as $event)
                    <tr><td class="td">{{ $event->created_at }}</td><td class="td">{{ ucfirst(str_replace('_', ' ', $event->event_type)) }}</td><td class="td">{{ $event->reason }}</td></tr>
                @endforeach</tbody>
            </table></div>
        @else
            <x-empty icon="clock" title="No subscription history yet" />
        @endif
    </section>
</div>
@endsection
