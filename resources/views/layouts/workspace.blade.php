<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="description" content="Your Smart Itinerary Planner workspace.">
    <title>@yield('title', 'Your workspace') | Smart Itinerary Planner</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="workspace-page">
    <a href="#main-content" class="skip-link">Skip to main content</a>
    <div class="workspace-header-shell" data-menu-root>
        <header class="workspace-topbar">
            <div class="site-container grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-4 gap-y-2 py-4 lg:flex lg:justify-between">
                <div class="flex min-w-0 items-center gap-3">
                    <x-brand :href="auth()->user()->hasRole('admin') ? route('admin.dashboard') : route('traveler.dashboard')" />
                    @if(auth()->user()->hasRole('admin'))<span class="admin-label">Admin</span>@endif
                </div>
                <button type="button" class="menu-toggle lg:hidden" hidden data-menu-toggle data-menu-label="workspace navigation" aria-controls="workspaceNavigation" aria-expanded="false" aria-label="Open workspace navigation">
                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16" stroke-linecap="round" /></svg>
                    <span data-menu-text>Menu</span>
                </button>
                <div class="workspace-account col-span-2 border-t border-line pt-2 lg:border-0 lg:pt-0">
                    @if(auth()->user()->hasRole('traveler'))<x-workspace-calendar />@endif
                    <span title="{{ auth()->user()->name }}">{{ auth()->user()->name }}</span>
                    <form method="POST" action="{{ route('logout') }}">@csrf<button class="quiet-button" type="submit">Log out</button></form>
                </div>
            </div>
        </header>
        @yield('workspace_navigation')
    </div>
    <main class="site-container workspace-main @yield('main_class')" id="main-content" tabindex="-1">
        @yield('content')
    </main>
    <x-footer />
</body>
</html>
