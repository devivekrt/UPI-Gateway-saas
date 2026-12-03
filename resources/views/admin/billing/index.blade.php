@extends('layouts.app')
@section('title', 'Billing overview')
@section('subtitle', 'Track invoices, collections and payment reports awaiting verification.')
@section('actions')
    <a class="btn btn-secondary" href="{{ route('admin.billing.settings') }}">Payment and tax settings</a>
@endsection
@section('content')
<div class="panel-stack">
    <dl class="card metrics">
        @foreach (['Billed' => $totalBilled, 'Verified' => $verifiedCollections, 'Pending' => $pendingAmount] as $label => $minor)
            <div class="metric"><dt>{{ $label }}</dt><dd>₹{{ \App\Services\Billing\BillingMoney::display((int) $minor) }}</dd></div>
        @endforeach
        <div class="metric"><dt>Overdue</dt><dd>{{ $overdueCount }}</dd></div>
        <div class="metric"><dt>Rejected</dt><dd>{{ $rejectedCount }}</dd></div>
    </dl>
    <section class="card table-panel">
        <div class="card-header"><h2 class="card-title">Pending verification</h2></div>
        @if ($pending->isEmpty())
            <x-empty icon="check-circle" title="No pending payments" />
        @else
            <div class="overflow-x-auto"><table>
                <thead><tr><th class="th">Invoice</th><th class="th">Merchant</th><th class="th">Reference</th><th class="th">Status</th></tr></thead>
                <tbody>@foreach ($pending as $payment)
                    <tr><td class="td"><a class="record-link" href="{{ route('admin.billing.show', $payment->invoice) }}">{{ $payment->invoice->number }}</a></td>
                        <td class="td">{{ $payment->merchant->displayName() }}</td><td class="td">{{ $payment->reference }}</td><td class="td"><x-admin-state :value="$payment->status" /></td></tr>
                @endforeach</tbody>
            </table></div>
        @endif
    </section>
    <section class="card table-panel">
        <div class="card-header"><h2 class="card-title">Invoices</h2></div>
        <form method="GET" class="filter-bar">
            <label>Status<select name="status" class="input"><option value="">All statuses</option>
                @foreach (['unpaid','pending_verification','paid','overdue','expired','cancelled','refunded'] as $s)
                    <option value="{{ $s }}" @selected(request('status') === $s)>{{ ucfirst(str_replace('_', ' ', $s)) }}</option>
                @endforeach
            </select></label>
            <label>Merchant ID<input class="input" type="number" name="merchant_id" value="{{ request('merchant_id') }}"></label>
            <button class="btn btn-secondary">Filter</button>
        </form>
        @if ($invoices->isEmpty())
            <x-empty icon="receipt" title="No invoices found" />
        @else
            <div class="overflow-x-auto"><table>
                <thead><tr><th class="th">Invoice</th><th class="th">Merchant</th><th class="th">Total</th><th class="th">Status</th></tr></thead>
                <tbody>@foreach ($invoices as $invoice)
                    <tr><td class="td"><a class="record-link" href="{{ route('admin.billing.show', $invoice) }}">{{ $invoice->number }}</a></td><td class="td">{{ $invoice->merchant->displayName() }}</td>
                        <td class="td">₹{{ \App\Services\Billing\BillingMoney::display($invoice->total_minor) }}</td><td class="td"><x-admin-state :value="$invoice->status" /></td></tr>
                @endforeach</tbody>
            </table></div>
        @endif
        @if ($invoices->hasPages())<div class="p-4">{{ $invoices->links() }}</div>@endif
    </section>
</div>
@endsection
