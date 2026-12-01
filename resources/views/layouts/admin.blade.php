<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Protected administration workspace for Smart Itinerary Planner.">
    <title>@yield('title', 'Administration') | Smart Itinerary Planner</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="workspace-page admin-workspace">
    <header class="workspace-topbar">
        <div class="container site-container workspace-topbar-inner">
            <a class="brand-mark" href="{{ route('admin.dashboard') }}">
                <span class="brand-symbol" aria-hidden="true">S</span>
                <span>Smart <strong>Itinerary Planner</strong></span>
                <span class="admin-label">Admin</span>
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
    <x-admin-navigation />
    <main class="container site-container workspace-main" id="main-content">
        @yield('content')
    </main>
    <x-footer />
</body>
</html>
