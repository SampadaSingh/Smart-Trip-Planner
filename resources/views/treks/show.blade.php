@extends(auth()->check() ? (auth()->user()->hasRole('admin') ? 'layouts.admin' : 'layouts.traveler') : 'layouts.marketing')
@section('title', $route->name.' | Smart Trip Planner')
@section('content')
@php
    $kind = $route->isHike() ? 'hike' : 'trek';
    $difficulty = in_array($route->difficulty, ['easy', 'moderate', 'hard'], true) ? ucfirst($route->difficulty) : null;
    $dayCount = $route->dayCount();
    $restDays = $route->stages->where('travel_mode', 'rest')->pluck('day_number')->unique()->count();
    $highest = $route->stages->sortByDesc('overnight_altitude_m')->first();
    $places = $route->stages->pluck('to_name')->filter()->unique()->values();
    $accommodation = $route->accommodation_summary ?: $route->stages->pluck('accommodation')->filter()->unique()->implode(', ');
    $meals = $route->meals_summary ?: $route->stages->pluck('meals')->filter()->unique()->implode(', ');
@endphp
<article @class(['treks-page detail-page', 'site-container geographic-page' => !auth()->check()])>
    <div class="detail-media">
        <header class="detail-head">
            <a class="detail-back" href="{{ route('packages.index', ['view' => 'all', 'type' => $route->route_type]) }}" aria-label="Back to treks and packages" title="Treks and packages"><x-planner-icon name="back" /></a>
            <div>
                <h1>{{ $route->name }}</h1>
                <p>{{ $route->isHike() ? 'Day hike' : 'Trek' }}@if($route->region) · {{ $route->region }}@endif</p>
            </div>
        </header>
        <x-detail.gallery :photos="$photos" :label="'Places along '.$route->name" />
        @if($photos)<p class="field-hint">Places near the route, from Wikimedia Commons.</p>@endif
    </div>

    <aside class="detail-side" aria-label="Price and key facts">
        <div class="booking">
            @if($reference)
                <p class="booking-lead">Foreign visitor, from</p>
                <p class="booking-price">{{ $reference->price_currency.' '.number_format((float) $reference->published_price, 0) }}</p>
                <p class="booking-lead">per person (published package)</p>
            @else
                <p class="booking-lead">Price not listed</p>
            @endif
            <div class="booking-actions">
                @auth
                    @if(auth()->user()->hasRole('traveler'))
                        <form method="POST" action="{{ route('treks.plan', $route) }}">@csrf<button class="button button-primary" type="submit">Plan this {{ $kind }}</button></form>
                    @endif
                @else
                    <a class="button button-primary" href="{{ route('register') }}">Sign up to plan this {{ $kind }}</a>
                @endauth
            </div>
        </div>
        <x-detail.facts :facts="[
            ['pin', 'Destination', $route->region],
            ['clock', 'Duration', $dayCount ? $dayCount.' '.Str::plural('day', $dayCount) : null],
            ['route', 'Start and end', $route->start_name ? $route->start_name.' → '.$route->end_name : null],
            ['mountain', 'Difficulty', $difficulty],
            ['altitude', 'Highest point', $route->max_altitude_m ? number_format($route->max_altitude_m).' m' : null],
            ['map', 'Distance', $route->total_distance_km ? '~'.round($route->total_distance_km).' km mapped walking' : null],
            ['sun', 'Best season', $route->season_notes],
        ]" />
    </aside>

    <div class="detail-body">
        <x-detail.tabs :tabs="['overview' => 'Overview', 'map' => 'Map', 'information' => 'Details']" :label="'About '.$route->name" />
        <div role="tabpanel" id="overview" aria-labelledby="overview-tab" tabindex="0">
            <p class="detail-text">{{ $route->description }}</p>
            <h2>Highlights</h2>
            <ul class="highlights">
                @if($highest?->overnight_altitude_m)<li><x-planner-icon name="altitude" /><span>Highest night at {{ $highest->to_name }}, {{ number_format($highest->overnight_altitude_m) }} m</span></li>@endif
                @if($restDays)<li><x-planner-icon name="sun" /><span>{{ $restDays }} rest {{ Str::plural('day', $restDays) }} to adjust</span></li>@endif
                @foreach($places as $place)<li><x-planner-icon name="pin" /><span>{{ $place }}</span></li>@endforeach
            </ul>
        </div>
        <div role="tabpanel" id="map" aria-labelledby="map-tab" hidden="until-found">
            @include('treks.partials.map')
        </div>
        <div role="tabpanel" id="information" aria-labelledby="information-tab" tabindex="0" hidden="until-found">
            <x-detail.facts class="facts-text" :facts="[
                ['bed', 'Accommodation', $accommodation],
                ['utensils', 'Meals', $meals],
                ['bus', 'Getting there and back', $route->transport_summary ?: $route->access_notes],
                ['shield', 'Permits', $route->permit_notes],
            ]" />
            <p class="source-note">Confirm times, permits and conditions locally before you go. Paths © OpenStreetMap contributors (ODbL).</p>
        </div>
    </div>

    <x-detail.plan :count="$days->count()">
        @include('treks.partials.stages')
    </x-detail.plan>
</article>
@endsection
