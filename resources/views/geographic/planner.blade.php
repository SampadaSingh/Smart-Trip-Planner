@extends('layouts.planner')
@section('title', 'Explore Nepal | Smart Itinerary Planner')
@section('content')
@php
    $canRoute = auth()->check() && auth()->user()->is_active;
    $traveler = $canRoute && auth()->user()->hasRole('traveler');
    $mapConfig = [
        'tiles' => config('geographic.tiles'), 'places' => $initialPlaces, 'markerLimit' => config('geographic.marker_limit', 250),
        'boundsUrl' => route($sourceCatalog ? 'api.osm.places.bounds' : 'api.places.bounds'), 'searchUrl' => route($sourceCatalog ? 'api.osm.places.search' : 'api.places.search'), 'nearbyUrl' => route($sourceCatalog ? 'api.osm.places.nearby' : 'api.places.nearby'),
        'geocodeUrl' => $canRoute ? route('api.geocode.search') : null, 'reverseUrl' => $canRoute ? route('api.geocode.reverse') : null,
        'routeUrl' => $canRoute ? route('api.routes.calculate') : null,
        'routeSegmentsUrl' => $canRoute ? route('api.routes.segments') : null,
        'routeOptimizeUrl' => $canRoute ? route('api.routes.optimize') : null,
        'trip' => $selectedTrip ? ['id'=>$selectedTrip->id, 'stopsUrl'=>route('traveler.trips.stops',$selectedTrip), 'selection'=>$tripSelection,
            'dates' => collect(Carbon\CarbonPeriod::create($selectedTrip->start_date, $selectedTrip->end_date))->map(fn ($date) => $date->format('Y-m-d'))->all(),
            'routeType'=>$selectedTrip->route_type, 'start'=>['latitude'=>$selectedTrip->start_latitude, 'longitude'=>$selectedTrip->start_longitude],
            'end'=>['latitude'=>$selectedTrip->end_latitude, 'longitude'=>$selectedTrip->end_longitude]] : null,
        'itineraryAdd' => $editableItinerary ? ['url' => route('traveler.itineraries.add', [$selectedTrip, $editableItinerary->id]),
            'revision' => $selectedTrip->input_revision, 'head' => $generationHead,
            'days' => $itineraryDays->map(fn ($day) => ['date' => $day->itinerary_date, 'number' => $day->day_number])->all()] : null,
    ];
