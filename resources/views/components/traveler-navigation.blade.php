<nav class="workspace-navigation" id="workspaceNavigation" data-menu-panel aria-label="Traveler navigation">
    <div class="site-container workspace-navigation-inner">
        <a @class(['workspace-nav-link', 'is-current' => request()->routeIs('traveler.dashboard')]) href="{{ route('traveler.dashboard') }}" @if(request()->routeIs('traveler.dashboard')) aria-current="page" @endif>Dashboard</a>
        <a @class(['workspace-nav-link', 'is-current' => request()->routeIs('geographic.explore')]) href="{{ route('geographic.explore') }}" @if(request()->routeIs('geographic.explore')) aria-current="page" @endif>Explore</a>
        <a @class(['workspace-nav-link', 'is-current' => request()->routeIs('packages.*', 'treks.*')]) href="{{ route('packages.index') }}" @if(request()->routeIs('packages.*', 'treks.*')) aria-current="page" @endif>Treks &amp; packages</a>
        <a @class(['workspace-nav-link', 'is-current' => request()->routeIs('traveler.trips.*', 'traveler.itineraries.*')]) href="{{ route('traveler.trips.index') }}" @if(request()->routeIs('traveler.trips.*', 'traveler.itineraries.*')) aria-current="page" @endif>My Trips</a>
        <a @class(['workspace-nav-link','is-current'=>request()->routeIs('traveler.saved-places.*')]) href="{{ route('traveler.saved-places.index') }}" @if(request()->routeIs('traveler.saved-places.*')) aria-current="page" @endif>Saved Places</a>
        <a @class(['workspace-nav-link', 'is-current' => request()->routeIs('traveler.expenses.*')]) href="{{ route('traveler.expenses.index') }}" @if(request()->routeIs('traveler.expenses.*')) aria-current="page" @endif>Expenses @if($waiting = \App\Models\TripExpenseMember::invitationsFor(auth()->user())->count())<span class="nav-count">{{ $waiting }}<span class="sr-only"> trip invitations waiting</span></span>@endif</a>
        <a @class(['workspace-nav-link', 'is-current' => request()->routeIs('festivals')]) href="{{ route('festivals') }}" @if(request()->routeIs('festivals')) aria-current="page" @endif>Festivals</a>
        <a @class(['workspace-nav-link', 'is-current' => request()->routeIs('traveler.profile*')]) href="{{ route('traveler.profile') }}" @if(request()->routeIs('traveler.profile*')) aria-current="page" @endif>Profile</a>
        <a @class(['workspace-nav-link', 'is-current' => request()->routeIs('account.password.*')]) href="{{ route('account.password.edit') }}" @if(request()->routeIs('account.password.*')) aria-current="page" @endif>Account security</a>
    </div>
</nav>
