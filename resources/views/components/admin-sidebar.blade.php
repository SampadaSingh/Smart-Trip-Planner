@php($sections = \App\Support\AdminNavigation::sections())
<aside class="admin-sidebar" id="adminSidebar" data-menu-panel>
    <div class="admin-sidebar-brand">
        <x-brand :href="route('admin.dashboard')" />
        <span class="admin-label">Admin</span>
    </div>

    <nav class="admin-nav" aria-label="Administrator navigation">
        @foreach ($sections as $section)
            <div class="admin-nav-section">
                <p class="admin-nav-heading" id="admin-nav-{{ \Illuminate\Support\Str::slug($section['label']) }}">{{ $section['label'] }}</p>
                <ul aria-labelledby="admin-nav-{{ \Illuminate\Support\Str::slug($section['label']) }}">
                    @foreach ($section['items'] as $item)
                        @php($current = \App\Support\AdminNavigation::isActive($item, request()))
                        <li>
                            <a @class(['admin-nav-link', 'is-current' => $current]) href="{{ route($item['route']) }}" @if ($current) aria-current="page" @endif>{{ $item['label'] }}</a>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endforeach
    </nav>

    <div class="admin-sidebar-account">
        <p class="admin-account-name" title="{{ auth()->user()->name }}">
            <span class="admin-account-role">Administrator</span>
            {{ auth()->user()->name }}
        </p>
        <nav aria-label="Administrator account">
            <a @class(['admin-nav-link', 'is-current' => request()->routeIs('account.password.*')]) href="{{ route('account.password.edit') }}" @if (request()->routeIs('account.password.*')) aria-current="page" @endif>Account security</a>
        </nav>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button class="admin-logout" type="submit">Log out</button>
        </form>
    </div>
</aside>
