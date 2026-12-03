@extends('layouts.app')
@section('title', 'Add merchant')
@section('back', route('admin.merchants'))
@section('subtitle', 'Create a full-access merchant account.')

@section('content')
<div class="card max-w-2xl p-6">
    <form method="POST" action="{{ route('admin.merchants.store') }}" class="space-y-4">
        @csrf
        <div class="grid sm:grid-cols-2 gap-4">
            <x-input name="name" label="Contact name" required autocomplete="off" />
            <x-input name="business_name" label="Business name" required autocomplete="off" />
        </div>
        <div class="grid sm:grid-cols-2 gap-4">
            <x-input name="email" label="Login email" type="email" required autocomplete="off" />
            <x-input name="phone" label="Phone" autocomplete="off" />
        </div>
        <div class="grid sm:grid-cols-2 gap-4">
            <x-input name="password" label="Initial password" type="password" required autocomplete="new-password" />
            <x-input name="password_confirmation" label="Confirm password" type="password" required autocomplete="new-password" />
        </div>
        <div>
            <label for="subscription_ends_at" class="block text-sm font-medium text-slate-700 mb-1">Access through (optional)</label>
            <input id="subscription_ends_at" name="subscription_ends_at" type="date" value="{{ old('subscription_ends_at') }}" class="input w-full sm:w-auto">
            <p class="mt-1 text-xs text-slate-500">Leave blank for access without an expiry date.</p>
            @error('subscription_ends_at') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
        </div>
        <div class="flex gap-3 pt-2">
            <button type="submit" class="btn btn-primary">Create merchant</button>
            <a href="{{ route('admin.merchants') }}" class="btn btn-secondary">Cancel</a>
        </div>
    </form>
</div>
@endsection
