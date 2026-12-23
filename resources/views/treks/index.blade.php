@extends(auth()->check() ? (auth()->user()->hasRole('admin') ? 'layouts.admin' : 'layouts.traveler') : 'layouts.marketing')
@section('title', 'Treks and hikes in Nepal | Smart Trip Planner')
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
        <ul class="trip-card-grid trek-card-grid">
            @forelse($routes as $route)
                @php
                    $days = $route->dayCount();
                    $package = $packages[$route->id] ?? null;
                    $rate = $local && $package ? \App\Services\TravelPackages\LocalPrice::for($package) : null;
                    $amount = $local ? ($rate ? \App\Services\TravelPackages\LocalPrice::text($rate) : null)
                        : ($package ? $package->price_currency.' '.number_format((float) $package->published_price, 0) : null);
                    $chips = [['label' => $route->isHike() ? 'Day hike' : 'Trek', 'tone' => 'kind']];
                    if (in_array($route->difficulty, ['easy', 'moderate', 'hard'], true)) {
                        $chips[] = ['label' => ucfirst($route->difficulty), 'tone' => $route->difficulty];
                    }
                    if ($route->max_altitude_m) {
                        $chips[] = ['label' => number_format($route->max_altitude_m).' m', 'tone' => 'alt'];
                    }
                    if ($route->total_distance_km) {
                        $chips[] = ['label' => '~'.round($route->total_distance_km).' km', 'tone' => 'plain'];
                    }
                @endphp
                <li class="trek-route-card">
                    <x-trip-card :kind="$route->isHike() ? 'hike' : 'trek'" :title="$route->name" :href="route('treks.show', $route)" heading-level="2"
                        :place="$route->region" :days="$days ?: null" :chips="$chips" :excerpt="$route->description"
                        :badges="$route->isWebReference() ? [['label' => 'Package', 'tone' => 'accent']] : []"
                        :price-lead="$amount ? ($local ? ($rate['estimated'] ? 'Local estimate' : 'Local rate') : 'Foreign visitor, from') : ($route->start_name ? 'Route' : null)"
                        :price="$amount"
                        :price-note="$amount ? 'per person · published package' : ($route->start_name ? $route->start_name.' → '.$route->end_name : null)"
                        :action="['label' => 'View route', 'method' => 'get', 'url' => route('treks.show', $route)]" />
                </li>
            @empty
                <li class="empty-state"><div><h2>No routes available yet</h2><p>The route catalog is being prepared. Try another route type or explore destinations while more routes are added.</p><a class="text-link" href="{{ route('geographic.explore') }}">Explore places →</a></div></li>
            @endforelse
        </ul>
        <aside class="trek-map-panel" aria-label="Route overview"><div class="trek-map-heading"><h2>Explore the routes</h2><p>Select a route on the map to see its stages.</p></div><x-maps.interactive-map :config="$mapConfig" /><p class="field-hint">Solid lines show mapped paths. Dashed lines connect stage locations and do not establish a walkable trail.</p></aside>
    </div>
    <p class="source-note">Stage times, altitudes, permits and seasonal notes are for planning only; confirm current conditions locally. Route paths © OpenStreetMap contributors (ODbL). Dashed lines are straight-line estimates where no mapped path is available.</p>
</article>
@endsection
