<nav class="workspace-navigation" aria-label="Traveler navigation">
    <div class="container site-container workspace-navigation-inner">
        <a class="workspace-nav-link is-current" href="{{ route('traveler.dashboard') }}" aria-current="page">Dashboard</a>
        <a class="workspace-nav-link" href="{{ route('landing') }}#destinations">Explore</a>
        <a class="workspace-nav-link" href="{{ route('traveler.dashboard') }}#my-trips">My Trips</a>
        <a class="workspace-nav-link" href="{{ route('traveler.dashboard') }}#saved-places">Saved Places</a>
        <span class="workspace-nav-link is-unavailable" aria-disabled="true" title="Available in a later development phase">Expenses</span>
        <a class="workspace-nav-link" href="{{ route('traveler.profile') }}">Profile</a>
    </div>
</nav>
