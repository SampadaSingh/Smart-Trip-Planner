<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex">
    <title>@yield('title', 'Administration') | Smart Trip Planner</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="workspace-page admin-page">
    <a href="#main-content" class="skip-link">Skip to main content</a>
    <div class="admin-chrome" data-menu-root>
        <header class="admin-mobile-bar">
            <x-brand :href="route('admin.dashboard')" />
            <button type="button" class="menu-toggle" hidden data-menu-toggle data-menu-label="administrator navigation" aria-controls="adminSidebar" aria-expanded="false" aria-label="Open administrator navigation">
                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16" stroke-linecap="round" /></svg>
                <span data-menu-text>Menu</span>
            </button>
        </header>
        <x-admin-sidebar />
    </div>
    <main class="admin-main workspace-main @yield('main_class')" id="main-content" tabindex="-1">
        @yield('content')
    </main>
</body>
</html>
