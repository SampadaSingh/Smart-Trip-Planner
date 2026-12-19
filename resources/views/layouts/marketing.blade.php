<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="description" content="@yield('meta_description', 'Smart Trip Planner helps you make a practical trip plan.')">
    <title>@yield('title', 'Smart Trip Planner')</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="{{ request()->routeIs('landing') ? 'landing-page' : '' }}">
    <a href="#main-content" class="skip-link">Skip to main content</a>
    <x-navbar />

    <main id="main-content" tabindex="-1">
        @yield('content')
    </main>

    <x-footer />
</body>
</html>
