@extends('layouts.guest')
@section('title', 'Choose a new password')
@section('subtitle', 'Use a password with at least 10 characters.')

@section('content')
<form method="POST" action="{{ route('password.update') }}">
    @csrf
    <input type="hidden" name="token" value="{{ $token }}">
    <x-input name="email" label="Email" type="email" :value="$email" required autocomplete="email" />
    <x-input name="password" label="New password" type="password" required autocomplete="new-password" />
    <x-input name="password_confirmation" label="Confirm new password" type="password" required autocomplete="new-password" />
    <button class="btn btn-primary w-full py-2.5" type="submit">Reset password</button>
</form>
@endsection
