@extends('layouts.traveler')

@section('title', 'Your dashboard')
@section('main_class', 'workspace-dashboard')

@section('content')
    @php
        $dates = fn ($trip) => $trip->start_date->format('M j').($trip->start_date->equalTo($trip->end_date) ? ''
            : ' – '.$trip->end_date->format($trip->start_date->isSameMonth($trip->end_date) ? 'j' : 'M j'));
        $route = fn ($trip) => $trip->destinations->pluck('name')->whenEmpty(fn () => collect([$trip->primaryDestination?->name ?? $trip->trekkingRoute?->region]))->filter()->implode(' → ');
        $kind = fn ($trip) => match ($trip->trip_type) { 'hiking' => 'hike', 'trekking' => 'trek', default => 'trip' };
    @endphp
    <section class="workspace-welcome">
        <div>
            <h1>Welcome, {{ auth()->user()->name }}.</h1>
            <p>{{ $today->format('l, F j') }}@if($next && $next['current']) · You have a {{ $kind($next['trip']) }} today.@elseif($next) · Your next {{ $kind($next['trip']) }} {{ lcfirst($next['tag']) }}.@endif</p>
        </div>
        <a class="button button-outline dash-plan-button" href="{{ route('traveler.trips.create') }}">Plan a new trip</a>
    </section>

    @if (session('status'))
        <div class="notice notice-success" role="status">{{ session('status') }}</div>
    @endif

    @include('traveler.partials.trip-invitations')

    <div class="dash-row" id="my-trips">
        @if($next)
            @include('traveler.partials.next-trip')
        @else
            <div class="empty-state">
                <span class="empty-state-mark" aria-hidden="true">+</span>
                <div>
                    <h2>No trips planned yet</h2>
                    <p>Create a trip to keep dates, preferences and selected stops together.</p>
                    <a class="button button-primary" href="{{ route('traveler.trips.create') }}">Plan a new trip</a>
                    <a class="button button-outline" href="{{ route('geographic.explore') }}">Explore places</a>
                </div>
            </div>
        @endif
        @if($comingUp->isNotEmpty())
            <section class="dashboard-section" aria-labelledby="coming-up-heading">
                <div class="dashboard-section-heading"><h2 id="coming-up-heading">Coming up</h2><a class="text-link" href="{{ route('traveler.trips.index') }}">All trips</a></div>
                <ul class="mini-list">
                    @foreach($comingUp as $trip)
                        <li>
                            @if(isset($covers[$trip->id]))<img src="{{ $covers[$trip->id] }}" alt="" loading="lazy">@else<span class="thumb-empty"></span>@endif
                            <div><a href="{{ route('traveler.trips.show', $trip) }}">{{ $trip->title }}</a><span>{{ $route($trip) ?: 'No destination yet' }}</span></div>
                            <time datetime="{{ $trip->start_date->toDateString() }}">{{ $dates($trip) }}</time>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>

    @if($overlap || $outstanding)
        <section class="ui-card worth-checking" aria-labelledby="worth-checking-heading">
            <h2 id="worth-checking-heading">Worth checking</h2>
            @if($overlap)
                <div>
                    <p><strong>{{ $overlap['count'] }} of your trips overlap</strong>
                        <span>{{ $overlap['trip']->title }} ({{ $dates($overlap['trip']) }}) shares dates with {{ $overlap['count'] === 2 ? $overlap['other']->title : 'the other '.($overlap['count'] - 1) }}</span></p>
                    <a class="text-link" href="{{ route('traveler.trips.index') }}">Check dates</a>
                </div>
            @endif
            @if($outstanding)
                <div>
                    <p><strong>{{ implode(' + ', $outstanding['amounts']) }} outstanding</strong>
                        <span>Shared expenses, {{ $outstanding['trips']->count() === 1 ? $outstanding['trips'][0]->title : $outstanding['trips']->count().' trips' }}</span></p>
                    <a class="text-link" href="{{ $outstanding['trips']->count() === 1 ? route('traveler.expenses.show', $outstanding['trips'][0]) : route('traveler.expenses.index') }}">Open expenses</a>
                </div>
            @endif
        </section>
    @endif

    @if($draftTrips->isNotEmpty())
        <section class="dashboard-section" aria-labelledby="drafts-heading">
            <div class="dashboard-section-heading"><h2 id="drafts-heading">Current drafts</h2><a class="text-link" href="{{ route('traveler.trips.index', ['tab' => 'drafts']) }}">All drafts</a></div>
            <ul class="mini-list">
                @foreach($draftTrips as $trip)
                    <li>
                        <div><a href="{{ route('traveler.trips.show', $trip) }}">{{ $trip->title }}</a><span>{{ $trip->start_date->format('M j, Y') }} – {{ $trip->end_date->format('M j, Y') }} · {{ $trip->traveler_count }} {{ $trip->traveler_count === 1 ? 'traveler' : 'travelers' }}</span></div>
                        <a class="button button-outline button-small" href="{{ route('geographic.explore', ['trip_id' => $trip->id, 'catalog' => 'attractions']) }}">Choose stops</a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <div class="dash-row">
        @include('traveler.partials.recommendations')
        <section class="dashboard-section" id="saved-places" aria-labelledby="saved-heading">
            <div class="dashboard-section-heading"><h2 id="saved-heading">Saved</h2><a class="text-link" href="{{ route('traveler.saved-places.index') }}">View all</a></div>
            @if($savedItems->isNotEmpty())
                <ul class="mini-list">
                    @foreach($savedItems as $item)
                        <li>
                            @if($item['image'])<img src="{{ $item['image'] }}" alt="" loading="lazy">@else<span class="thumb-empty"></span>@endif
                            <div>@if($item['url'])<a href="{{ $item['url'] }}">{{ $item['title'] }}</a>@else<strong>{{ $item['title'] }}</strong>@endif<span>{{ $item['detail'] }}</span></div>
                        </li>
                    @endforeach
                </ul>
            @endif
            <p class="field-hint mt-2">{{ $savedPlaceCount > 0 ? 'You have '.number_format($savedPlaceCount).' saved '.($savedPlaceCount === 1 ? 'place' : 'places').'.' : 'No saved places yet. Save a place from its details page as you explore.' }}</p>
        </section>
    </div>
@endsection