@endphp
<div class="planner-shell planner-discovery-first" data-discovery data-planner-workspace data-view="{{ request('view') === 'route' || request()->has('profile') ? 'route' : 'explore' }}">
    <nav class="planner-rail" aria-label="Workspace navigation">
        <a class="planner-logo" href="{{ route('landing') }}" aria-label="Smart Itinerary Planner home" title="Home"><x-planner-icon name="mountain" /></a>
        <div class="planner-rail-links">
            <a href="{{ route('geographic.explore') }}" class="planner-rail-link is-active" aria-current="page" aria-label="Explore places" title="Explore places"><x-planner-icon name="search" /></a>
            <a href="{{ $canRoute ? route($traveler ? 'traveler.trips.index' : 'dashboard') : route('login') }}" class="planner-rail-link" aria-label="My trips" title="My trips"><x-planner-icon name="route" /></a>
            <a href="{{ $traveler ? route('traveler.saved-places.index') : ($canRoute ? route('admin.geographic.index') : route('login')) }}" class="planner-rail-link" aria-label="{{ $canRoute && !$traveler ? 'Geographic data' : 'Saved places' }}" title="{{ $canRoute && !$traveler ? 'Geographic data' : 'Saved places' }}"><x-planner-icon name="bookmark" /></a>
        </div>
        <a class="planner-avatar" href="{{ $canRoute ? route('dashboard') : route('login') }}" aria-label="{{ $canRoute ? 'Your account' : 'Sign in' }}" title="{{ $canRoute ? auth()->user()->name : 'Sign in' }}">{{ $canRoute ? mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) : 'S' }}</a>
    </nav>
    <header class="planner-topbar">
        <div class="planner-breadcrumb"><a href="{{ route('landing') }}">Smart Itinerary</a><span aria-hidden="true">/</span><strong>Explore Nepal</strong></div>
        <div class="planner-top-actions"><span class="planner-live-label"><span></span>Your next adventure starts here</span><a class="planner-account-button" href="{{ $canRoute ? route('dashboard') : route('login') }}">{{ $canRoute ? 'My workspace' : 'Sign in to plan' }}<x-planner-icon name="arrow" /></a></div>
    </header>
    <nav class="planner-view-switch" aria-label="Workspace panels">
        <button type="button" data-planner-view="explore" aria-pressed="{{ request('view') === 'route' || request()->has('profile') ? 'false' : 'true' }}"><x-planner-icon name="search" />Explore</button>
        <button type="button" data-planner-view="route" aria-pressed="{{ request('view') === 'route' || request()->has('profile') ? 'true' : 'false' }}"><x-planner-icon name="route" />Saved choices <span data-route-count>0</span></button>
        <button type="button" class="planner-map-tab" data-planner-view="map" aria-pressed="false"><x-planner-icon />Full map</button>
    </nav>
    <main class="planner-discovery" id="main-content" tabindex="-1">
        <div class="planner-discovery-heading"><h1>Explore places</h1><p>Find a stop, then view it on the map or add it to your trip.</p></div>
        @if($traveler)<form method="GET" action="{{ route('geographic.explore') }}" class="planner-trip-context"><input type="hidden" name="catalog" value="{{ $sourceCatalog ? 'sources' : 'attractions' }}"><div class="form-field"><label for="trip-selector">Planning for</label><select id="trip-selector" name="trip_id"><option value="">Preview only (unsaved)</option>@foreach($draftTrips as $draft)<option value="{{ $draft->id }}" @selected($selectedTrip?->id===$draft->id)>{{ $draft->title }}</option>@endforeach</select></div><div class="planner-trip-actions"><button class="button button-outline button-small" type="submit">Use trip</button><a class="text-link" href="{{ route('traveler.trips.create') }}">New trip</a></div>@if($selectedTrip)<p class="planner-trip-summary"><strong>{{ $selectedTrip->title }}</strong><span>{{ $selectedTrip->start_date?->format('M j') }} – {{ $selectedTrip->end_date?->format('M j, Y') }}</span><a class="text-link" href="{{ route('traveler.trips.show',$selectedTrip) }}">Back to trip overview</a>@if($editableItinerary)<a class="text-link" href="{{ route('traveler.itineraries.show', [$selectedTrip, $editableItinerary->id]) }}">Open itinerary</a>@endif</p>@endif</form>@else<a class="planner-trip-prompt" href="{{ route('login') }}">Sign in to save your choices <span aria-hidden="true">→</span></a>@endif
        <form method="GET" action="{{ route('geographic.explore') }}" data-place-search class="planner-search-form">
            @if($selectedTrip)<input type="hidden" name="trip_id" value="{{ $selectedTrip->id }}">@endif
            <div class="form-field"><label for="catalog-filter">Place catalog</label><select id="catalog-filter" name="catalog" data-catalog-switch><option value="sources" @selected($sourceCatalog)>Imported places · Unreviewed</option><option value="attractions" @selected(!$sourceCatalog)>Attraction catalog</option></select></div>
            <div class="planner-search-box"><x-planner-icon name="search" /><label for="place-query" class="sr-only">Destination or place name</label><input id="place-query" name="q" value="{{ request('q') }}" maxlength="120" placeholder="Search destinations & places" autocomplete="off" aria-controls="local-suggestions"><button type="submit" aria-label="Search places"><x-planner-icon name="arrow" /></button><ul id="local-suggestions" data-suggestions class="local-suggestions" aria-label="Local search suggestions" hidden></ul></div>
            <details class="planner-filters" @if(request()->filled('destination_id') || request()->filled('category_id') || request()->filled('category') || request()->filled('city') || request()->filled('country') || request()->filled('indoor_outdoor') || request()->filled('max_duration_minutes') || request()->filled('verification_status') || request()->filled('min_quality_score') || request()->filled('open_on') || request()->boolean('open_now') || request()->boolean('family_friendly') || request()->boolean('accessible_only') || request()->boolean('elderly_friendly') || request()->boolean('free_only') || request()->filled('max_fee')) open @endif><summary><x-planner-icon name="filter" />Refine your search<span>Filters</span></summary><div class="planner-filter-fields">
                @if(!$sourceCatalog)
                    <div class="form-field"><label for="destination-filter">Destination</label><x-destination-picker id="destination-filter" name="destination_id" :value="request('destination_id')" empty-label="All destinations" /></div>
                    <div class="form-field"><label for="indoor-outdoor-filter">Setting</label><select id="indoor-outdoor-filter" name="indoor_outdoor"><option value="">Indoor & outdoor</option><option value="indoor" @selected(request('indoor_outdoor')==='indoor')>Indoor</option><option value="outdoor" @selected(request('indoor_outdoor')==='outdoor')>Outdoor</option><option value="mixed" @selected(request('indoor_outdoor')==='mixed')>Mixed</option></select></div>
                    <div class="form-field"><label for="duration-filter">Max visit time</label><select id="duration-filter" name="max_duration_minutes"><option value="">Any duration</option><option value="60" @selected(request('max_duration_minutes')==='60')>Up to 60 min</option><option value="120" @selected(request('max_duration_minutes')==='120')>Up to 2 hours</option><option value="240" @selected(request('max_duration_minutes')==='240')>Up to 4 hours</option></select></div>
                    <div class="form-field"><label for="verification-filter">Verification status</label><select id="verification-filter" name="verification_status"><option value="">All records</option><option value="verified" @selected(request('verification_status')==='verified')>Verified</option><option value="published" @selected(request('verification_status')==='published')>Published</option><option value="needs_review" @selected(request('verification_status')==='needs_review')>Needs review</option></select></div>
                    <div class="form-field"><label for="quality-filter">Min quality score (%)</label><input id="quality-filter" type="number" name="min_quality_score" min="0" max="100" value="{{ request('min_quality_score') }}" placeholder="0–100"></div>
                    <div class="form-field"><label for="max-fee-filter">Max entrance fee (known NPR)</label><input id="max-fee-filter" type="number" name="max_fee" min="0" step="50" value="{{ request('max_fee') }}" placeholder="e.g. 1000"></div>
                    <div class="form-field"><label for="open-on-filter">Open on date (verified hours)</label><input id="open-on-filter" type="date" name="open_on" value="{{ request('open_on') }}"></div>
                    <div class="form-field flex flex-wrap gap-3 items-center">
                        <label class="inline-flex items-center gap-1"><input type="checkbox" name="open_now" value="1" @checked(request()->boolean('open_now'))> Open now</label>
                        <label class="inline-flex items-center gap-1"><input type="checkbox" name="family_friendly" value="1" @checked(request()->boolean('family_friendly'))> Family-friendly</label>
                        <label class="inline-flex items-center gap-1"><input type="checkbox" name="accessible_only" value="1" @checked(request()->boolean('accessible_only'))> Accessible</label>
                        <label class="inline-flex items-center gap-1"><input type="checkbox" name="elderly_friendly" value="1" @checked(request()->boolean('elderly_friendly'))> Elderly-friendly</label>
                        <label class="inline-flex items-center gap-1"><input type="checkbox" name="free_only" value="1" @checked(request()->boolean('free_only'))> Known free entry</label>
                    </div>
                @else
                    <div class="form-field"><label for="source-city">Source city (when recorded)</label><input id="source-city" name="city" maxlength="180" value="{{ request('city') }}"></div>
                    <div class="form-field"><label for="source-country">Country code</label><input id="source-country" name="country" maxlength="2" value="{{ request('country') }}" placeholder="NP"></div>
                @endif
                <div class="form-field"><label for="category-filter">Category</label><select id="category-filter" name="{{ $sourceCatalog ? 'category' : 'category_id' }}"><option value="">All categories</option>@foreach($categories as $category)<option value="{{ $sourceCatalog ? $category->slug : $category->id }}" @selected((string)request($sourceCatalog ? 'category' : 'category_id') === (string)($sourceCatalog ? $category->slug : $category->id))>{{ $category->name }}</option>@endforeach</select></div>
                <button class="button button-outline button-small" type="submit">Apply filters</button>
            </div></details>
        </form>
        @if($categories->isNotEmpty())<div class="planner-category-chips" aria-label="Quick category filters">@foreach($categories->take(5) as $category)<button type="button" data-planner-category="{{ $sourceCatalog ? $category->slug : $category->id }}" aria-pressed="{{ (string)request($sourceCatalog ? 'category' : 'category_id') === (string)($sourceCatalog ? $category->slug : $category->id) ? 'true' : 'false' }}">{{ $category->name }}</button>@endforeach</div>@endif
        @if($errors->any())<div class="notice notice-error" role="alert">{{ $errors->first() }}</div>@endif
        <div class="planner-results-heading"><h2>Places to explore</h2><span class="planner-result-badge" data-result-count>{{ $places->count() }}</span></div>
        <p data-search-status role="status" class="planner-search-status">{{ $places->count() }} {{ $sourceCatalog ? 'imported / unreviewed places' : 'attractions' }} on this page{{ $places->hasMorePages() ? '; more available' : '' }}.</p>
        <div data-place-list class="place-list planner-place-list">
            @forelse($places as $place)
                @php
                    $cardMedia = !$sourceCatalog ? ($place->media->firstWhere('is_primary', true) ?? $place->media->first()) : null;
                    $cardPhotoUrl = $cardMedia
                        ? $cardMedia->displayUrl()
                        : (!$sourceCatalog && $place->image_path ? asset($place->image_path) : null);
                @endphp
                <article class="place-list-item" data-place-card="{{ $sourceCatalog ? 'source_place:' : 'attraction:' }}{{ $place->id }}"><span class="planner-place-symbol" aria-hidden="true">⌖</span><div class="planner-place-copy"><span class="eyebrow">{{ $place->category?->name ?? 'Place' }}</span><small>{{ $sourceCatalog ? 'Imported · Unreviewed' : ucfirst(str_replace('_', ' ', $place->readiness_status ?? $place->verification_status ?? 'draft')).' · Quality '.($place->quality_score ?? 0).'%' }}</small><h2><a href="{{ route($sourceCatalog ? 'geographic.sources.show' : 'geographic.places.show', $place) }}">{{ $sourceCatalog ? $place->displayName() : $place->name }}</a></h2><p>{{ $sourceCatalog ? ($place->city ?? $place->country_code) : $place->destination?->name }}@if(!$sourceCatalog && $place->last_verified_at) · Verified {{ $place->last_verified_at->format('M j, Y') }}@elseif(!$sourceCatalog) · Unverified @endif</p>@if(!$sourceCatalog && $place->description)<p>{{ Illuminate\Support\Str::limit($place->description, 140) }}</p>@endif @if(!$sourceCatalog && $cardPhotoUrl)<figure><img class="itinerary-photo" src="{{ $cardPhotoUrl }}" alt="{{ $place->name }}" loading="lazy">@if($cardMedia)<figcaption class="field-hint">{{ $cardMedia->formattedAttribution() }}</figcaption>@endif</figure>@endif <button type="button" class="text-link" data-select-place="{{ $sourceCatalog ? 'source_place:' : 'attraction:' }}{{ $place->id }}">Show on map <span aria-hidden="true">↗</span></button>@if(!$sourceCatalog && $editableItinerary)<form method="POST" action="{{ route('traveler.itineraries.add', [$selectedTrip, $editableItinerary->id]) }}" class="mt-2 flex flex-wrap items-center gap-2">@csrf<input type="hidden" name="input_revision" value="{{ $selectedTrip->input_revision }}"><input type="hidden" name="generation_head" value="{{ $generationHead }}"><input type="hidden" name="attraction_id" value="{{ $place->id }}"><label for="add-day-{{ $place->id }}" class="sr-only">Trip date for {{ $place->name }}</label><select id="add-day-{{ $place->id }}" name="date" aria-label="Trip date for {{ $place->name }}">@foreach($itineraryDays as $day)<option value="{{ $day->itinerary_date }}">Day {{ $day->day_number }} · {{ $day->itinerary_date }}</option>@endforeach</select><button class="button button-outline button-small" type="submit">Add to date</button></form>@endif</div></article>
            @empty<div class="planner-empty"><div class="planner-empty-landscape" aria-hidden="true"><svg viewBox="0 0 200 110" fill="none"><circle cx="147" cy="28" r="13" fill="#f2d781"/><path d="M8 100 69 23l45 60 25-34 53 51" fill="#e3eee8"/><path d="m38 100 56-62 51 62" fill="#bfd9cb"/><path d="m69 23-17 22 17-7 14 4-14-19Z" fill="white"/><path d="M5 100h190" stroke="#a9c7b8"/><path d="M100 74c0 10-10 18-10 18S80 84 80 74a10 10 0 0 1 20 0Z" fill="#167c68"/><circle cx="90" cy="74" r="3" fill="white"/></svg></div><h3>Your next stop is out there.</h3><p>No places match this search. Try another destination or clear your filters.</p><a href="{{ route('geographic.explore') }}" class="text-link">Explore all places</a></div>@endforelse
        </div>
        <div data-place-pagination class="geographic-pagination">{{ $places->links() }}</div>
        <div class="planner-discovery-note"><x-planner-icon name="bookmark" /><p>Imported places require administrator promotion before trip storage. Incomplete attraction data remains visible as a planning warning.</p></div>
    </main>
    <aside class="planner-itinerary" aria-label="Your route">
        <header class="planner-route-heading"><div><span class="planner-route-icon"><x-planner-icon name="route" /></span><h2>Saved choices</h2></div><span class="planner-preview-badge"><span data-route-count>0</span> stops</span></header>
        <p class="planner-panel-description">{{ $selectedTrip ? 'Saved to '.$selectedTrip->title.'. Drag to reorder, then update the road route.' : 'Preview only. Select a trip to save stops across reloads.' }}</p>
        @if($canRoute)
            @if($selectedTrip)
                <section class="explore-day-picker" aria-label="Itinerary day">
                    <h3 class="explore-day-date" data-day-date aria-live="polite"></h3>
                    <div class="explore-day-tabs" data-day-tabs role="tablist" aria-label="Trip days"></div>
                    <p class="field-hint" data-day-summary></p>
                </section>
            @endif
            <div class="planner-route-empty" data-route-empty><h3>No stops yet</h3><p>Choose a place from Explore or the map, then add it to your trip.</p></div>
            <ol id="explore-day-plan" data-route-stops class="route-stop-list planner-route-stops" @if($selectedTrip) role="tabpanel" tabindex="0" @endif></ol>
            <form data-route-form class="planner-route-form"><div class="form-field"><label for="routing-profile">Travel by</label><select id="routing-profile" name="profile">@foreach(config('geographic.preview_profiles', ['driving', 'walking']) as $profile)<option value="{{ $profile }}" @selected(request('profile') === $profile)>{{ ucfirst($profile) }}</option>@endforeach</select></div><button class="button button-primary" type="submit">Show connected route<x-planner-icon name="arrow" /></button><button type="button" class="button button-outline" data-route-optimize>Optimize route</button><button type="button" class="planner-clear-button" data-route-clear>Clear stops</button></form>
            <ol data-route-legs class="route-leg-list" aria-label="Route legs"></ol>
            <p data-route-status class="route-summary" role="status">Add at least two stops to preview a route.</p>
            @if(!$selectedTrip)<details class="planner-location-tools"><summary><x-planner-icon name="plus" />Add an address or city</summary><form data-location-search><div class="form-field"><label for="address-query">Address or city in Nepal</label><input id="address-query" name="q" required minlength="3" maxlength="120" placeholder="Where would you like to go?"></div><button class="button button-outline button-small" type="submit">Find location</button></form><ul data-location-results class="location-results"></ul><button type="button" class="text-link" data-reverse-location>Identify map center</button><p data-location-status class="field-hint" role="status"></p></details>@else<p class="field-hint">Set trip start/end addresses and coordinates in trip settings.</p>@endif
        @else
            <div class="planner-route-empty"><h3>Sign in to save stops</h3><p>Choose places, arrange their order, and preview the road between them.</p><a class="button button-primary" href="{{ route('login') }}">Sign in to start planning<x-planner-icon name="arrow" /></a></div>
        @endif
    </aside>
    <section class="planner-map-stage" aria-label="Explore the map">
        <x-maps.interactive-map :config="$mapConfig" />
        <div class="planner-map-search"><button type="button" data-search-bounds><x-planner-icon name="search" />Search this area</button><details><summary title="Find nearby places"><x-planner-icon />Nearby</summary><div class="planner-nearby-options"><label for="nearby-radius">Search radius</label><select id="nearby-radius" data-nearby-radius>@foreach([500=>'500 m',1000=>'1 km',2000=>'2 km',5000=>'5 km',10000=>'10 km',25000=>'25 km'] as $value=>$label)<option value="{{ $value }}" @selected($value === 5000)>{{ $label }}</option>@endforeach</select><button type="button" data-search-nearby>Find nearby</button><p>From the selected place or map center.</p></div></details></div>
        <section class="selected-place planner-selected-place" data-selected-detail aria-label="Selected place" tabindex="-1"><span class="planner-map-hint-icon"><x-planner-icon /></span><div><h2>A whole map of possibilities.</h2><p>Choose a place to take a closer look.</p></div></section>
    </section>
</div>
@endsection
