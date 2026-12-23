@extends('layouts.traveler')

@section('title', $trip->title)
@section('main_class', 'itinerary-main trip-plan-main')

@section('content')
    @php
        $destinations = $trip->destinations;
        if ($destinations->isEmpty() && $trip->primaryDestination) {
            $destinations = collect([$trip->primaryDestination]);
        }
        $exploreUrl = route('geographic.explore', ['trip_id' => $trip->id, 'catalog' => 'attractions']);
        $mapStops = collect($selection['stops'])->where('is_selected', true)->values()->mapWithKeys(
            fn ($stop, $index) => [$stop['id'] => [
                'id' => 'choice-'.$stop['id'],
                'number' => $index + 1,
                'name' => $stop['name'],
                'latitude' => $stop['latitude'],
                'longitude' => $stop['longitude'],
            ]]
        );
        $mapConfig = [
            'tiles' => config('geographic.tiles'),
            'itinerary' => [
                'days' => [['id' => 'trip', 'kind' => 'choices', 'color' => '#167c68', 'stops' => $mapStops->values()]],
                'explore' => [],
                'fallbackPoints' => $destinations->map(fn ($destination) => [$destination->latitude, $destination->longitude])->values(),
            ],
        ];
        if ($trip->isTrekking() && $trip->trekkingRoute) {
            $mapConfig = ['tiles' => config('geographic.tiles'), 'trek' => \App\Http\Controllers\TrekController::stageMap($trip->trekkingRoute)];
        }
    @endphp

    <header class="trip-plan-heading">
        <div>
            <a class="text-link" href="{{ route('traveler.trips.index') }}">My trips</a>
            <h1>{{ $trip->title }}</h1>
            <p>{{ $trip->start_date->format('M j') }} – {{ $trip->end_date->format('M j, Y') }} · {{ $destinations->pluck('name')->join(' → ') ?: 'Choose a destination' }}</p>
        </div>
        <div class="trip-overview-actions">
            <a class="button button-outline button-small" href="{{ route('traveler.expenses.show', $trip) }}">Expenses &amp; budget</a>
            @unless($trip->trashed())
                <form method="POST" action="{{ route('traveler.trips.duplicate', $trip) }}">
                    @csrf
                    <button class="button button-outline button-small" type="submit">Duplicate trip</button>
                </form>
            @endunless
            @can('update', $trip)
                <a class="button button-outline button-small" href="{{ route('traveler.trips.edit', $trip) }}">Edit trip</a>
                <a class="button {{ $activeItinerary ? 'button-outline' : 'button-primary' }} button-small" href="{{ $exploreUrl }}">Explore places</a>
            @endcan
            @if($activeItinerary)
                <a class="button button-primary button-small" href="{{ route('traveler.itineraries.show', [$trip, $activeItinerary->id]) }}">Open active itinerary</a>
            @endif
        </div>
    </header>

    @if(session('status'))<p class="notice notice-success" role="status">{{ session('status') }}</p>@endif
    @if($errors->any())<p class="notice notice-error" role="alert">{{ $errors->first() }}</p>@endif

    <div class="itinerary-workspace trip-plan-workspace" data-itinerary-workspace data-mobile-panel="day">
        <nav class="itinerary-mobile-controls" aria-label="Trip view">
            <button type="button" data-itinerary-panel="day" aria-pressed="true">Plan</button>
            <button type="button" data-itinerary-panel="map" aria-pressed="false">Map</button>
        </nav>

        <nav class="itinerary-rail trip-plan-rail" aria-label="Trip sections">
            <a href="#trip-overview">Overview</a>
            <a href="#trip-choices">Places to visit</a>
            <a href="#trip-itinerary">Itinerary</a>
            <a href="#trip-budget">Budget</a>
            <a href="#trip-settings">Trip settings</a>
        </nav>

        <div class="itinerary-sidebar trip-plan-content">
            <section id="trip-overview" class="trip-plan-overview">
                <p class="trip-plan-status">{{ $trip->trashed() ? 'Archived draft' : ucfirst($trip->status) }}</p>
                <h2>{{ $trip->start_date->format('M j, Y') }} – {{ $trip->end_date->format('M j, Y') }}</h2>
                <p>{{ $trip->traveler_count }} {{ Str::plural('traveler', $trip->traveler_count) }} · {{ $trip->timezone }}</p>
                <div id="trip-budget" class="trip-plan-budget">
                    <span>Trip budget</span>
                    <strong>{{ $trip->budget_amount === null ? 'Not set' : $trip->budget_currency.' '.number_format((float) $trip->budget_amount, 2, '.', '') }}</strong>
                </div>
            </section>

            <section id="trip-choices" class="trip-plan-section">
                <div class="trip-plan-section-title">
                    <h2>Places to visit</h2>
                    <span class="trip-plan-kind">Saved choices · not scheduled</span>
                </div>
                <p class="field-hint">{{ $mapStops->count() }} selected {{ Str::plural('stop', $mapStops->count()) }}. Outlined map pins follow the saved order; select a number to find it on the map. Times, travel and costs appear only after an itinerary is generated.</p>
                <form method="POST" action="{{ route('traveler.trips.stops', $trip) }}" data-trip-editor class="mt-3">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="stops_present" value="1">
                    <input type="hidden" name="input_revision" value="{{ $trip->input_revision }}">
                    <div data-editor-list="stops" class="trip-plan-stops">
                        @forelse($selection['stops'] as $index => $stop)
                            @php($mapStop = $mapStops->get($stop['id']))
                            @php($canMap = $mapStop && $mapStop['latitude'] !== null && $mapStop['longitude'] !== null)
                            <article data-editor-row class="trip-plan-stop" @if($canMap) data-itinerary-card="{{ $mapStop['id'] }}" @endif>
                                <div class="trip-plan-stop-heading">
                                    @if($canMap)
                                        <button type="button" class="trip-plan-stop-number" data-itinerary-select="{{ $mapStop['id'] }}" aria-pressed="false" aria-label="Show {{ $stop['name'] }} on map">{{ $mapStop['number'] }}</button>
                                    @elseif($mapStop)
                                        <span class="trip-plan-stop-number">{{ $mapStop['number'] }}</span>
                                    @endif
                                    <h3><a class="text-link" href="{{ $stop['url'] }}">{{ $stop['name'] }}</a></h3>
                                </div>
                                @if($stop['image_url'])
                                    <img class="trip-plan-stop-photo" src="{{ $stop['image_url'] }}" alt="{{ $stop['name'] }}" loading="lazy">
                                    @if($stop['image_attribution'])<p class="field-hint">{{ $stop['image_attribution'] }}</p>@endif
                                @endif
                                @if($stop['category'] || $stop['destination'])
                                    <p class="field-hint">{{ collect([$stop['category'], $stop['destination']])->filter()->join(' · ') }}</p>
                                @endif
                                @if($description = $stop['short_description'] ?: $stop['description'])
                                    <p class="trip-plan-stop-description">{{ Str::limit($description, 150) }}</p>
                                @endif
                                @unless($stop['readiness']['ready'])
                                    <p class="field-hint">Some details are missing. Check opening hours and fees before you go.</p>
                                @endunless
                                @can('update', $trip)
                                    <input type="hidden" name="stops[{{ $index }}][attraction_id]" value="{{ $stop['id'] }}">
                                    <div class="trip-plan-stop-actions">
                                        <label>Priority
                                            <select name="stops[{{ $index }}][preference_type]">
                                                @foreach(['must_visit' => 'Mandatory', 'preferred' => 'Preferred', 'excluded' => 'Excluded'] as $value => $label)
                                                    <option value="{{ $value }}" @selected($stop['preference_type'] === $value)>{{ $label }}</option>
                                                @endforeach
                                            </select>
                                        </label>
                                        <label>Selection
                                            <select name="stops[{{ $index }}][is_selected]">
                                                <option value="1" @selected($stop['is_selected'])>Selected stop</option>
                                                <option value="0" @selected(! $stop['is_selected'])>Preference only</option>
                                            </select>
                                        </label>
                                        <div class="flex items-center gap-1">
                                            <button class="quiet-button" type="button" data-editor-up aria-label="Move {{ $stop['name'] }} up">↑</button>
                                            <button class="quiet-button" type="button" data-editor-down aria-label="Move {{ $stop['name'] }} down">↓</button>
                                            <button class="quiet-button" type="button" data-editor-remove aria-label="Remove {{ $stop['name'] }}">Remove</button>
                                        </div>
                                    </div>
                                @endcan
                            </article>
                        @empty
                            <div class="trip-plan-empty">
                                <p>No places saved yet.</p>
                                @can('update', $trip)
                                    <a class="text-link" href="{{ $exploreUrl }}">Browse places for this trip</a>
                                @endcan
                            </div>
                        @endforelse
                    </div>
                    @if($selection['stops'] && auth()->user()->can('update', $trip))
                        <button type="submit" class="button button-outline button-small mt-3">Save stop choices and order</button>
                    @endif
                </form>
            </section>

            @include('traveler.trips.generation-panel')

            <section id="trip-settings" class="trip-plan-section">
                <h2>Trip settings</h2>
                <dl class="trip-plan-settings">
                    @if($trip->isTrekking())<div><dt>{{ $trip->trip_type === 'hiking' ? 'Hiking' : 'Trekking' }} route</dt><dd>@if($trip->trekkingRoute)<a class="text-link" href="{{ route('treks.show', $trip->trekkingRoute) }}">{{ $trip->trekkingRoute->name }}</a> · {{ $trip->trekkingRoute->dayCount() }} {{ $trip->trekkingRoute->dayCount() === 1 ? 'day' : 'days' }}@else Not chosen @endif</dd></div>@endif
                    <div><dt>Party and budget</dt><dd>{{ $trip->traveler_type ? ucfirst($trip->traveler_type).' · ' : '' }}{{ ucfirst($trip->budget_flexibility) }} budget</dd></div>
                    <div><dt>Route intent</dt><dd>{{ $trip->route_type === 'return_to_start' ? 'Return to starting location' : 'Open route / fixed end when supplied' }}</dd></div>
                    <div><dt>Start location</dt><dd>{{ $trip->start_location_text ?: 'Unresolved' }}</dd></div>
                    <div><dt>End location</dt><dd>{{ $trip->route_type === 'return_to_start' ? 'Same as start' : ($trip->end_location_text ?: 'Unresolved') }}</dd></div>
                    <div><dt>Daily window</dt><dd>{{ substr($trip->daily_start_time, 0, 5) }} – {{ substr($trip->daily_end_time, 0, 5) }}</dd></div>
                    <div><dt>Preferences</dt><dd>{{ ucfirst($trip->travel_pace) }} pace · {{ ucfirst($preference?->indoor_outdoor_preference ?? 'mixed') }}</dd></div>
                    <div><dt>Transport</dt><dd>{{ $trip->transportModes->map(fn ($mode) => $mode->name.($mode->isSupported() ? '' : ' (currently unavailable)'))->join(', ') ?: 'None selected' }}</dd></div>
                    @if($trip->interests->isNotEmpty())
                        <div>
                            <dt>Interests</dt>
                            <dd>{{ $trip->interests->map(fn ($tag) => $tag->name.' ('.($tag->pivot->importance_weight ?? 'weight unresolved').')'.($tag->is_active ? '' : ' (currently unavailable)'))->join(', ') }}</dd>
                        </div>
                    @endif
                </dl>
                @foreach($days as $day)
                    <p class="field-hint mt-2">{{ $day->date }} · {{ $day->is_rest_day ? 'Rest day' : substr($day->starts_at, 0, 5).' – '.substr($day->ends_at, 0, 5) }}</p>
                @endforeach
            </section>

            @can('delete', $trip)
                <details class="trip-plan-section">
                    <summary>Archive this draft</summary>
                    <p class="field-hint mt-2">You can restore it from My trips with its settings and stops.</p>
                    <form method="POST" action="{{ route('traveler.trips.destroy', $trip) }}" class="mt-3">
                        @csrf
                        @method('DELETE')
                        <input type="hidden" name="input_revision" value="{{ $trip->input_revision }}">
                        <button type="submit" class="button button-outline button-small">Archive draft</button>
                    </form>
                </details>
            @endcan
            @can('restore', $trip)
                <form method="POST" action="{{ route('traveler.trips.restore', $trip) }}" class="trip-plan-section">
                    @csrf
                    <input type="hidden" name="input_revision" value="{{ $trip->input_revision }}">
                    <button class="button button-primary button-small" type="submit">Restore draft</button>
                </form>
            @endcan
        </div>

        <div class="itinerary-map">
            <div class="itinerary-map-header"><strong>{{ $trip->isTrekking() && $trip->trekkingRoute ? 'Route map' : 'Saved choices map' }}</strong><span>{{ $trip->isTrekking() && $trip->trekkingRoute ? 'Solid = mapped path, dashed = straight-line estimate' : 'Outlined pins = saved order, not a schedule' }}</span></div>
            <x-maps.interactive-map :config="$mapConfig" />
            <p class="field-hint itinerary-map-note">No route lines are drawn for saved choices. Stops without coordinates stay in the list only.</p>
        </div>
    </div>
@endsection
