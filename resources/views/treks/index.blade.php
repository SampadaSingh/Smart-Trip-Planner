@extends('layouts.marketing')
@section('title', 'Treks and hikes in Nepal | Smart Itinerary Planner')
@section('content')
<article class="site-container geographic-page">
    <header class="workspace-welcome">
        <div>
            <p class="eyebrow">Trekking and hiking routes</p>
            <h1>Treks &amp; hikes</h1>
            <p>Well-known multi-day treks and day hikes with typical stages and overnight villages. Stage times, altitudes and permits come from typical published itineraries and are not verified; check locally before you go.</p>
        </div>
    </header>
    <nav class="mb-4 flex flex-wrap gap-2 text-sm" aria-label="Route type">
        <a class="quiet-button" href="{{ route('treks.index') }}" @if(! $type) aria-current="page" @endif>All</a>
        <a class="quiet-button" href="{{ route('treks.index', ['type' => 'trek']) }}" @if($type === 'trek') aria-current="page" @endif>Multi-day treks</a>
        <a class="quiet-button" href="{{ route('treks.index', ['type' => 'hike']) }}" @if($type === 'hike') aria-current="page" @endif>Day hikes</a>
    </nav>
    <div class="discovery-layout">
        <ul class="m-0 grid list-none gap-3 p-0">
            @forelse($routes as $route)
                <li class="rounded border border-slate-200 p-4">
                    <a class="text-link font-semibold" href="{{ route('treks.show', $route) }}">{{ $route->name }}</a>
                    <p class="field-hint mt-1 text-sm">
                        {{ $route->isHike() ? 'Day hike' : 'Trek' }} · {{ $route->region }} ·
                        {{ $route->dayCount() }} {{ Str::plural('day', $route->dayCount()) }} · {{ ucfirst($route->difficulty ?? 'moderate') }}
                        @if($route->max_altitude_m) · max {{ number_format($route->max_altitude_m) }} m @endif
                        @if($route->total_distance_km) · ~{{ round($route->total_distance_km) }} km mapped walking @endif
                    </p>
                    <p class="mt-1 text-sm">{{ $route->start_name }} → {{ $route->end_name }}</p>
                </li>
            @empty
                <li class="field-hint">No routes imported yet. Run <code>php artisan catalog:import-treks</code>.</li>
            @endforelse
        </ul>
        <x-maps.interactive-map :config="$mapConfig" />
    </div>
    <p class="source-note">Route paths © OpenStreetMap contributors (ODbL), routed with the public walking router. Dashed lines are straight-line estimates where no mapped path was found.</p>
</article>
@endsection
