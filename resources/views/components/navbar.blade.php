<nav class="site-navbar" aria-label="Primary navigation" data-menu-root>
    <div class="site-container flex flex-wrap items-center justify-between gap-x-4 py-4 lg:flex-nowrap">
        <x-brand :href="route('landing')" />
        <button type="button" class="menu-toggle lg:hidden" hidden data-menu-toggle data-menu-label="primary navigation" aria-controls="primaryNavigation" aria-expanded="false" aria-label="Open primary navigation">
            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16" stroke-linecap="round" /></svg>
            <span data-menu-text>Menu</span>
        </button>
        <div id="primaryNavigation" data-menu-panel class="w-full pt-4 lg:w-auto lg:pt-0">
            <ul class="m-0 flex list-none flex-col gap-1 p-0 lg:flex-row lg:items-center">
                <li><a class="public-nav-link" href="{{ route('landing') }}">Home</a></li>
                <li><a class="public-nav-link" href="{{ route('geographic.explore') }}" @if(request()->routeIs('geographic.*')) aria-current="page" @endif>Destinations</a></li>
                <li><a class="public-nav-link" href="{{ route('treks.index') }}" @if(request()->routeIs('treks.*')) aria-current="page" @endif>Treks &amp; hikes</a></li>
                <li><a class="public-nav-link" href="{{ route('landing') }}#how-it-works">How it works</a></li>
                <li><a class="public-nav-link" href="{{ route('landing') }}#about">About</a></li>
                @guest
                    <li><a class="public-nav-link" href="{{ route('login') }}">Log in</a></li>
                    <li class="pt-2 lg:pt-0 lg:pl-2"><a class="button button-primary button-small w-full lg:w-auto" href="{{ route('register') }}">Plan a trip</a></li>
                @else
                    <li><a class="public-nav-link" href="{{ auth()->user()->hasRole('admin') ? route('admin.dashboard') : route('traveler.dashboard') }}">Workspace</a></li>
                    <li class="pt-2 lg:pt-0 lg:pl-2">
                        <form method="POST" action="{{ route('logout') }}">@csrf<button class="button button-outline button-small w-full lg:w-auto" type="submit">Log out</button></form>
                    </li>
                @endguest
            </ul>
        </div>
    </div>
</nav>
