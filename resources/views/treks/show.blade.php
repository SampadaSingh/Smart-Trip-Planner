@extends(auth()->check() ? (auth()->user()->hasRole('admin') ? 'layouts.admin' : 'layouts.traveler') : 'layouts.marketing')
@section('title', $route->name.' | Smart Trip Planner')
@section('content')
<article @class(['treks-page trek-detail-page', 'site-container geographic-page' => !auth()->check()])>
    <a class="text-link" href="{{ route('packages.index', ['view' => 'all', 'type' => $route->route_type]) }}">← Treks &amp; packages</a>
    <header class="workspace-welcome mt-6">
        <div>
            <p class="eyebrow">{{ $route->isHike() ? 'Day hike' : 'Trek' }} · {{ $route->region }}</p>
            <h1>{{ $route->name }}</h1>
            <p>{{ $route->description }}</p>
        </div>
        @auth
            @if(auth()->user()->hasRole('traveler'))
                <form method="POST" action="{{ route('treks.plan', $route) }}">@csrf<button class="button button-primary" type="submit">Plan this {{ $route->isHike() ? 'hike' : 'trek' }}</button></form>
            @endif
        @else
            <a class="button button-primary" href="{{ route('register') }}">Sign up to plan this {{ $route->isHike() ? 'hike' : 'trek' }}</a>
        @endauth
    </header>
    @php
        $days_ = $route->dayCount();
    @endphp
    <p class="mb-3 text-sm"><strong>Price:</strong> {{ $reference ? $reference->price_currency.' '.number_format((float) $reference->published_price, 0).' per person (published package)' : 'Not listed' }}</p>
    @include('packages.partials.facts', ['facts' => [
        'Duration' => $days_ ? $days_.' '.Str::plural('day', $days_) : null,
        'Region' => $route->region,
        'Route' => $route->start_name ? $route->start_name.' → '.$route->end_name : null,
        'Difficulty' => in_array($route->difficulty, ['easy', 'moderate', 'hard'], true) ? ucfirst($route->difficulty) : null,
        'Highest point' => $route->max_altitude_m ? number_format($route->max_altitude_m).' m' : null,
        'Distance' => $route->total_distance_km ? '~'.round($route->total_distance_km).' km mapped walking' : null,
        'Best season' => $route->season_notes,
        'Accommodation' => $route->accommodation_summary ?? $route->stages->pluck('accommodation')->filter()->unique()->implode(', '),
        'Meals' => $route->meals_summary ?? $route->stages->pluck('meals')->filter()->unique()->implode(', '),
        'Transport' => $route->transport_summary ?? $route->access_notes,
        'Permits' => $route->permit_notes,
    ]])
    <div class="discovery-layout">
        <div>
            @include('treks.partials.stages', ['heading' => 'Day by day'])
        </div>
        @include('treks.partials.map')
    </div>
    <p class="source-note">Confirm times, permits and conditions locally before you go. Paths © OpenStreetMap contributors (ODbL). Dashed lines are straight-line estimates, not walkable paths.</p>
</article>
@endsection
