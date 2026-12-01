<nav class="workspace-navigation" id="workspaceNavigation" data-menu-panel aria-label="Traveler navigation">
    <div class="site-container workspace-navigation-inner">
        <a @class(['workspace-nav-link', 'is-current' => request()->routeIs('traveler.dashboard')]) href="{{ route('traveler.dashboard') }}" @if(request()->routeIs('traveler.dashboard')) aria-current="page" @endif>Dashboard</a>
        <a class="workspace-nav-link" href="{{ route('landing') }}#destinations">Explore</a>
        <a class="workspace-nav-link" href="{{ route('traveler.dashboard') }}#my-trips">My Trips</a>
        <a class="workspace-nav-link" href="{{ route('traveler.dashboard') }}#saved-places">Saved Places</a>
        <span class="workspace-nav-link is-unavailable" aria-disabled="true" title="Coming soon">Expenses</span>
        <a @class(['workspace-nav-link', 'is-current' => request()->routeIs('traveler.profile*')]) href="{{ route('traveler.profile') }}" @if(request()->routeIs('traveler.profile*')) aria-current="page" @endif>Profile</a>
        <a @class(['workspace-nav-link', 'is-current' => request()->routeIs('account.password.*')]) href="{{ route('account.password.edit') }}" @if(request()->routeIs('account.password.*')) aria-current="page" @endif>Account security</a>
    </div>
</nav>
