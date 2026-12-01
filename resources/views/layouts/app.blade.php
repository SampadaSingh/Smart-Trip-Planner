<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="@yield('meta_description', 'Plan thoughtful trips with practical itineraries, optimized routes, and clear budget estimates.')">
    <title>@yield('title', 'Smart Itinerary Planner')</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
    <a href="#main-content" class="skip-link">Skip to main content</a>
    <x-navbar />

    <main id="main-content" tabindex="-1">
        @yield('content')
    </main>

    <x-footer />
</body>
</html>
