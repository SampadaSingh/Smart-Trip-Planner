<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="@yield('meta_description', 'Smart Travel Planner helps you make a practical trip plan.')">
    <title>@yield('title', 'Smart Travel Planner')</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="guest-page">
    <header class="guest-header">
        <div class="container site-container">
            <a class="brand-mark" href="{{ route('landing') }}" aria-label="Smart Itinerary Planner home">
                <span class="brand-symbol" aria-hidden="true">S</span>
                <span>Smart <strong>Itinerary Planner</strong></span>
            </a>
        </div>
    </header>

    <main id="main-content">
        @yield('content')
    </main>

    <x-footer />
</body>
</html>
