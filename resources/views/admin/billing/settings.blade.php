@extends('layouts.app')
@section('title', 'Billing settings')
@section('back', route('admin.billing.index'))
@section('subtitle', 'Configure platform bank instructions and tax treatment with your accountant. These settings apply only to new invoices.')
@section('content')
<section class="card editor p-5 mb-5">
    <h2 class="font-semibold">Subscription receiving account</h2>
    @if ($receivingAccount)
        <p>{{ $receivingAccount->label }} · {{ $receivingAccount->providerLabel() }}</p>
    @else
        <p>Set an active Live account as the primary admin’s default under UPI Accounts. Manual UPI payments require bank verification by an administrator.</p>
    @endif
    <a class="btn btn-secondary mt-3" href="{{ route('accounts.index') }}">Manage UPI accounts</a>
</section>
<form method="POST" action="{{ route('admin.billing.settings.save') }}" class="card editor">
    @csrf
    <fieldset><legend>Payment instructions</legend><div class="field-grid">
        <label class="wide">Bank payment instructions<textarea class="input" name="payment_instructions" rows="4">{{ old('payment_instructions', $settings->payment_instructions) }}</textarea></label>
    </div></fieldset>
    <fieldset><legend>Seller details</legend><div class="field-grid">
        <label>Seller legal name<input class="input" name="legal_name" value="{{ old('legal_name', $settings->legal_name) }}"></label>
        <label>GSTIN<input class="input" name="gstin" value="{{ old('gstin', $settings->gstin) }}"></label>
        <label class="wide">Seller legal address<textarea class="input" name="legal_address">{{ old('legal_address', $settings->legal_address) }}</textarea></label>
        <label>Seller contact email<input class="input" type="email" name="contact_email" value="{{ old('contact_email', $settings->contact_email) }}"></label>
        <label>Seller contact phone (optional)<input class="input" name="contact_phone" value="{{ old('contact_phone', $settings->contact_phone) }}"></label>
    </div></fieldset>
    <fieldset><legend>Tax settings</legend><div class="field-grid">
        <label>Tax mode<select class="input" name="tax_mode">
            @foreach (['none' => 'None','intra' => 'Intrastate','inter' => 'Interstate'] as $mode => $label)
                <option value="{{ $mode }}" @selected(old('tax_mode', $settings->tax_mode) === $mode)>{{ $label }}</option>
            @endforeach
        </select></label>
        @foreach (['cgst_bps','sgst_bps','igst_bps'] as $field)
            <label>{{ strtoupper(substr($field, 0, 4)) }} (basis points)<input class="input" type="number" min="0" max="10000" name="{{ $field }}" value="{{ old($field, $settings->$field) }}"></label>
        @endforeach
        <p class="help wide">100 basis points = 1%.</p>
    </div></fieldset>
    <div class="editor-actions"><button class="btn btn-primary">Save settings</button></div>
</form>
@endsection
