@extends('layouts.traveler')

@section('title', 'Your dashboard')
@section('main_class', 'workspace-dashboard')

@section('content')
    <section class="workspace-welcome">
        <div>
            <p class="eyebrow">Your travel workspace</p>
            <h1>Welcome, {{ auth()->user()->name }}.</h1>
            <p>Pick up where you left off or start exploring places for a future trip.</p>
        </div>
        <a class="button button-primary" href="{{ route('traveler.trips.create') }}">Plan a new trip <span aria-hidden="true">&rarr;</span></a>
    </section>

    @if (session('status'))
        <div class="notice notice-success" role="status">{{ session('status') }}</div>
    @endif

    @include('traveler.partials.trip-invitations')

    <section class="dashboard-summary" aria-label="Trip summary">
        <div class="summary-item">
            <span class="summary-number">{{ $tripCount }}</span>
            <span class="summary-label">Saved trip plans</span>
        </div>
        <p>Plan a trip, set your travel preferences and choose stops in Explore.</p>
    </section>

    <section class="dashboard-section" id="my-trips">
        <div class="dashboard-section-heading">
            <div>
                <p class="eyebrow">Your plans</p>
                <h2>Upcoming and ongoing trips</h2>
            </div>
        </div>
        @if ($ongoingTrips->isNotEmpty())
            <div class="trip-list">
                @foreach ($ongoingTrips as $trip)
                    <article class="trip-row">
                        <div>
                            <span class="trip-status">Current</span>
                            <h3><a href="{{ route('traveler.trips.show', $trip) }}">{{ $trip->title }}</a></h3>
                            <p>{{ $trip->start_date->format('M j, Y') }} – {{ $trip->end_date->format('M j, Y') }}</p>
                        </div>
                    </article>
                @endforeach
            </div>
        @elseif ($upcomingTrips->isNotEmpty())
            <div class="trip-list">
                @foreach ($upcomingTrips as $trip)
                    <article class="trip-row">
                        <div>
                            <span class="trip-status">Upcoming · {{ ucfirst($trip->trip_type) }}</span>
                            <h3><a href="{{ route('traveler.trips.show', $trip) }}">{{ $trip->title }}</a></h3>
                            <p>{{ $trip->start_date->format('M j, Y') }} – {{ $trip->end_date->format('M j, Y') }}</p>
                        </div>
                    </article>
                @endforeach
            </div>
        @else
            <div class="empty-state">
                <span class="empty-state-mark" aria-hidden="true">+</span>
                <div>
                    <h3>No trips planned yet</h3>
                    <p>Create a trip to keep dates, preferences and selected stops together.</p>
                    <a class="text-link" href="{{ route('geographic.explore') }}">Explore destinations <span aria-hidden="true">&rarr;</span></a>
                </div>
            </div>
        @endif
    </section>

    <section class="dashboard-section"><div class="dashboard-section-heading"><h2>Current drafts</h2><a class="text-link" href="{{ route('traveler.trips.index') }}">View all trips</a></div><div class="trip-list">@forelse($draftTrips as $trip)<article class="trip-row"><div><h3><a class="text-link" href="{{ route('traveler.trips.show',$trip) }}">{{ $trip->title }}</a></h3><p>{{ $trip->start_date->format('M j, Y') }} – {{ $trip->end_date->format('M j, Y') }} · {{ $trip->traveler_count }} travelers · Revision {{ $trip->input_revision }}</p></div><a class="button button-outline button-small" href="{{ route('geographic.explore',['trip_id'=>$trip->id,'catalog'=>'attractions']) }}">Choose stops</a></article>@empty<p class="quiet-empty">No drafts yet. Use Plan a new trip to get started.</p>@endforelse</div></section>

    @include('traveler.partials.recommendations')
    <div class="dashboard-two-column">
        <section class="dashboard-section" id="recent-trips">
            <div class="dashboard-section-heading">
                <div>
                    <p class="eyebrow">Recently updated</p>
                    <h2>Recent trips</h2>
                </div>
            </div>
            @if ($recentTrips->isNotEmpty())
                <ul class="recent-trip-list">
                    @foreach ($recentTrips as $trip)
                        <li>
                            <span><strong><a href="{{ route('traveler.trips.show', $trip) }}">{{ $trip->title }}</a></strong><small>{{ ucfirst($trip->status) }} · {{ ucfirst($trip->trip_type) }}</small></span>
                            <span>{{ $trip->start_date->format('M j') }}</span>
                        </li>
                    @endforeach
                </ul>
            @else
                <p class="quiet-empty">Your saved trip history will appear here after you create a trip.</p>
            @endif
        </section>

        <section class="dashboard-section" id="saved-places">
            <div class="dashboard-section-heading">
                <div>
                    <p class="eyebrow">Keep ideas close</p>
                    <h2>Saved places</h2>
                </div>
            </div>
            @if($savedPlaceCount > 0)
                <p class="quiet-empty">You have {{ number_format($savedPlaceCount) }} saved {{ $savedPlaceCount === 1 ? 'place' : 'places' }}.</p>
                <a class="text-link" href="{{ route('traveler.saved-places.index') }}">View saved places <span aria-hidden="true">&rarr;</span></a>
            @else
                <p class="quiet-empty">No saved places yet. Save a place from its details page as you explore.</p>
            @endif
            <a class="text-link" href="{{ route('geographic.explore') }}">Explore destinations <span aria-hidden="true">&rarr;</span></a>
        </section>
    </div>

    <section class="dashboard-section planning-shortcuts" id="explore">
        <div>
            <p class="eyebrow">A good place to begin</p>
            <h2>Find a place worth exploring</h2>
            <p>Search destinations and places in the local catalog, discover nearby attractions, and save ideas for your next trip.</p>
        </div>
        <a class="button button-outline" href="{{ route('geographic.explore') }}">Explore places</a>
    </section>
@endsection
