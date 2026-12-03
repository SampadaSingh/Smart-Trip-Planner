@php
    $palette = ['#167c68', '#8054b3', '#287bb5', '#b66b22', '#bd4771'];
    $mapDays = [];
    foreach ($days as $index => $day) {
        $color = $palette[$index % count($palette)];
        $points = collect($presentation['points'] ?? []);
        $stopNumber = 0;
        $items = collect($stops->get($day->id, []))->values()->map(function ($stop, $index) use ($points, $attractions, &$stopNumber) {
            $place = $attractions->get($stop->attraction_id);
            $point = $stop->attraction_id ? $points->get('place-'.$stop->attraction_id) : $points->first(fn ($point) => ($point['label'] ?? null) === $stop->title_override);
            return ['id' => 'stop-'.$stop->id, 'number' => $stop->stop_type === 'rest' ? null : ++$stopNumber, 'name' => $stop->title_override ?? ucfirst($stop->stop_type),
                'latitude' => $point['latitude'] ?? $place?->latitude, 'longitude' => $point['longitude'] ?? $place?->longitude,
                'visited' => $stop->status === 'completed'];
        });
        $byStopId = collect($stops->get($day->id, []))->values()->mapWithKeys(fn ($stop, $i) => [$stop->id => $items[$i]]);
        $mapDays[] = ['id' => (string) $day->id, 'color' => $color, 'stops' => $items, 'routes' => collect($routes->get($day->id, []))->map(fn ($leg) => [
            'id' => $leg->id, 'points' => [$byStopId->get($leg->from_stop_id), $byStopId->get($leg->to_stop_id)], 'profile' => $leg->routing_profile,
            'geometry' => json_decode($leg->geometry_json ?? 'null', true), 'status' => $leg->route_status,
            'distance' => $leg->distance_km, 'provider' => $leg->routing_provider, 'notes' => $leg->notes,
        ])];
    }
    $explorePoints = $explore->values()->map(fn ($place, $index) => ['id' => 'explore-'.$place->id, 'number' => $index + 1, 'name' => $place->name,
        'latitude' => $place->latitude, 'longitude' => $place->longitude]);
    $workspaceConfig = ['tiles' => config('geographic.tiles'), 'routeUrl' => route('api.routes.calculate'), 'itinerary' => ['days' => $mapDays, 'explore' => $explorePoints]];
    $editorEnabled = auth()->user()?->can('update', $trip) && in_array($version->status, ['active', 'draft'], true) && !$stale;
