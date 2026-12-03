@extends('layouts.app')
@section('title', 'Contact messages')
@section('subtitle', 'Messages from the public Contact Us form, newest first.')

@section('content')
    <div class="card contact-inbox">
        @forelse ($messages as $entry)
            <details>
                <summary>
                    <span class="inbox-sender">{{ $entry->name }}</span>
                    <strong>{{ $entry->subject }}</strong>
                    <time datetime="{{ $entry->created_at->toIso8601String() }}">{{ $entry->created_at->format('d M Y, H:i T') }}</time>
                    <x-icon name="chevron-down" class="w-4 h-4" />
                </summary>
                <div class="inbox-body">
                    <p><strong>Contact email</strong> {{ $entry->email }}</p>
                    <p class="inbox-message">{{ $entry->message }}</p>
                </div>
            </details>
        @empty
            <x-empty icon="envelope" title="No messages yet" text="When someone sends a message through Contact Us, it will appear here." />
        @endforelse
        @if ($messages->hasPages())
            <div class="px-5 py-3 border-t border-slate-100">{{ $messages->links() }}</div>
        @endif
    </div>
@endsection
