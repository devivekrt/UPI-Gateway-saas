@extends('layouts.info')
@section('title', 'Contact Us')
@section('intro', 'Send the platform team a question about your account, billing, a payment or your privacy.')

@section('content')
    @if(session('contact_sent'))
        <p class="info-success" role="status"><x-icon name="check-circle" /> Your message has reached the support inbox.</p>
    @endif
    <form class="contact-form" method="POST" action="{{ route('contact.store') }}">
        @csrf
        @foreach (['name' => ['Your name', 'text', 100], 'email' => ['Email address', 'email', 254], 'subject' => ['Subject', 'text', 160]] as $field => [$label, $type, $limit])
            <div @class(['contact-wide' => $field === 'subject'])>
                <label for="contact-{{ $field }}" class="label">{{ $label }}</label>
                @php($value = old($field, $field === 'subject' ? '' : auth()->user()?->{$field}))
                <input class="input" id="contact-{{ $field }}" name="{{ $field }}" type="{{ $type }}" maxlength="{{ $limit }}" required
                    @if($field !== 'subject') autocomplete="{{ $field }}" @endif
                    @error($field) aria-invalid="true" aria-describedby="error-{{ $field }}" @enderror
                    value="{{ is_string($value) ? $value : '' }}">
                @error($field)<p class="contact-error" id="error-{{ $field }}">{{ $message }}</p>@enderror
            </div>
        @endforeach
        <div class="contact-wide">
            <label for="contact-message" class="label">Message</label>
            <textarea class="input" id="contact-message" name="message" rows="6" maxlength="4000" required
                aria-describedby="message-hint @error('message') error-message @enderror" @error('message') aria-invalid="true" @enderror>{{ is_string(old('message')) ? old('message') : '' }}</textarea>
            <p class="help" id="message-hint">An order or invoice number is enough. Keep passwords, API keys, OTPs and UPI PINs private.</p>
            @error('message')<p class="contact-error" id="error-message">{{ $message }}</p>@enderror
        </div>
        <div class="contact-actions contact-wide">
            <p>We use these details to handle your request. <a href="{{ route('privacy') }}">Privacy Policy</a></p>
            <button type="submit" class="btn btn-primary">Send message <x-icon name="arrow-right" class="w-4 h-4" /></button>
        </div>
    </form>
@endsection
