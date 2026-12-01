<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="@yield('meta_description', 'Your Smart Trip Planner traveler workspace.')">
    <title>@yield('title', 'Traveler workspace') | Smart Trip Planner</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="workspace-page">
    <header class="workspace-topbar">
        <div class="container site-container workspace-topbar-inner">
            <a class="brand-mark" href="{{ route('traveler.dashboard') }}">
                <span class="brand-symbol" aria-hidden="true">S</span>
                <span>Smart <strong>Trip Planner</strong></span>
            </a>
            <div class="workspace-account">
                <span>{{ auth()->user()->name }}</span>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="quiet-button" type="submit">Log out</button>
                </form>
            </div>
        </div>
    </header>
    <x-traveler-navigation />
    <main class="container site-container workspace-main" id="main-content">
        @yield('content')
    </main>
    <x-footer />
</body>
</html>
