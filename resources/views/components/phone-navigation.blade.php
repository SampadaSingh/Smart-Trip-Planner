{{-- Fixed bottom menu on phones and tablets. The other pages open from More. --}}
@props(['waiting' => 0])
@php
    $tabs = [
        ['Home', 'home', route('traveler.dashboard'), request()->routeIs('traveler.dashboard')],
        ['Explore', 'compass', route('geographic.explore'), request()->routeIs('geographic.explore', 'geographic.places.*')],
        ['Trips', 'route', route('traveler.trips.index'), request()->routeIs('traveler.trips.*', 'traveler.itineraries.*')],
        ['Expenses', 'wallet', route('traveler.expenses.index'), request()->routeIs('traveler.expenses.*')],
    ];
    $more = [
        ['Treks & packages', 'mountain', route('packages.index'), request()->routeIs('packages.*', 'treks.*')],
        ['Saved places', 'bookmark', route('traveler.saved-places.index'), request()->routeIs('traveler.saved-places.*')],
        ['Festivals', 'calendar', route('festivals'), request()->routeIs('festivals')],
        ['Profile', 'user', route('traveler.profile'), request()->routeIs('traveler.profile*')],
        ['Account security', 'shield', route('account.password.edit'), request()->routeIs('account.password.*')],
    ];
@endphp
<nav class="tabbar" aria-label="Phone navigation">
    @foreach($tabs as [$label, $icon, $url, $current])
        <a href="{{ $url }}" @class(['is-current' => $current]) @if($current) aria-current="page" @endif><x-planner-icon :name="$icon" />{{ $label }}@if($label === 'Expenses' && $waiting)<span class="nav-count">{{ $waiting }}<span class="sr-only"> trip invitations waiting</span></span>@endif</a>
    @endforeach
    <button type="button" popovertarget="more-menu" @class(['is-current' => collect($more)->contains(fn ($link) => $link[3])])><x-planner-icon name="menu" />More</button>
    <div class="menu-sheet" id="more-menu" popover>
        @foreach($more as [$label, $icon, $url, $current])
            <a href="{{ $url }}" @if($current) aria-current="page" @endif><x-planner-icon :name="$icon" />{{ $label }}</a>
        @endforeach
        <form method="POST" action="{{ route('logout') }}">@csrf<button type="submit"><x-planner-icon name="logout" />Log out</button></form>
    </div>
</nav>
