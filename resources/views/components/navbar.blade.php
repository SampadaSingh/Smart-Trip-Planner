<nav @class(['site-navbar', 'site-navbar--hero' => request()->routeIs('landing')]) aria-label="Primary navigation" data-menu-root>
    <div class="site-container site-navbar__inner">
        <x-brand :href="route('landing')" />
        <button type="button" class="menu-toggle lg:hidden" hidden data-menu-toggle data-menu-label="primary navigation" aria-controls="primaryNavigation" aria-expanded="false" aria-label="Open primary navigation">
            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16" stroke-linecap="round" /></svg>
            <span data-menu-text>Menu</span>
        </button>
        <div id="primaryNavigation" data-menu-panel class="site-navbar__panel">
            <ul class="site-navbar__links">
                <li><a class="public-nav-link" href="{{ route('landing') }}" @if(request()->routeIs('landing')) aria-current="page" @endif>Home</a></li>
                <li><a class="public-nav-link" href="{{ route('geographic.explore') }}" @if(request()->routeIs('geographic.*')) aria-current="page" @endif>Destinations</a></li>
                <li><a class="public-nav-link" href="{{ route('treks.index') }}" @if(request()->routeIs('treks.*')) aria-current="page" @endif>Treks &amp; hikes</a></li>
                <li><a class="public-nav-link" href="{{ route('packages.index') }}" @if(request()->routeIs('packages.*')) aria-current="page" @endif>Packages</a></li>
                <li><a class="public-nav-link" href="{{ route('landing') }}#how-it-works">How it works</a></li>
                <li><a class="public-nav-link" href="{{ route('landing') }}#faq">FAQ</a></li>
            </ul>
            <div class="site-navbar__account">
                @guest
                    <a class="site-navbar__login" href="{{ route('login') }}">Log in</a>
                    <a class="button button-primary button-small" href="{{ route('register') }}">Plan a trip</a>
                @else
                    <form method="POST" action="{{ route('logout') }}">@csrf<button class="site-navbar__login" type="submit">Log out</button></form>
                    <a class="button button-primary button-small" href="{{ auth()->user()->hasRole('admin') ? route('admin.dashboard') : route('traveler.dashboard') }}">Workspace</a>
                @endguest
            </div>
        </div>
    </div>
</nav>
