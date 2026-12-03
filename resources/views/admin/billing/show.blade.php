@extends('layouts.app')
@section('title', $invoice->number)
@section('back', route('admin.billing.index'))
@section('actions')
    <a class="btn btn-secondary" href="{{ route('admin.billing.pdf', $invoice) }}">Download invoice PDF</a>
@endsection
@section('content')
<div class="panel-stack editor invoice-detail">
    <section class="card">
        <div class="card-header"><h2 class="card-title">Invoice details</h2><x-admin-state :value="$invoice->status" /></div>
        <dl class="facts">
            <div><dt>Merchant</dt><dd>{{ $invoice->merchant->displayName() }}</dd></div>
            <div><dt>Invoice total</dt><dd>₹{{ \App\Services\Billing\BillingMoney::display($invoice->total_minor) }}</dd></div>
            @if ($payee = $invoice->manual_upi_payee)
                <div><dt>Invoice UPI recipient</dt><dd>{{ $payee['name'] }} · {{ $payee['upi_id'] }}</dd></div>
            @endif
            <div><dt>Plan</dt><dd>{{ $invoice->plan->name }}</dd></div>
            <div><dt>Billing interval</dt><dd>{{ ucfirst($invoice->billing_interval) }}</dd></div>
        </dl>
    </section>
    @foreach ($invoice->payments as $payment)
        <section class="card p-5">
            <div class="section-caption"><h2>{{ $payment->reference }}</h2><x-admin-state :value="$payment->status" /></div>
            @if ($payment->gatewayOrder)
                <p>Provider-confirmed payment · {{ $payment->verified_paid_at }} · <a class="record-link" href="{{ route('admin.transactions.show', $payment->gatewayOrder) }}">Inspect gateway order</a></p>
                @if ($payment->status === 'requires_review')<p>Reconcile this collection against the invoice before adjusting access or issuing a refund.</p>@endif
            @else
                <p>Merchant-reported date: {{ $payment->reported_paid_at }} UTC</p>
            @endif
            @if ($payment->receipt_path)<a class="record-link" href="{{ route('admin.billing.payments.receipt', $payment) }}">Download private receipt (audited)</a>@endif
            @if ($payment->status === 'pending_verification')
                <form method="POST" action="{{ route('admin.billing.payments.approve', $payment) }}" class="mt-4">
                    @csrf
                    <h3>Approve only after checking an independent bank statement</h3>
                    <input type="hidden" name="evidence_source" value="bank_statement">
                    <div class="field-grid">
                        <label>Bank record reference<input class="input" name="bank_reference" required></label>
                        <label>Verified amount INR<input class="input" name="amount" required></label>
                        <label>Bank transaction date/time @if ($invoice->manual_upi_payee)({{ config('app.timezone') }})@endif<input class="input" type="datetime-local" name="paid_at" required></label>
                        <label>Receiving account (bank and masked account identifier)<input class="input" name="receiving_account" required></label>
                        <label>Bank statement record locator / statement ID<input class="input" name="bank_record_locator" required></label>
                        <label class="wide">Decision reason<textarea class="input" name="reason" minlength="10" required></textarea></label>
                    </div>
                    <label><input type="checkbox" name="bank_record_checked" value="1" required> I opened the actual receiving bank statement, not the merchant receipt</label>
                    <label><input type="checkbox" name="reference_checked" value="1" required> Statement reference matches the merchant report</label>
                    <label><input type="checkbox" name="amount_checked" value="1" required> Credited amount exactly matches invoice total</label>
                    <label><input type="checkbox" name="date_checked" value="1" required> Statement transaction date was checked</label>
                    <label><input type="checkbox" name="receiving_account_checked" value="1" required> Receiving account belongs to the platform</label>
                    <button class="btn btn-primary">Approve verified payment</button>
                </form>
                <form method="POST" action="{{ route('admin.billing.payments.reject', $payment) }}" class="mt-4">
                    @csrf
                    <label>Rejection reason<textarea class="input" name="reason" minlength="10" required></textarea></label>
                    <button class="btn btn-danger">Reject payment report</button>
                </form>
            @endif
            @foreach ($payment->verifications as $verification)
                <p class="border-t mt-2 pt-2">{{ $verification->decision }} · {{ $verification->reason }} · {{ $verification->created_at }}
                    @if ($verification->decision === 'approved') · {{ $verification->evidence_source }} · {{ $verification->bank_record_locator }} · {{ $verification->receiving_account }} @endif
                </p>
            @endforeach
        </section>
    @endforeach
    <form method="POST" action="{{ route('admin.billing.reconcile', $invoice) }}" class="card p-5">
        @csrf
        <h2>Reconciliation note</h2>
        <div class="field-grid">
            <label>Result<select class="input" name="result"><option value="matched">Matched</option><option value="unmatched">Unmatched</option><option value="needs_review">Needs review</option></select></label>
            <label>Payment ID (optional)<input class="input" name="billing_payment_id"></label>
            <label class="wide">Note<textarea class="input" name="note" required minlength="10"></textarea></label>
        </div>
        <button class="btn btn-secondary">Record reconciliation</button>
    </form>
    @if (in_array($invoice->status, ['unpaid','overdue']))
        <form method="POST" action="{{ route('admin.billing.cancel', $invoice) }}" class="card p-5">
            @csrf
            <h2>Cancel unpaid invoice</h2>
            <label>Reason<textarea class="input" name="reason" required minlength="10"></textarea></label>
            <button class="btn btn-danger">Cancel invoice</button>
        </form>
    @endif
    @if (in_array($invoice->status, ['paid','refunded']))
        <form method="POST" action="{{ route('admin.billing.credit', $invoice) }}" class="card p-5">
            @csrf
            <h2>Record external refund / credit note</h2>
            <div class="field-grid">
                <label>Amount INR<input class="input" name="amount" required></label>
                <label>External refund reference<input class="input" name="external_refund_reference" required></label>
                <label class="wide">Reason<textarea class="input" name="reason" minlength="10" required></textarea></label>
            </div>
            <button class="btn btn-secondary">Issue credit note record</button>
        </form>
    @endif
    @foreach ($invoice->creditNotes as $note)
        <section class="card p-5">
            <div class="section-caption"><h2>{{ $note->number }}</h2><x-admin-state :value="$note->refund_status" /></div>
            <p>₹{{ \App\Services\Billing\BillingMoney::display($note->amount_minor) }} · {{ $note->reason }}</p>
            @if ($note->refund_status === 'unverified')
                <form method="POST" action="{{ route('admin.billing.refunds.verify', $note) }}" class="mt-3">
                    @csrf
                    <h3>Confirm refund against independent bank/provider record</h3>
                    <input type="hidden" name="source" value="bank_or_provider_record">
                    <div class="field-grid">
                        <label>Refund record reference<input class="input" name="reference" required></label>
                        <label>Refund amount INR<input class="input" name="amount" required></label>
                        <label>Refund record date<input class="input" type="datetime-local" name="date" required></label>
                        <label>Bank/provider statement record locator<input class="input" name="record_locator" required></label>
                        <label class="wide">Verification reason<textarea class="input" name="reason" minlength="10" required></textarea></label>
                    </div>
                    <label><input type="checkbox" name="record_checked" value="1" required> I opened the independent bank/provider record</label>
                    <label><input type="checkbox" name="reference_checked" value="1" required> Reference matches this credit note</label>
                    <label><input type="checkbox" name="amount_checked" value="1" required> Amount matches exactly</label>
                    <label><input type="checkbox" name="date_checked" value="1" required> Refund transaction date was checked</label>
                    <button class="btn btn-secondary">Record verified refund</button>
                </form>
            @else
                <p>Verified by admin #{{ $note->refund_verified_by }} · {{ $note->refund_verified_at }} · {{ $note->refund_record_locator }}</p>
            @endif
        </section>
    @endforeach
</div>
@endsection
