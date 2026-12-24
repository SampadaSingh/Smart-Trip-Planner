@extends('layouts.traveler')

@section('title', 'My Trips')

@section('content')
    @php
        $empty = [
            'upcoming' => ['No upcoming trips yet.', 'Start planning your next journey.'],
            'current' => ["You don't have any ongoing trips.", null],
            'history' => ['Your completed journeys will appear here.', null],
            'drafts' => ["You don't have any unfinished itineraries.", null],
            'archived' => ['No archived trips.', null],
        ][$tab];
        $lifecycle = app(\App\Services\TripLifecycle::class);
    @endphp

    <header class="trips-header">
        <div>
            <h1>My Trips</h1>
            <p>Manage your upcoming journeys and travel history.</p>
        </div>
        <a class="button button-primary button-small" href="{{ route('traveler.trips.create') }}"><span aria-hidden="true">+</span> Create New Trip</a>
    </header>

    @if(session('status'))<p class="notice notice-success" role="status">{{ session('status') }}</p>@endif
    @if($errors->any())<p class="notice notice-error" role="alert">{{ $errors->first() }}</p>@endif

    <nav class="trips-tabs" aria-label="Trip lists">
        @foreach(['upcoming' => 'Upcoming', 'current' => 'Current', 'history' => 'History'] as $key => $label)
            <a href="{{ route('traveler.trips.index', $key === 'upcoming' ? [] : ['tab' => $key]) }}" @class(['trips-tab', 'is-current' => $tab === $key]) @if($tab === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
        <span class="trips-tabs__secondary">
            @foreach(['drafts' => 'Drafts', 'archived' => 'Archived'] as $key => $label)
                <a href="{{ route('traveler.trips.index', ['tab' => $key]) }}" @class(['trips-tab', 'is-current' => $tab === $key]) @if($tab === $key) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </span>
    </nav>

    @if($trips->isEmpty())
        <div class="trips-empty">
            <p>{{ $empty[0] }}</p>
            @if($empty[1])<p>{{ $empty[1] }}</p>@endif
        </div>
    @else
        <ul class="trips-list">
            @foreach($trips as $trip)
                @php
                    $places = $trip->destinations->pluck('name')->whenEmpty(fn () => collect([$trip->primaryDestination?->name ?? $trip->trekkingRoute?->region]))->filter();
                    $open = route($tab === 'drafts' ? 'traveler.trips.edit' : 'traveler.trips.show', $trip);
                @endphp
                <li class="trips-item" data-trip-card="{{ $trip->id }}">
                    <a class="trips-item__cover" href="{{ $open }}" tabindex="-1" aria-hidden="true">
                        {{-- The drawing stays underneath, so a missing or unreachable photo never leaves a blank box. --}}
                        <svg viewBox="0 0 400 300" preserveAspectRatio="xMidYMax slice" focusable="false"><path d="M0 300V225l90-80 58 48 94-105 78 88 50-37 30 26v135z"/></svg>
                        @if(isset($covers[$trip->id]))<img src="{{ $covers[$trip->id] }}" alt="" loading="lazy" decoding="async">@endif
                    </a>
                    <div class="trips-item__body">
                        <div class="trips-item__text">
                            <h2><a href="{{ $open }}">{{ $trip->title }}</a></h2>
                            <p>{{ $places->take(3)->implode(' → ') ?: 'No destination yet' }}@if($places->count() > 3) +{{ $places->count() - 3 }}@endif</p>
                            <p><time datetime="{{ $trip->start_date->toDateString() }}">{{ $trip->start_date->format($trip->start_date->year === $trip->end_date->year ? 'M j' : 'M j, Y') }}</time> – <time datetime="{{ $trip->end_date->toDateString() }}">{{ $trip->end_date->format('M j, Y') }}</time>@if($tab === 'current') · Day {{ $lifecycle->dayNumber($trip) }} of {{ (int) $trip->start_date->diffInDays($trip->end_date) + 1 }}@endif</p>
                        </div>
                        @include('traveler.trips.actions', ['trip' => $trip, 'activeItineraryId' => $itineraries[$trip->id] ?? null, 'onTripPage' => false])
                    </div>
                </li>
            @endforeach
        </ul>
        <div class="trips-pagination">{{ $trips->links() }}</div>
    @endif

    @include('traveler.trips.confirm-dialog')
@endsection
