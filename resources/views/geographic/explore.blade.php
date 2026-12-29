@extends('layouts.marketing')
@section('title', 'Explore places | Smart Trip Planner')
@section('content')
@php
    $canRoute = auth()->check() && auth()->user()->is_active;
    $mapConfig = [
        'tiles' => config('geographic.tiles'), 'places' => $initialPlaces, 'markerLimit' => config('geographic.marker_limit', 250),
        'boundsUrl' => route('api.places.bounds'), 'searchUrl' => route('api.places.search'),
        'nearbyUrl' => route('api.places.nearby'),
        'geocodeUrl' => $canRoute ? route('api.geocode.search') : null,
        'reverseUrl' => $canRoute ? route('api.geocode.reverse') : null,
        'routeUrl' => $canRoute ? route('api.routes.calculate') : null,
        'seasonUrl' => route('api.season'),
        'routeSegmentsUrl' => $canRoute ? route('api.routes.segments') : null,
        'routeOptimizeUrl' => $canRoute ? route('api.routes.optimize') : null,
    ];
@endphp
<div class="site-container geographic-page" data-discovery>
    <header class="workspace-welcome">
        <div><p class="eyebrow">Explore at your own pace</p><h1>Find your next place.</h1><p>Discover places from our local catalog, explore what is nearby, and inspect supported road routes.</p></div>
        @auth @if(auth()->user()->hasRole('traveler'))<a class="button button-outline" href="{{ route('traveler.saved-places.index') }}">Saved places</a>@endif @endauth
    </header>
    <form method="GET" action="{{ route('geographic.explore') }}" class="geographic-search" data-place-search>
        <div class="form-field"><label for="place-query">Destination or place name</label><input id="place-query" name="q" value="{{ request('q') }}" maxlength="120" placeholder="Search the local catalog" autocomplete="off" aria-controls="local-suggestions"><ul id="local-suggestions" data-suggestions class="local-suggestions" aria-label="Local search suggestions" hidden></ul></div>
        <div class="form-field"><label for="destination-filter">Destination</label><x-destination-picker id="destination-filter" name="destination_id" :value="request('destination_id')" empty-label="All destinations" /></div>
        <div class="form-field"><label for="category-filter">Category</label><select id="category-filter" name="category_id"><option value="">All categories</option>@foreach($categories as $category)<option value="{{ $category->id }}" @selected((string)request('category_id') === (string)$category->id)>{{ $category->name }}</option>@endforeach</select></div>
        <button class="button button-primary" type="submit">Search places</button>
    </form>
    @if($errors->any())<div class="notice notice-error" role="alert">{{ $errors->first() }}</div>@endif
    <div class="map-search-actions">
        <button type="button" class="button button-outline button-small" data-search-bounds>Search this map area</button>
        <div class="nearby-controls"><label for="nearby-radius">Nearby radius</label><select id="nearby-radius" data-nearby-radius>@foreach([500=>'500 m',1000=>'1 km',2000=>'2 km',5000=>'5 km',10000=>'10 km',25000=>'25 km'] as $value=>$label)<option value="{{ $value }}" @selected($value===5000)>{{ $label }}</option>@endforeach</select><button type="button" class="quiet-button" data-search-nearby>Find nearby</button></div>
        <p class="field-hint">Nearby uses the selected place or map center. Distances are straight-line proximity.</p>
    </div>
    <p data-search-status role="status" class="field-hint">{{ $places->total() }} catalog places. Missing details are shown as unavailable.</p>
    <div class="discovery-layout">
        <section aria-label="Places" class="discovery-list-panel">
            <div data-place-list class="place-list">
                @forelse($places as $place)
                    <article class="place-list-item" data-place-card="{{ $place->id }}"><span class="eyebrow">{{ $place->category?->name ?? 'Uncategorized' }}</span><h2><a href="{{ route('geographic.places.show', $place) }}">{{ $place->name }}</a></h2><p>{{ $place->destination?->name }}</p><button type="button" class="text-link" data-select-place="{{ $place->id }}">Show on map <span aria-hidden="true">→</span></button></article>
                @empty<div class="empty-state"><div><h2>No matching places yet</h2><p>Try another destination or category. Administrators can import and review additional places.</p></div></div>@endforelse
            </div>
            <div data-place-pagination class="geographic-pagination">{{ $places->links() }}</div>
        </section>
        <div class="discovery-map-column">
            <x-maps.interactive-map :config="$mapConfig" />
            <section class="selected-place" data-selected-detail aria-label="Selected place" tabindex="-1"><h2>Select a place</h2><p>Choose a place from the list or map to inspect its details.</p></section>
        </div>
    </div>
    @if($canRoute)
        <section class="geographic-tools" aria-label="Location and road route tools">
            <div><p class="eyebrow">Find a location</p><h2>Search an address or city</h2><form data-location-search class="geographic-inline-form"><div class="form-field"><label for="address-query">Address or city in Nepal</label><input id="address-query" name="q" required minlength="3" maxlength="120"></div><button class="button button-outline" type="submit">Find location</button></form><p class="field-hint">Location lookups run only when submitted. Local suggestions above use our stored catalog.</p><ul data-location-results class="location-results"></ul><button type="button" class="text-link" data-reverse-location>Identify map center</button><p data-location-status class="field-hint" role="status"></p></div>
            <div><p class="eyebrow">Supported roads</p><h2>Preview a road route</h2><p class="field-hint">Add places or found locations in travel order, from origin to destination. Each attraction-to-attraction leg is shown with its own distance and travel time. Up to 10 stops.</p><ol data-route-stops class="route-stop-list"></ol><form data-route-form><div class="form-field"><label for="routing-profile">Travel profile</label><select id="routing-profile" name="profile">@foreach(config('geographic.preview_profiles', ['driving', 'walking']) as $profile)<option value="{{ $profile }}">{{ ucfirst($profile) }}</option>@endforeach</select></div><div class="flex flex-wrap gap-3 mt-4"><button class="button button-primary" type="submit">Show connected route</button><button type="button" class="button button-outline" data-route-optimize>Optimize route</button><button type="button" class="button button-outline" data-route-clear>Clear stops</button></div></form><ol data-route-legs class="route-leg-list" aria-label="Route legs"></ol><p data-route-status class="route-summary" role="status">Select an origin and destination to begin.</p><p class="field-hint">Road lines follow the nearest mapped road. A place pin may be a representative map center rather than its exact entrance.</p></div>
        </section>
    @else
        <p class="notice notice-success"><a class="text-link" href="{{ route('login') }}">Log in</a> to search addresses, save places and preview supported road routes.</p>
    @endif
</div>
@endsection
