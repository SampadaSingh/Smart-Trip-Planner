@extends(auth()->check() ? (auth()->user()->hasRole('admin') ? 'layouts.admin' : 'layouts.traveler') : 'layouts.marketing')
@section('title', 'Treks and hikes in Nepal | Smart Itinerary Planner')
@section('content')
<article @class(['treks-page', 'site-container geographic-page' => !auth()->check()])>
    <header class="workspace-welcome">
        <div>
            <p class="eyebrow">Trekking and hiking routes</p>
            <h1>Treks &amp; hikes</h1>
            <p>Find a day on the trails or a longer mountain journey. Compare routes, explore their stages, and save a trip to your workspace.</p>
        </div>
    </header>
    <nav class="trek-filter-tabs" aria-label="Route type">
        <a href="{{ route('treks.index') }}" @if(! $type) aria-current="page" @endif>All routes</a>
        <a href="{{ route('treks.index', ['type' => 'trek']) }}" @if($type === 'trek') aria-current="page" @endif>Multi-day treks</a>
        <a href="{{ route('treks.index', ['type' => 'hike']) }}" @if($type === 'hike') aria-current="page" @endif>Day hikes</a>
        <span>{{ $routes->count() }} {{ Str::plural('route', $routes->count()) }} available</span>
    </nav>
    <div class="trek-catalog-layout">
        <ul class="trek-card-list">
            @forelse($routes as $route)
                <li class="trek-route-card">
                    <div class="trek-card-top"><span class="trek-kind">{{ $route->isHike() ? 'Day hike' : 'Multi-day trek' }}</span><span>{{ $route->region }}</span></div>
                    <h2><a href="{{ route('treks.show', $route) }}">{{ $route->name }}</a></h2>
                    <p class="trek-description">{{ $route->description }}</p>
                    <p class="field-hint mt-1 text-sm">
                        {{ $route->isHike() ? 'Day hike' : 'Trek' }} · {{ $route->region }} ·
                        {{ $route->dayCount() }} {{ Str::plural('day', $route->dayCount()) }} · {{ ucfirst($route->difficulty ?? 'moderate') }}
                        @if($route->max_altitude_m) · max {{ number_format($route->max_altitude_m) }} m @endif
                        @if($route->total_distance_km) · ~{{ round($route->total_distance_km) }} km mapped walking @endif
                    </p>
                    <p class="mt-1 text-sm">{{ $route->start_name }} → {{ $route->end_name }}</p>
                    <div class="trek-card-footer"><span>{{ $route->total_distance_km ? 'Includes mapped walking paths' : 'Stage plan · paths not mapped' }}</span><a class="button button-outline button-small" href="{{ route('treks.show', $route) }}">View route →</a></div>
                </li>
            @empty
                <li class="empty-state"><div><h2>No routes available yet</h2><p>The route catalog is being prepared. Try another route type or explore destinations while more routes are added.</p><a class="text-link" href="{{ route('geographic.explore') }}">Explore places →</a></div></li>
            @endforelse
        </ul>
        <aside class="trek-map-panel" aria-label="Route overview"><div class="trek-map-heading"><h2>Explore the routes</h2><p>Select a route on the map to see its stages.</p></div><x-maps.interactive-map :config="$mapConfig" /><p class="field-hint">Solid lines show sourced paths. Dashed lines connect stage locations and do not establish a walkable trail.</p></aside>
    </div>
    <p class="source-note">Stage times, altitudes, permits and seasonal notes are unverified planning references; confirm current conditions locally. Route paths © OpenStreetMap contributors (ODbL). Dashed lines are straight-line estimates where no mapped path is available.</p>
</article>
@endsection
