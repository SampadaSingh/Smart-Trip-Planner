<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="description" content="Your Smart Trip Planner workspace.">
    <title>@yield('title', 'Your workspace') | Smart Trip Planner</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="ui workspace-page">
    <a href="#main-content" class="skip-link">Skip to main content</a>
    <x-workspace-header />
    <main class="site-container workspace-main @yield('main_class')" id="main-content" tabindex="-1">
        @yield('content')
    </main>
    <x-footer />
</body>
</html>
