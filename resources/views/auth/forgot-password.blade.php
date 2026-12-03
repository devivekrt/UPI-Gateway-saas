@extends('layouts.guest')
@section('title', 'Reset your password')
@section('subtitle', 'Enter your login email and we will send a reset link if an account exists.')

@section('content')
<form method="POST" action="{{ route('password.email') }}">
    @csrf
    <x-input name="email" label="Email" type="email" required autocomplete="email" />
    <button class="btn btn-primary w-full py-2.5" type="submit">Send reset link</button>
</form>
<p class="text-sm text-center text-slate-500 mt-8"><a href="{{ route('login') }}" class="font-semibold text-brand-600 hover:text-brand-700">Back to login</a></p>
@endsection
