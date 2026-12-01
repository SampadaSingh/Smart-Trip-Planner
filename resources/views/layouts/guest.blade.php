<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="@yield('meta_description', 'Smart Itinerary Planner helps you make a practical trip plan.')">
    <title>@yield('title', 'Smart Itinerary Planner')</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="guest-page">
    <a href="#main-content" class="skip-link">Skip to main content</a>
    <header class="guest-header">
        <div class="site-container">
            <x-brand :href="route('landing')" />
        </div>
    </header>

    <main id="main-content" tabindex="-1">
        @yield('content')
    </main>

    <x-footer />
</body>
</html>