@endphp
<section class="itinerary-workspace" data-itinerary-workspace data-mobile-panel="day" @if($editorEnabled) data-edit-url="{{ route('traveler.itineraries.edit', [$trip, $version->id]) }}" data-edit-revision="{{ $trip->input_revision }}" data-edit-head="{{ $latest }}" @endif>
    <nav class="itinerary-mobile-controls" aria-label="Itinerary panels">
        <button type="button" data-itinerary-panel="day" aria-pressed="true">Day</button>
        <button type="button" data-itinerary-panel="map" aria-pressed="false">Map</button>
    </nav>
    <div class="itinerary-sidebar">
        @if($editorEnabled)<div class="rounded-lg border border-slate-200 p-3"><h2 class="font-semibold">Edit this itinerary</h2><p class="field-hint">Move attraction cards by dragging or use the move buttons. The map shows the saved plan until you save a proposal.</p><div class="mt-3 flex flex-wrap gap-2"><button class="button button-primary button-small" type="button" data-save-itinerary>Save as proposal</button></div><p class="field-hint mt-2" role="status" data-edit-status>No changes saved yet.</p></div>@endif
        <p class="field-hint">{{ $trip->start_date?->format('M j, Y') }} – {{ $trip->end_date?->format('M j, Y') }} · {{ $timezone }}</p>
        @if($trip->budget_amount !== null)<p class="field-hint">Trip budget: {{ $trip->budget_currency }} {{ number_format((float) $trip->budget_amount, 2) }}</p>@endif
        <nav class="itinerary-day-tabs" aria-label="Choose itinerary day or explore attractions">
            @foreach($days as $index => $day)
                <button type="button" data-itinerary-context="{{ $day->id }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}" style="--day-color: {{ $palette[$index % count($palette)] }}">Day {{ $day->day_number }}</button>
            @endforeach
            <button type="button" data-itinerary-context="explore" aria-pressed="false">Explore Attractions</button>
        </nav>
        @foreach($days as $index => $day)
            @php($displayStops = collect($mapDays[$index]['stops'])->keyBy('id'))
            <section data-itinerary-day="{{ $day->id }}" data-itinerary-date="{{ $day->itinerary_date }}" @if(!$loop->first) hidden @endif style="--day-color: {{ $palette[$index % count($palette)] }}">
                <h2 class="itinerary-day-title">Day {{ $day->day_number }} · {{ Carbon\CarbonImmutable::parse($day->itinerary_date)->format('D, M j, Y') }}</h2>
                <p>{{ $day->title }} · {{ $version->currency }} {{ number_format((float) $day->estimated_cost, 2) }}</p>
                <p class="field-hint">{{ substr($day->start_time ?? '', 0, 5) }}–{{ substr($day->end_time ?? '', 0, 5) }} · {{ collect($routes->get($day->id, []))->sum('distance_km') }} km by road · {{ collect($routes->get($day->id, []))->sum('duration_minutes') }} min travel</p>
                @if($editorEnabled)<button type="button" class="button button-outline button-small mt-2" data-optimize-day="{{ $day->itinerary_date }}">Optimize this day</button>@endif
                <ol class="itinerary-cards" data-edit-list="{{ $day->itinerary_date }}">
                    @foreach($stops->get($day->id, []) as $stop)
                        @php($place = $attractions->get($stop->attraction_id))
                        <li class="itinerary-card {{ $stop->status === 'completed' ? 'is-visited' : '' }} {{ $stop->stop_type === 'rest' ? 'itinerary-break' : '' }}" @if($stop->stop_type !== 'rest') data-itinerary-card="stop-{{ $stop->id }}" @endif @if($editorEnabled && $stop->stop_type === 'attraction') data-visit-id="place-{{ $stop->attraction_id }}" draggable="true" @endif>
                            @if($stop->stop_type === 'rest')<p>{{ $stop->title_override ?? 'Rest' }}</p>@else
                            <button type="button" class="itinerary-card-select" data-itinerary-select="stop-{{ $stop->id }}" aria-pressed="false"><span class="itinerary-number">{{ $displayStops['stop-'.$stop->id]['number'] }}</span><span>{{ $stop->title_override ?? ucfirst($stop->stop_type) }}</span></button>
                            @endif
                            @include('traveler.trips.itinerary-place', ['place' => $place])
                            <p>{{ $time($stop->planned_arrival, $day->itinerary_date) }}–{{ $time($stop->planned_departure, $day->itinerary_date) }} @if($stop->visit_duration_minutes !== null) · {{ $stop->visit_duration_minutes }} min @endif</p>
                            <p class="field-hint">{{ $stop->status === 'completed' ? 'Visited' : ucfirst(str_replace('_', ' ', $stop->status)) }}@if($stop->stop_type === 'attraction' && !$stop->is_optional) · Mandatory @endif</p>
                            @if($editorEnabled && $stop->stop_type === 'attraction')<div class="itinerary-edit-actions" aria-label="Move {{ $stop->title_override }}"><span class="itinerary-drag-handle" draggable="true" aria-hidden="true">⋮⋮ Drag</span><button type="button" data-move="up" aria-label="Move {{ $stop->title_override }} up">↑ Up</button><button type="button" data-move="down" aria-label="Move {{ $stop->title_override }} down">↓ Down</button><button type="button" data-move="previous" aria-label="Move {{ $stop->title_override }} to previous day">← Day</button><button type="button" data-move="next" aria-label="Move {{ $stop->title_override }} to next day">Day →</button>@if($stop->is_optional)<button type="button" data-remove-visit aria-label="Remove {{ $stop->title_override }}">Remove</button>@endif<label>Lock time <input type="time" data-lock-time value="{{ $presentation['locks']['place-'.$stop->attraction_id] ?? '' }}" aria-label="Lock visit time for {{ $stop->title_override }}"></label></div>@endif
                            @if($stop->travel_distance_from_previous_km !== null)<p class="field-hint">From previous stop: {{ $stop->travel_distance_from_previous_km }} km by road · {{ $stop->travel_from_previous_minutes }} min</p>@endif
                        </li>
                    @endforeach
                </ol>
                <h3>Road route</h3>
                <p class="field-hint">OSRM previews show current supported roads, not trekking trails. Saved schedules and expenses remain unchanged. Results over 1,000 km are withheld for review.</p>
                @forelse($routes->get($day->id, []) as $leg)
                    <p class="itinerary-leg">{{ $leg->origin }} → {{ $leg->target }}<br>{{ $leg->distance_km }} km · {{ $leg->duration_minutes }} min
                    @if($leg->route_status !== 'available' || (float) $leg->distance_km > 1000)<span class="block field-hint">Route withheld: {{ $leg->notes ?: 'Unavailable, unsupported, or unusually long road result; review this leg before travel.' }}</span>
                    @elseif(!$leg->geometry_json)<span class="block field-hint">Road geometry was not saved. A current road preview is requested below; saved distance and time are retained.</span>
                    @endif</p>
                    <p class="field-hint" data-road-status="{{ $leg->id }}" role="status">{{ $leg->notes }}</p>
                @empty<p class="field-hint">No saved road legs for this day.</p>@endforelse
            </section>
        @endforeach
        <section data-itinerary-day="explore" hidden style="--day-color: #b66b22">
            <h2>Explore Attractions</h2><p class="field-hint">Up to 100 active attractions in this trip’s destinations, ordered by recorded quality. Catalog details may differ from the saved plan.</p>
            @can('update', $trip)<a class="text-link" href="{{ route('geographic.explore', ['trip_id' => $trip->id, 'catalog' => 'attractions']) }}">Choose additional attractions for this trip</a><p class="field-hint">Save a preference in Explore, then generate a new proposal to validate its schedule, road travel and costs.</p>@endcan
            <ol class="itinerary-cards">
                @forelse($explore as $place)
                    <li class="itinerary-card" data-itinerary-card="explore-{{ $place->id }}">
                        <button type="button" class="itinerary-card-select" data-itinerary-select="explore-{{ $place->id }}" aria-pressed="false"><span class="itinerary-number">{{ $loop->iteration }}</span>{{ $place->name }}</button>
                        @include('traveler.trips.itinerary-place', ['place' => $place])
                        <p>{{ $place->category?->name }} · {{ $place->destination?->name }}</p>
                        @if($place->opening_hours)<p>Opening hours: {{ $place->opening_hours }}</p>@endif
                        @if($place->estimated_visit_minutes !== null)<p>{{ $place->estimated_visit_minutes }} min visit</p>@endif
                        <a class="text-link" href="{{ route('geographic.places.show', $place) }}">Attraction details</a>
                    </li>
                @empty<li>No catalog attractions available for these destinations.</li>@endforelse
            </ol>
        </section>
    </div>
    <div class="itinerary-map"><x-maps.interactive-map :config="$workspaceConfig" /><p class="field-hint">Numbered markers match the selected day. Orange square markers show exploration. Missing coordinates remain in the list.</p></div>
</section>
