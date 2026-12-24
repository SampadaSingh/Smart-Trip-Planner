@php($sections = \App\Support\AdminNavigation::sections())
@php($admin = auth()->user())
<aside class="admin-sidebar" id="adminSidebar" data-menu-panel>
    <a class="admin-brand" href="{{ route('admin.dashboard') }}" aria-label="Smart Trip Planner administration home">
        <span class="admin-brand-mark"><x-admin.icon name="compass" size="20" /></span>
        <span class="admin-brand-copy"><strong>Smart Trip Planner</strong><span>Administration</span></span>
    </a>

    <nav class="admin-nav" aria-label="Administrator navigation">
        @foreach ($sections as $section)
            <ul class="admin-nav-group">
                @foreach ($section['items'] as $item)
                    @php($current = \App\Support\AdminNavigation::isActive($item, request()))
                    <li>
                        <a @class(['admin-nav-link', 'is-current' => $current]) href="{{ route($item['route']) }}" @if ($current) aria-current="page" @endif><x-admin.icon :name="$item['icon']" />{{ $item['label'] }}</a>
                    </li>
                @endforeach
            </ul>
        @endforeach
    </nav>

    <div class="admin-sidebar-account">
        <div class="admin-account">
            <span class="admin-avatar" aria-hidden="true">{{ \Illuminate\Support\Str::of($admin->name)->explode(' ')->filter()->take(2)->map(fn ($part) => mb_substr($part, 0, 1))->implode('') }}</span>
            <span class="admin-account-copy"><strong title="{{ $admin->name }}">{{ $admin->name }}</strong><span>Administrator</span></span>
        </div>
        <form method="POST" action="{{ route('logout') }}" id="adminLogoutForm">
            @csrf
            <button class="admin-logout" type="submit"><x-admin.icon name="log-out" size="16" />Log out</button>
        </form>
    </div>
</aside>
