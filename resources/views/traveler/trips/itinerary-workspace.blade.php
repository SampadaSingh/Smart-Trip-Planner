@php
    $palette = ['#167c68', '#8054b3', '#287bb5', '#b66b22', '#bd4771'];
    $mapDays = [];
    foreach ($days as $index => $day) {
        $color = $palette[$index % count($palette)];
        $points = collect($presentation['points'] ?? []);
        $stopNumber = 0;
        $items = collect($stops->get($day->id, []))->values()->map(function ($stop, $index) use ($points, $attractions, $short, &$stopNumber) {
            $place = $attractions->get($stop->attraction_id);
            $point = $stop->attraction_id ? $points->get('place-'.$stop->attraction_id) : $points->first(fn ($point) => ($point['label'] ?? null) === $stop->title_override);
            return ['id' => 'stop-'.$stop->id, 'number' => in_array($stop->stop_type, ['rest', 'meal', 'overnight'], true) ? null : ++$stopNumber, 'name' => $short($stop->title_override) ?? ucfirst($stop->stop_type),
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
    $openDay = ($days->firstWhere('id', (int) request('day')) ?? $days->first(fn ($day) => substr($day->itinerary_date, 0, 10) === request('date')) ?? $days->first())?->id;
    $workspaceConfig = ['tiles' => config('geographic.tiles'), 'routeUrl' => route('api.routes.calculate'), 'itinerary' => ['days' => $mapDays, 'explore' => $explorePoints, 'initialDay' => (string) $openDay]];
    $weather = app(\App\Services\Weather\WeatherSuitability::class);
    $dayWeather = [];
    foreach ($days as $index => $day) {
        $point = $mapDays[$index]['stops']->first(fn ($stop) => $stop['latitude'] !== null && $stop['longitude'] !== null);
        $forecast = $point ? ($weather->forecast((float) $point['latitude'], (float) $point['longitude'])[substr($day->itinerary_date, 0, 10)] ?? null) : null;
        if ($forecast === null) {
            continue;
        }
        $rating = $weather->rate($forecast);
        $destination = collect($stops->get($day->id, []))->map(fn ($stop) => $attractions->get($stop->attraction_id)?->destination_id)->filter()->first();
        $dayWeather[$day->id] = $rating + ['indoor' => ! $rating['shelter'] || ! $destination ? collect() : \App\Models\Attraction::where('destination_id', $destination)
            ->where('is_active', true)
            ->where(fn ($query) => $query->where('indoor_outdoor', 'indoor')->orWhereHas('category', fn ($category) => $category->where('name', 'Museum')))
            ->orderBy('name')->limit(3)->get(['id', 'name'])];
    }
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
            <button type="button" data-itinerary-context="{{ $day->id }}" aria-pressed="{{ $day->id === $openDay ? 'true' : 'false' }}" style="--day-color: {{ $palette[$index % count($palette)] }}"><span class="itinerary-rail-dot" aria-hidden="true"></span><span>Day {{ $day->day_number }}<small>{{ Carbon\CarbonImmutable::parse($day->itinerary_date)->format('D, M j') }}</small></span></button>
        @endforeach
        <button type="button" data-itinerary-context="explore" aria-pressed="false"><span class="itinerary-rail-dot" aria-hidden="true"></span><span>Explore places</span></button>
        <a href="#itinerary-estimate" class="itinerary-rail-budget">Budget details</a>
    </nav>
    <div class="itinerary-sidebar">
        <header class="itinerary-sidebar-header"><div><h2>Daily plan</h2><p class="trip-plan-kind">{{ $version->status === 'active' ? 'Active itinerary' : ($version->status === 'draft' ? 'Generated proposal' : 'Previous itinerary') }} · saved schedule</p><p>{{ $trip->start_date?->format('M j') }} – {{ $trip->end_date?->format('M j, Y') }} · {{ $timezone }}</p></div><span>{{ $days->count() }} {{ $days->count() === 1 ? 'day' : 'days' }}</span></header>
        @if($editorEnabled)<div class="itinerary-editor-bar"><div><h3>Edit this itinerary</h3><p>Drag or remove visits, then save.</p></div><button class="button button-primary button-small" type="button" data-save-itinerary>Save as proposal</button><p class="field-hint" role="status" data-edit-status>No changes saved yet.</p></div>@endif
        @foreach($days as $index => $day)
            @php($displayStops = collect($mapDays[$index]['stops'])->keyBy('id'))
            @php($dayRoutes = collect($routes->get($day->id, [])))
            @php($dayStops = collect($stops->get($day->id, [])))
            <section data-itinerary-day="{{ $day->id }}" data-itinerary-date="{{ $day->itinerary_date }}" @if($day->id !== $openDay) hidden @endif style="--day-color: {{ $palette[$index % count($palette)] }}">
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
                <div class="itinerary-day-facts"><span>Available {{ substr($day->start_time ?? '', 0, 5) }}–{{ substr($day->end_time ?? '', 0, 5) }}</span><span>{{ $distance($dayRoutes) }}</span><span>{{ round($dayRoutes->sum('duration_minutes')) }} min travel</span><span>{{ $dayStops->where('stop_type', 'attraction')->sum('visit_duration_minutes') }} min visiting</span></div>
                <p class="field-hint itinerary-day-mode">Travel by {{ $run?->input_snapshot['mode']['label'] ?? 'saved transport mode' }} · Planned end {{ $time($dayStops->last()?->planned_departure, $day->itinerary_date) }} · Transport estimate {{ $version->currency }} {{ number_format($dayRoutes->sum('estimated_cost'), 2) }}@if($dayRoutes->contains(fn ($leg) => $leg->estimated_cost === null)) plus journeys not priced @endif @if($day->day_type !== 'rest' && ! $loop->last) · Overnight base: {{ $day->title }} (lodging arranged by you, not in the estimate)@endif</p>
                @if($day->notes)<p class="itinerary-day-note" role="note">{{ $day->notes }}</p>@endif
                @endif
                @if($outlook = $dayWeather[$day->id] ?? null)
                    <div class="weather-day" role="note">
                        <p><span>Weather</span> <x-weather-badge :rating="$outlook" /> {{ $outlook['reason'] }} · {{ $outlook['summary'] }}</p>
                        @if($outlook['indoor']->isNotEmpty())
                            <p>Indoor options: @foreach($outlook['indoor'] as $option)<a class="text-link" href="{{ route('geographic.places.show', $option->id) }}">{{ $option->name }}</a>@if(! $loop->last), @endif @endforeach</p>
                        @endif
                    </div>
                @endif
                @if($editorEnabled)<div class="itinerary-day-tools"><label class="field-hint">Start this day <input type="time" data-day-start value="{{ substr($day->start_time ?? '', 0, 5) }}" min="{{ min($run?->input_snapshot['days'][$day->itinerary_date]['start'] ?? '23:59', substr($day->start_time ?? '', 0, 5)) }}" aria-label="Start time for day {{ $day->day_number }}"></label>
                <button type="button" class="button button-outline button-small" data-optimize-day="{{ $day->itinerary_date }}">Optimize this day</button></div>@endif
                @if(($optimization = $presentation['optimization'] ?? null) && $optimization['date'] === substr($day->itinerary_date, 0, 10) && $optimization['after'])
                @php($names = fn ($order) => collect($order)->map(fn ($id) => $attractions->get((int) substr($id, 6))?->name ?? $id)->implode(' → '))
                @php($figures = fn ($part) => round($part['travel_seconds'] / 60, 1).' min · '.round($part['meters'] / 1000, 1).' km'.($part['estimated_legs'] ? ' (partly or fully estimated)' : '').' · '.$version->currency.' '.number_format($part['cost_minor'] / 100, 2).' transport'.($part['unpriced_legs'] ? ' plus '.$part['unpriced_legs'].' not priced' : ''))
                <div class="itinerary-day-note" role="note" data-optimization>
                    @if($optimization['improved'])
                        <strong>{{ $optimization['before'] ? 'Shorter travel time found' : 'Your order did not fit this day, so another one was found' }}</strong>
                        <dl>@if($optimization['before'])<dt>Order before</dt><dd>{{ $names($optimization['before']['order']) }}<br>{{ $figures($optimization['before']) }}</dd>@endif<dt>Order now</dt><dd>{{ $names($optimization['after']['order']) }}<br>{{ $figures($optimization['after']) }}</dd></dl>
                    @else
                        <strong>No shorter order was found</strong> that also fits opening hours, fixed times and your day. The visits keep their order: {{ $figures($optimization['after']) }}.
                    @endif
                    @if(in_array($optimization['reason'], ['pass_limit', 'move_limit', 'stop_limit'], true)) The search stopped at its limit, so a shorter order may exist.@endif
                </div>
                @endif
                <ol class="itinerary-cards" data-edit-list="{{ $day->itinerary_date }}">
                    @foreach($stops->get($day->id, []) as $stop)
                        @php($place = $attractions->get($stop->attraction_id))
                        @php($incoming = $isTrek ? $dayRoutes->firstWhere('to_stop_id', $stop->id) : ($arrivals[$stop->id] ?? null))
                        @php($isBreak = in_array($stop->stop_type, ['rest', 'meal', 'overnight'], true))
                        <li class="itinerary-card {{ $stop->status === 'completed' ? 'is-visited' : '' }} {{ $isBreak ? 'itinerary-break' : '' }}" @if(! $isBreak) data-itinerary-card="stop-{{ $stop->id }}" @endif @if($editorEnabled && $stop->stop_type === 'attraction') data-visit-id="place-{{ $stop->attraction_id }}" draggable="true" @endif>
                            @if($incoming)<div class="itinerary-transfer"><span aria-hidden="true">↳</span>@if($isTrek)<span>{{ $incoming->segment_type === 'trek_stage' ? 'Walk' : ucfirst($incoming->routing_profile === 'driving' ? 'jeep/bus' : $incoming->routing_profile) }} · about {{ intdiv((int) $incoming->duration_minutes, 60) }}h{{ (int) $incoming->duration_minutes % 60 ? sprintf('%02d', (int) $incoming->duration_minutes % 60) : '' }}{{ $incoming->distance_km ? ' · '.round($incoming->distance_km, 1).' km mapped' : ' · path not mapped' }}</span>@else<span>{{ $distance(collect([$incoming])) }} · {{ round((float) $incoming->duration_minutes) }} min · {{ $incoming->routing_profile === 'local-transfer' ? 'Local jeep, bus or taxi' : ($run?->input_snapshot['mode']['label'] ?? 'Transport') }}</span><small>{{ $incoming->estimated_cost === null ? 'Not priced' : (str_contains((string) $incoming->notes, 'first part of this journey') ? 'Included in the fare above' : (str_contains((string) $incoming->notes, 'first day of this journey') && (float) $incoming->estimated_cost === 0.0 ? 'Included in the fare of the first day' : $version->currency.' '.number_format((float) $incoming->estimated_cost, 2).' estimate')) }}</small>@endif</div>@endif
                            @if($isBreak)<p>{{ $short($stop->title_override) ?? 'Rest' }}</p>@else
                            <div class="itinerary-card-head">
                            <button type="button" class="itinerary-card-select" data-itinerary-select="stop-{{ $stop->id }}" aria-pressed="false"><span class="itinerary-number">{{ $displayStops['stop-'.$stop->id]['number'] }}</span><span class="itinerary-card-title">{{ $short($stop->title_override) ?? ucfirst($stop->stop_type) }}</span></button>
                            @if($editorEnabled && $stop->stop_type === 'attraction')<div class="itinerary-edit-actions"><button type="button" class="itinerary-drag-handle" draggable="true" title="Drag to reorder" aria-label="Reorder {{ $stop->title_override }}: drag, or use the arrow keys"><svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor" aria-hidden="true"><circle cx="9" cy="6" r="1.6"/><circle cx="15" cy="6" r="1.6"/><circle cx="9" cy="12" r="1.6"/><circle cx="15" cy="12" r="1.6"/><circle cx="9" cy="18" r="1.6"/><circle cx="15" cy="18" r="1.6"/></svg></button>@if($stop->is_optional)<button type="button" data-remove-visit title="Remove" aria-label="Remove {{ $stop->title_override }}"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3"/></svg></button>@endif</div>@endif
                            </div>
                            @endif
                            @include('traveler.trips.itinerary-place', ['place' => $place])
                            @if($stop->stop_type !== 'overnight')<div class="itinerary-visit-times"><span><small>Arrive</small><strong>{{ $time($stop->planned_arrival, $day->itinerary_date) }}</strong></span><span><small>Leave</small><strong>{{ $time($stop->planned_departure, $day->itinerary_date) }}</strong></span>@if($stop->stop_type === 'attraction')<span><small>Visit</small><strong>{{ $stop->visit_duration_minutes }} min</strong></span><span><small>Entry fee</small><strong>{{ $stop->estimated_cost === null ? 'Unknown' : $version->currency.' '.number_format((float) $stop->estimated_cost, 2) }}</strong></span>@endif</div>@endif
                            @if($editorEnabled && $stop->stop_type === 'attraction')<details class="itinerary-set-time"><summary>Set time</summary><div>
                                <label>Start <input type="time" data-visit-start value="{{ $presentation['locks']['place-'.$stop->attraction_id] ?? '' }}" aria-label="Fixed start time for {{ $stop->title_override }}"></label>
                                <label>End <input type="time" data-visit-end data-arrival="{{ $time($stop->planned_arrival, $day->itinerary_date) }}" value="{{ $time($stop->planned_departure, $day->itinerary_date) }}" aria-label="End time for {{ $stop->title_override }}"></label>
                                <p class="field-hint">Leave the start empty to let the planner choose it.</p></div></details>@endif
                            @if($stop->status !== 'planned')<p class="field-hint itinerary-visit-status">{{ $stop->status === 'completed' ? 'Visited' : ucfirst(str_replace('_', ' ', $stop->status)) }}@if($visit = $visits->get($stop->id))@if($visit->actual_start_at || $visit->actual_end_at) · actual {{ $time($visit->actual_start_at, $day->itinerary_date) }}–{{ $time($visit->actual_end_at, $day->itinerary_date) }}@endif @endif</p>@endif
                            @if($version->status === 'active' && in_array($stop->stop_type, ['attraction', 'trek_stage'], true) && auth()->user()?->can('recordVisits', $trip))
                                @include('traveler.trips.visit-progress')
                            @endif
                            @if($stop->stop_type === 'attraction' && filled($stop->notes))<details class="itinerary-provisional"><summary>Check before you go</summary><p>{{ $stop->notes }}</p></details>@elseif($stop->notes === App\Services\Planning\ItineraryProposalWriter::SUGGESTION_NOTE)<span class="map-suggestion-tag">Map suggestion</span>@elseif(($isTrek || $stop->stop_type !== 'attraction') && filled($stop->notes))<p class="field-hint" role="note">{{ $short($stop->notes) }}</p>@endif

                        </li>
                    @endforeach
                </ol>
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
            <li><span class="legend-line is-saved" aria-hidden="true"></span>Saved route</li>
            <li><span class="legend-line is-preview" aria-hidden="true"></span>Current road preview (not saved)</li>
            <li><span class="legend-line is-approximate" aria-hidden="true"></span>Straight line, not a road (approximate)</li>
            <li><span class="legend-square" aria-hidden="true"></span>Explore: catalog places, not scheduled</li>
        </ul>
    </div>
</section>
