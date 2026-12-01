@extends('layouts.traveler')

@section('title', 'Your dashboard')

@section('content')
    <section class="workspace-welcome">
        <div>
            <p class="eyebrow">Your travel workspace</p>
            <h1>Welcome, {{ auth()->user()->name }}.</h1>
            <p>Pick up where you left off or start exploring places for a future trip.</p>
        </div>
        <a class="button button-primary" href="{{ route('traveler.dashboard') }}#my-trips">Plan a new trip <span aria-hidden="true">&rarr;</span></a>
    </section>

    @if (session('status'))
        <div class="alert alert-success" role="status">{{ session('status') }}</div>
    @endif

    <section class="dashboard-summary" aria-label="Trip summary">
        <div class="summary-item">
            <span class="summary-number">{{ $tripCount }}</span>
            <span class="summary-label">Saved trip plans</span>
        </div>
        <p>Trip creation is the next planning module. Your workspace will show saved itineraries here as you create them.</p>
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
                            <span class="trip-status">Ongoing</span>
                            <h3>{{ $trip->title }}</h3>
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
                            <span class="trip-status">{{ ucfirst($trip->status) }} · {{ ucfirst($trip->trip_type) }}</span>
                            <h3>{{ $trip->title }}</h3>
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
                    <p>When you create a trip, its dates and status will appear here. For now, explore the initial destination focus.</p>
                    <a class="text-link" href="{{ route('landing') }}#destinations">Explore Kathmandu Valley and Pokhara <span aria-hidden="true">&rarr;</span></a>
                </div>
            </div>
        @endif
    </section>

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
                            <span><strong>{{ $trip->title }}</strong><small>{{ ucfirst($trip->status) }} · {{ ucfirst($trip->trip_type) }}</small></span>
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
            <p class="quiet-empty">Place discovery and saved-place storage are part of the next data module. No sample places have been added to your account.</p>
            <a class="text-link" href="{{ route('landing') }}#destinations">Explore destinations <span aria-hidden="true">&rarr;</span></a>
        </section>
    </div>

    <section class="dashboard-section planning-shortcuts" id="explore">
        <div>
            <p class="eyebrow">A good place to begin</p>
            <h2>Explore the first curated regions</h2>
            <p>Kathmandu Valley and Pokhara are the initial focus. Destination records and attraction discovery will be connected in the next module.</p>
        </div>
        <a class="button button-outline" href="{{ route('landing') }}#destinations">See destination overview</a>
    </section>
@endsection
