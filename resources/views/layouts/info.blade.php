@extends('layouts.base')

@push('head')
    <link rel="stylesheet" href="{{ asset('css/public-info.css') }}">
@endpush

@section('body')
    @include('layouts.public-nav')
    <main class="info-layout">
        <aside class="info-sidebar" aria-label="Site information">
            <a href="{{ route('home') }}" class="info-home"><x-icon name="arrow-left" class="w-4 h-4" /> Home</a>
            <nav aria-label="Policies and contact">
                @foreach (['privacy' => 'Privacy Policy', 'terms' => 'Terms and Conditions', 'contact' => 'Contact Us'] as $route => $label)
                    <a href="{{ route($route) }}" @if(request()->routeIs($route)) aria-current="page" @endif>{{ $label }}</a>
                @endforeach
            </nav>
        </aside>
        <article class="info-panel">
            <header class="info-heading">
                <h1>@yield('title')</h1>
                <p>@yield('intro')</p>
            </header>
            <div class="info-content">
                @yield('content')
            </div>
        </article>
    </main>
@endsection
