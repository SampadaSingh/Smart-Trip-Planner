<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex">
    <title>@yield('title', 'Administration') | Smart Trip Planner</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="workspace-page admin-page">
    <a href="#main-content" class="skip-link">Skip to main content</a>
    <div class="admin-chrome" data-menu-root>
        <x-admin-sidebar />
        <x-admin.topbar />
    </div>
    <main class="admin-main @yield('main_class')" id="main-content" tabindex="-1">
        @yield('content')
    </main>

    {{-- Shared dialogs: remote add/edit/view content and destructive-action confirmation. --}}
    <dialog class="admin-modal admin-modal-md" id="adminRemoteModal" data-admin-modal data-remote-modal aria-labelledby="adminRemoteModalTitle">
        <div class="admin-modal-panel">
            <header class="admin-modal-header">
                <h2 id="adminRemoteModalTitle" data-modal-heading>Loading</h2>
                <button type="button" class="admin-icon-button" data-modal-close aria-label="Close dialog"><x-admin.icon name="x" /></button>
            </header>
            <div class="admin-modal-content" data-modal-content aria-live="polite"></div>
        </div>
    </dialog>

    <dialog class="admin-modal admin-modal-sm" id="adminConfirmDialog" data-confirm-dialog aria-labelledby="adminConfirmTitle" aria-describedby="adminConfirmMessage">
        <div class="admin-modal-panel">
            <div class="admin-confirm">
                <span class="admin-confirm-icon"><x-admin.icon name="alert" size="20" /></span>
                <div>
                    <h2 id="adminConfirmTitle" data-confirm-title>Please confirm</h2>
                    <p id="adminConfirmMessage" data-confirm-message></p>
                </div>
            </div>
            <footer class="admin-modal-footer">
                <button type="button" class="admin-btn admin-btn-secondary" data-confirm-cancel>Cancel</button>
                <button type="button" class="admin-btn admin-btn-primary" data-confirm-accept>Confirm</button>
            </footer>
        </div>
    </dialog>
</body>
</html>
