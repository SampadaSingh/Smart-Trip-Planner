@props(['waiting' => 0])
@php
    $user = auth()->user();
    $initials = collect(preg_split('/\s+/', trim($user->name)))->filter()->take(2)->map(fn ($word) => mb_strtoupper(mb_substr($word, 0, 1)))->implode('');
    $links = [
        ['Dashboard', route('traveler.dashboard'), request()->routeIs('traveler.dashboard')],
        ['Explore', route('geographic.explore'), request()->routeIs('geographic.explore', 'geographic.places.*')],
        ['Treks & packages', route('packages.index'), request()->routeIs('packages.*', 'treks.*')],
        ['My Trips', route('traveler.trips.index'), request()->routeIs('traveler.trips.*', 'traveler.itineraries.*')],
        ['Saved Places', route('traveler.saved-places.index'), request()->routeIs('traveler.saved-places.*')],
        ['Expenses', route('traveler.expenses.index'), request()->routeIs('traveler.expenses.*')],
        ['Festivals', route('festivals'), request()->routeIs('festivals')],
    ];
    $profile = request()->routeIs('traveler.profile*');
    $security = request()->routeIs('account.password.*');
@endphp
<nav class="app-nav" aria-label="Traveler navigation">
    <div class="app-nav__links">
        @foreach($links as [$label, $url, $current])
            <a @class(['workspace-nav-link', 'is-current' => $current]) href="{{ $url }}" @if($current) aria-current="page" @endif>{{ $label }}@if($label === 'Expenses' && $waiting) <span class="nav-count">{{ $waiting }}<span class="sr-only"> trip invitations waiting</span></span>@endif</a>
        @endforeach
    </div>
    <x-workspace-calendar />
    <button type="button" class="account-button" popovertarget="account-menu">
        <span class="avatar" aria-hidden="true">{{ $initials }}</span><span><span class="sr-only">Account menu for </span>{{ $user->name }}</span><x-planner-icon name="chevron" />
    </button>
    <div class="menu-sheet" id="account-menu" popover>
        <p class="menu-sheet__name">{{ $user->name }}</p>
        <a href="{{ route('traveler.profile') }}" @if($profile) aria-current="page" @endif><x-planner-icon name="user" />Profile</a>
        <a href="{{ route('account.password.edit') }}" @if($security) aria-current="page" @endif><x-planner-icon name="shield" />Account security</a>
        <form method="POST" action="{{ route('logout') }}">@csrf<button type="submit"><x-planner-icon name="logout" />Log out</button></form>
    </div>
</nav>
