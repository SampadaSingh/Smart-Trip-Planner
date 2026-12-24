@php($admin = auth()->user())
@php($section = \App\Support\AdminNavigation::current(request()))
@php($initials = \Illuminate\Support\Str::of($admin->name)->explode(' ')->filter()->take(2)->map(fn ($part) => mb_substr($part, 0, 1))->implode(''))
<header class="admin-topbar">
    <button type="button" class="admin-icon-button admin-menu-toggle" hidden data-menu-toggle data-menu-label="administrator navigation" aria-controls="adminSidebar" aria-expanded="false" aria-label="Open administrator navigation">
        <x-admin.icon name="menu" size="20" /><span class="sr-only" data-menu-text>Menu</span>
    </button>
    <nav class="admin-breadcrumb" aria-label="Breadcrumb">
        <a href="{{ route('admin.dashboard') }}">Admin Console</a>
        <x-admin.icon name="chevron-right" size="14" />
        <span aria-current="page">{{ $section ?? trim($__env->yieldContent('title', 'Administration')) }}</span>
    </nav>

    <details class="admin-profile" data-profile-menu>
        <summary aria-label="Account menu for {{ $admin->name }}">
            <span class="admin-avatar admin-avatar-sm" aria-hidden="true">{{ $initials }}</span>
            <span class="admin-profile-name">{{ $admin->name }}</span>
            <x-admin.icon name="chevron-down" size="14" />
        </summary>
        <div class="admin-profile-menu">
            <div class="admin-profile-head">
                <strong>{{ $admin->name }}</strong>
                <span>{{ $admin->email }}</span>
                <span class="admin-badge admin-badge-green">Administrator</span>
            </div>
            <nav aria-label="Administrator account">
                <a @class(['admin-profile-link', 'is-current' => request()->routeIs('account.password.*')]) href="{{ route('account.password.edit') }}" @if (request()->routeIs('account.password.*')) aria-current="page" @endif><x-admin.icon name="shield" size="16" />Account security</a>
            </nav>
            <button type="submit" form="adminLogoutForm" class="admin-profile-link"><x-admin.icon name="log-out" size="16" />Log out</button>
        </div>
    </details>
</header>
