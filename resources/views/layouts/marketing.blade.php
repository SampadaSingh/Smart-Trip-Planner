<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="description" content="@yield('meta_description', 'Smart Trip Planner helps you make a practical trip plan.')">
    <title>@yield('title', 'Smart Trip Planner')</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
{{-- Signed-in travelers keep their own menu on shared pages. The home page has its own look. --}}
@php($landing = request()->routeIs('landing'))
@php($traveler = ! $landing && auth()->user()?->is_active && auth()->user()->hasRole('traveler'))
<body class="@yield('body_class') {{ $landing ? '' : 'ui' }}">
    <a href="#main-content" class="skip-link">Skip to main content</a>
    @if($traveler)<x-workspace-header />@else<x-navbar />@endif

    <main id="main-content" tabindex="-1">
        @yield('content')
    </main>

    <x-footer />
</body>
</html>
