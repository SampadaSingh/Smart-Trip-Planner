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
    $isTrek = ($presentation['kind'] ?? null) === 'trek';
    $editorEnabled = ! $isTrek && auth()->user()?->can('update', $trip) && in_array($version->status, ['active', 'draft'], true) && !$stale;
@endphp
<section class="itinerary-workspace" data-itinerary-workspace data-mobile-panel="day" @if($editorEnabled) data-edit-url="{{ route('traveler.itineraries.edit', [$trip, $version->id]) }}" data-edit-revision="{{ $trip->input_revision }}" data-edit-head="{{ $latest }}" @endif>
    <nav class="itinerary-mobile-controls" aria-label="Itinerary panels">
        <button type="button" data-itinerary-panel="day" aria-pressed="true">Plan</button>
        <button type="button" data-itinerary-panel="map" aria-pressed="false">Map</button>
    </nav>
    <nav class="itinerary-rail" aria-label="Trip sections">
        <a class="itinerary-rail-overview" href="{{ route('traveler.trips.show', $trip) }}">Overview</a>
        <span class="itinerary-rail-heading">Itinerary</span>
        @foreach($days as $index => $day)
            <button type="button" data-itinerary-context="{{ $day->id }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}" style="--day-color: {{ $palette[$index % count($palette)] }}"><span class="itinerary-rail-dot" aria-hidden="true"></span><span>Day {{ $day->day_number }}<small>{{ Carbon\CarbonImmutable::parse($day->itinerary_date)->format('D, M j') }}</small></span></button>
        @endforeach
        <button type="button" data-itinerary-context="explore" aria-pressed="false"><span class="itinerary-rail-dot" aria-hidden="true"></span><span>Explore places</span></button>
        <a href="#itinerary-estimate" class="itinerary-rail-budget">Budget details</a>
    </nav>
    <div class="itinerary-sidebar">
        <header class="itinerary-sidebar-header"><div><h2>Daily plan</h2><p class="trip-plan-kind">{{ $version->status === 'active' ? 'Active itinerary' : ($version->status === 'draft' ? 'Generated proposal' : 'Previous itinerary') }} · saved schedule</p><p>{{ $trip->start_date?->format('M j') }} – {{ $trip->end_date?->format('M j, Y') }} · {{ $timezone }}</p></div><span>{{ $days->count() }} {{ $days->count() === 1 ? 'day' : 'days' }}</span></header>
        @if($editorEnabled)<div class="itinerary-editor-bar"><div><h3>Edit this itinerary</h3><p>Reorder visits or adjust a day, then save a validated proposal.</p></div><button class="button button-primary button-small" type="button" data-save-itinerary>Save as proposal</button><p class="field-hint" role="status" data-edit-status>No changes saved yet.</p></div>@endif
        @foreach($days as $index => $day)
            @php($displayStops = collect($mapDays[$index]['stops'])->keyBy('id'))
            @php($dayRoutes = collect($routes->get($day->id, [])))
            @php($dayStops = collect($stops->get($day->id, [])))
            <section data-itinerary-day="{{ $day->id }}" data-itinerary-date="{{ $day->itinerary_date }}" @if(!$loop->first) hidden @endif style="--day-color: {{ $palette[$index % count($palette)] }}">
                <div class="itinerary-day-heading"><div><span class="itinerary-day-kicker">Day {{ $day->day_number }}</span><h2 class="itinerary-day-title">{{ Carbon\CarbonImmutable::parse($day->itinerary_date)->format('l, F j') }}</h2><p>{{ $day->title }}</p></div>@unless($isTrek)<strong>{{ $version->currency }} {{ number_format((float) $day->estimated_cost, 2) }}</strong>@endunless</div>
                @if($isTrek)
                @php($plan = $presentation['days'][$day->itinerary_date] ?? [])
                <div class="itinerary-day-facts" data-trek-day-facts><span>{{ $day->day_type === 'trek_stage' ? 'Trek day' : 'Rest day' }}</span>@if($dayRoutes->isNotEmpty())<span>about {{ round($dayRoutes->sum('duration_minutes') / 60, 1) }} h on the move</span>@if($dayRoutes->sum('distance_km') > 0)<span>{{ round($dayRoutes->sum('distance_km'), 1) }} km mapped</span>@endif @endif
                    @if(array_key_exists('accommodation', $plan))
                        @if(!empty($plan['max_altitude_m']))<span>Highest about {{ number_format($plan['max_altitude_m']) }} m</span>@endif
                        @if(!empty($plan['overnight']))<span>Overnight {{ $plan['overnight'] }}@if(!empty($plan['overnight_altitude_m'])) · {{ number_format($plan['overnight_altitude_m']) }} m @endif</span>@endif
                        <span>Lodging: {{ $plan['accommodation'] ?: 'not recorded' }}</span>
                        <span>Meals: {{ $plan['meals'] ?: 'not recorded' }}</span>
                        <span>Daily cost: not estimated</span>
                    @elseif($day->notes)<span>{{ $day->notes }}</span>@endif
                </div>
                @else
                <div class="itinerary-day-facts"><span>Available {{ substr($day->start_time ?? '', 0, 5) }}–{{ substr($day->end_time ?? '', 0, 5) }}</span><span>{{ round($dayRoutes->sum('distance_km'), 2) }} km {{ $dayRoutes->every(fn ($leg) => $leg->route_status === 'available') ? 'routed' : 'estimated' }}</span><span>{{ round($dayRoutes->sum('duration_minutes')) }} min travel</span><span>{{ $dayStops->where('stop_type', 'attraction')->sum('visit_duration_minutes') }} min visiting</span></div>
                <p class="field-hint itinerary-day-mode">Travel by {{ $run?->input_snapshot['mode']['label'] ?? 'saved transport mode' }} · Planned end {{ $time($dayStops->last()?->planned_departure, $day->itinerary_date) }} · Transport estimate {{ $version->currency }} {{ number_format($dayRoutes->sum('estimated_cost'), 2) }}@if($dayRoutes->contains(fn ($leg) => $leg->estimated_cost === null)) plus journeys not priced @endif @if($day->day_type !== 'rest') · Overnight base: {{ $day->title }} (lodging arranged by you, not in the estimate)@endif</p>
                @if($day->notes)<p class="itinerary-day-note" role="note">{{ $day->notes }}</p>@endif
                @endif
                @if($editorEnabled)<label class="field-hint">Start this day <input type="time" data-day-start value="{{ substr($day->start_time ?? '', 0, 5) }}" min="{{ $run?->input_snapshot['days'][$day->itinerary_date]['start'] ?? substr($day->start_time ?? '', 0, 5) }}" aria-label="Start time for day {{ $day->day_number }}"></label>@endif
                @if($editorEnabled)<button type="button" class="button button-outline button-small mt-2" data-optimize-day="{{ $day->itinerary_date }}">Optimize this day</button>@endif
                <ol class="itinerary-cards" data-edit-list="{{ $day->itinerary_date }}">
                    @foreach($stops->get($day->id, []) as $stop)
                        @php($place = $attractions->get($stop->attraction_id))
                        @php($incoming = $dayRoutes->firstWhere('to_stop_id', $stop->id))
                        <li class="itinerary-card {{ $stop->status === 'completed' ? 'is-visited' : '' }} {{ $stop->stop_type === 'rest' ? 'itinerary-break' : '' }}" @if($stop->stop_type !== 'rest') data-itinerary-card="stop-{{ $stop->id }}" @endif @if($editorEnabled && $stop->stop_type === 'attraction') data-visit-id="place-{{ $stop->attraction_id }}" draggable="true" @endif>
                            @if($incoming)<div class="itinerary-transfer"><span aria-hidden="true">↳</span>@if($isTrek)<span>{{ $incoming->segment_type === 'trek_stage' ? 'Walk' : ucfirst($incoming->routing_profile === 'driving' ? 'jeep/bus' : $incoming->routing_profile) }} · about {{ intdiv((int) $incoming->duration_minutes, 60) }}h{{ (int) $incoming->duration_minutes % 60 ? sprintf('%02d', (int) $incoming->duration_minutes % 60) : '' }}{{ $incoming->distance_km ? ' · '.round($incoming->distance_km, 1).' km mapped' : ' · path not mapped' }}</span>@else<span>{{ $incoming->distance_km }} km {{ $incoming->route_status === 'available' ? 'by road' : 'estimated' }} · {{ $incoming->duration_minutes }} min · {{ $run?->input_snapshot['mode']['label'] ?? 'Transport' }}</span><small>{{ $incoming->estimated_cost === null ? 'Not priced' : $version->currency.' '.number_format((float) $incoming->estimated_cost, 2).' estimate' }}</small>@endif</div>@endif
                            @if($stop->stop_type === 'rest')<p>{{ $stop->title_override ?? 'Rest' }}</p>@else
                            <button type="button" class="itinerary-card-select" data-itinerary-select="stop-{{ $stop->id }}" aria-pressed="false"><span class="itinerary-number">{{ $displayStops['stop-'.$stop->id]['number'] }}</span><span class="itinerary-card-title">{{ $stop->title_override ?? ucfirst($stop->stop_type) }}</span></button>
                            @endif
                            @include('traveler.trips.itinerary-place', ['place' => $place])
                            <div class="itinerary-visit-times"><span><small>Arrive</small><strong>{{ $time($stop->planned_arrival, $day->itinerary_date) }}</strong></span><span><small>Leave</small><strong>{{ $time($stop->planned_departure, $day->itinerary_date) }}</strong></span>@if($stop->stop_type === 'attraction')<span><small>Visit</small><strong>{{ $stop->visit_duration_minutes }} min</strong></span><span><small>Entry fee</small><strong>{{ $stop->estimated_cost === null ? 'Unknown' : $version->currency.' '.number_format((float) $stop->estimated_cost, 2) }}</strong></span>@endif</div>
                            <p class="field-hint itinerary-visit-status">{{ $stop->status === 'completed' ? 'Visited' : ucfirst(str_replace('_', ' ', $stop->status)) }}@if($stop->stop_type === 'attraction' && !$stop->is_optional) · Mandatory @endif</p>
                            @if($stop->stop_type === 'attraction' && ($reason = $presentation['stop_reasons']['place-'.$stop->attraction_id] ?? null))<p class="itinerary-reason"><strong>Why this stop:</strong> {{ $reason }}</p>@endif
                            @if($stop->stop_type === 'attraction' && filled($stop->notes))<details class="itinerary-provisional"><summary>Check before you go</summary><p>{{ $stop->notes }}</p></details>@elseif($isTrek && filled($stop->notes))<p class="field-hint" role="note">{{ $stop->notes }}</p>@endif
                            @if($editorEnabled && $stop->stop_type === 'attraction')<div class="itinerary-edit-actions" aria-label="Move {{ $stop->title_override }}"><span class="itinerary-drag-handle" draggable="true" aria-hidden="true">⋮⋮ Drag</span><button type="button" data-move="up" aria-label="Move {{ $stop->title_override }} up">↑ Up</button><button type="button" data-move="down" aria-label="Move {{ $stop->title_override }} down">↓ Down</button><button type="button" data-move="previous" aria-label="Move {{ $stop->title_override }} to previous day">← Day</button><button type="button" data-move="next" aria-label="Move {{ $stop->title_override }} to next day">Day →</button>@if($stop->is_optional)<button type="button" data-remove-visit aria-label="Remove {{ $stop->title_override }}">Remove</button>@endif<label>Visit minutes <input type="number" min="1" max="2880" step="1" data-visit-duration value="{{ $stop->visit_duration_minutes }}" aria-label="Visit duration for {{ $stop->title_override }} in minutes"></label><label>Fixed start time <input type="time" data-lock-time value="{{ $presentation['locks']['place-'.$stop->attraction_id] ?? '' }}" aria-label="Lock visit time for {{ $stop->title_override }}"></label></div>@endif
                        </li>
                    @endforeach
                </ol>
                <details class="itinerary-legs"><summary>Travel legs and route evidence</summary>
                <p class="field-hint">OSRM previews show supported driving roads. Other modes use labelled distance and time estimates without route geometry. Saved schedules and expenses remain unchanged by a preview.</p>
                @forelse($routes->get($day->id, []) as $leg)
                    <p class="itinerary-leg">{{ $leg->origin }} → {{ $leg->target }}<br>{{ $leg->distance_km }} km · {{ $leg->duration_minutes }} min · {{ $leg->estimated_cost === null ? 'Not priced: no usable reviewed fare for this journey' : 'Estimated '.$version->currency.' '.number_format((float) $leg->estimated_cost, 2) }}
                    @if($leg->route_status !== 'available' || (float) $leg->distance_km > 1000)<span class="block field-hint">{{ $leg->route_status === 'estimated' ? 'No verified route: ' : 'Route withheld: ' }}{{ $leg->notes ?: 'Unavailable, unsupported, or unusually long road result; review this leg before travel.' }}</span>
                    @elseif(!$leg->geometry_json)<span class="block field-hint">Road geometry was not saved. A current road preview is requested below; saved distance and time are retained.</span>
                    @endif</p>
                    <p class="field-hint" data-road-status="{{ $leg->id }}" role="status">{{ $leg->notes }}</p>
                @empty<p class="field-hint">No saved road legs for this day.</p>@endforelse
                </details>
            </section>
        @endforeach
        <section data-itinerary-day="explore" hidden style="--day-color: #b66b22">
            <h2>Explore Attractions</h2><p class="field-hint">Up to 100 active attractions in this trip’s destinations. Details may differ from the saved plan.</p>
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
    <div class="itinerary-map"><div class="itinerary-map-header"><strong>Itinerary map</strong><span>Filled pins follow the selected day’s schedule</span></div><x-maps.interactive-map :config="$workspaceConfig" />
        <ul class="itinerary-map-legend" aria-label="Map legend">
            <li><span class="legend-line is-saved" aria-hidden="true"></span>Saved road route</li>
            <li><span class="legend-line is-preview" aria-hidden="true"></span>Current road preview (not saved)</li>
            <li><span class="legend-line is-none" aria-hidden="true"></span>Estimated legs have no line</li>
            <li><span class="legend-square" aria-hidden="true"></span>Explore: catalog places, not scheduled</li>
        </ul>
    </div>
</section>
