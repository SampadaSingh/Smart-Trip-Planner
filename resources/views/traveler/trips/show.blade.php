@extends('layouts.traveler')

@section('title', $trip->title)
@section('main_class', 'itinerary-main trip-plan-main')

@section('content')
    @php
        $priorities = ['must_visit' => 'Mandatory', 'preferred' => 'Preferred', 'excluded' => 'Excluded'];
        // Places kept as a preference only are listed after the selected stops.
        $orderedStops = collect($selection['stops'])->sortByDesc('is_selected')->values();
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
                'days' => [['id' => 'trip', 'kind' => 'choices', 'color' => '#267520', 'stops' => $mapStops->values()]],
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
            @if($trip->description)<p class="trip-plan-description">{{ $trip->description }}</p>@endif
        </div>
        <div class="trip-overview-actions">
            @can('expenses', $trip)<a class="button button-outline" href="{{ route('traveler.expenses.show', $trip) }}">Expenses &amp; budget</a>@endcan
            @can('update', $trip)
                <a class="button button-outline" href="{{ route('traveler.trips.edit', $trip) }}">Edit trip</a>
                <a class="button {{ $activeItinerary || ($itineraries['proposal'] ?? null) ? 'button-outline' : 'button-primary is-main-action' }}" href="{{ $exploreUrl }}">Explore places</a>
            @endcan
            @if($activeItinerary)
                <a class="button button-primary is-main-action" href="{{ route('traveler.itineraries.show', [$trip, $activeItinerary->id]) }}">{{ $trip->state() === 'completed' ? 'Review itinerary' : 'Open active itinerary' }}</a>
            @elseif($itineraries['proposal'] ?? null)
                <a class="button button-primary is-main-action" href="{{ route('traveler.itineraries.show', [$trip, $itineraries['proposal']->id]) }}">Review proposal</a>
            @endif
            @include('traveler.trips.actions', ['trip' => $trip, 'activeItineraryId' => $activeItinerary?->id, 'onTripPage' => true])
        </div>
    </header>

    @if(session('status'))<p class="notice notice-success" role="status">{{ session('status') }}</p>@endif
    @if($errors->any())<p class="notice notice-error" role="alert">{{ $errors->first() }}</p>@endif

    @include('partials.festival-notice')

    @php
        $itineraryState = match ($itineraries['state'] ?? null) {
            'generating' => 'Being created', 'proposed' => 'Proposal to review', 'selected' => 'Active',
            'outdated' => 'Out of date', 'failed' => 'Could not be created', default => 'No itinerary yet',
        };
        $chosen = $mapStops->count().' selected '.Str::plural('stop', $mapStops->count());
    @endphp
    <dl class="itinerary-overview-stats trip-plan-stats" id="trip-overview" aria-label="Trip summary">
        <div><dt>{{ ucfirst($trip->state()) }}</dt><dd>{{ $trip->start_date->format('M j, Y') }} – {{ $trip->end_date->format('M j, Y') }}</dd></div>
        <div><dt>Travelers</dt><dd>{{ $trip->traveler_count }} {{ Str::plural('traveler', $trip->traveler_count) }}</dd></div>
        <div id="trip-budget"><dt>Trip budget</dt><dd>{{ $trip->budget_amount === null ? 'Not set' : $trip->budget_currency.' '.number_format((float) $trip->budget_amount, 2, '.', '') }}</dd></div>
        <div><dt>Places to visit</dt><dd>{{ $chosen }}</dd></div>
        <div><dt>Time zone</dt><dd>{{ $trip->timezone }}</dd></div>
    </dl>

    {{-- Each tab shows one section. Without JavaScript all three are listed below each other. --}}
    <nav class="section-tabs" aria-label="Trip sections" data-section-tabs>
        <a href="#trip-choices">Places to visit<small>{{ $chosen }}</small></a>
        <a href="#trip-itinerary">Itinerary<small>{{ $itineraryState }}</small></a>
        <a href="#trip-settings">Trip settings<small>Route, hours and transport</small></a>
    </nav>

    <div class="itinerary-workspace trip-plan-workspace" data-itinerary-workspace data-fresh-on-return>
        <div class="itinerary-sidebar trip-plan-content">
            <section id="trip-choices" class="trip-plan-section">
                <div class="trip-plan-section-title">
                    <h2>Places to visit</h2>
                    <span class="trip-plan-kind">Saved choices · not scheduled</span>
                </div>
                <form method="POST" action="{{ route('traveler.trips.stops', $trip) }}" data-trip-editor class="mt-3">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="stops_present" value="1">
                    <input type="hidden" name="input_revision" value="{{ $trip->input_revision }}">
                    <div data-editor-list="stops" class="trip-plan-stops">
                        @forelse($orderedStops as $index => $stop)
                            @php($mapStop = $mapStops->get($stop['id']))
                            @php($canMap = $mapStop && $mapStop['latitude'] !== null && $mapStop['longitude'] !== null)
                            <article data-editor-row class="trip-plan-stop" @if($canMap) data-itinerary-card="{{ $mapStop['id'] }}" @endif>
                                <div class="trip-plan-stop-heading" data-row-head>
                                    @if($canMap)
                                        <button type="button" class="trip-plan-stop-number" data-itinerary-select="{{ $mapStop['id'] }}" aria-pressed="false" aria-label="Show {{ $stop['name'] }} on map">{{ $mapStop['number'] }}</button>
                                    @else
                                        <span class="trip-plan-stop-number">{{ $mapStop['number'] ?? '–' }}</span>
                                    @endif
                                    @if($stop['image_url'])<img src="{{ $stop['image_url'] }}" alt="" loading="lazy">@else<span class="thumb-empty"></span>@endif
                                    <div>
                                        <h3><a href="{{ $stop['url'] }}">{{ $stop['name'] }}</a></h3>
                                        @if($stop['category'] || $stop['destination'])<p class="field-hint">{{ collect([$stop['category'], $stop['destination']])->filter()->join(' · ') }}</p>@endif
                                    </div>
                                    <span @class(['status-tag', 'is-on' => $stop['is_selected'] && $stop['preference_type'] === 'must_visit']) data-stop-tag>{{ $stop['is_selected'] || $stop['preference_type'] === 'excluded' ? $priorities[$stop['preference_type']] ?? ucfirst($stop['preference_type']) : 'Preference only' }}</span>
                                </div>
                                <details class="itinerary-card-more" data-row-details><summary aria-label="Details for {{ $stop['name'] }}"><x-planner-icon name="chevron" /></summary><div class="trip-plan-stop__body">
                                @if($description = $stop['short_description'] ?: $stop['description'])
                                    <p class="trip-plan-stop-description">{{ Str::limit($description, 150) }}</p>
                                @endif
                                @unless($stop['readiness']['ready'])
                                    <p class="field-hint">Some details are missing.</p>
                                @endunless
                                @can('update', $trip)
                                    <input type="hidden" name="stops[{{ $index }}][attraction_id]" value="{{ $stop['id'] }}">
                                    <div class="trip-plan-stop-actions">
                                        <label>Priority
                                            <select name="stops[{{ $index }}][preference_type]">
                                                @foreach($priorities as $value => $label)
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
                                </div></details>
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
                        <button type="submit" class="button button-primary trip-plan-save">Save stop choices and order</button>
                    @endif
                </form>
            </section>

            @include('traveler.trips.generation-panel')

            <section id="trip-settings" class="trip-plan-section">
                <h2>Trip settings</h2>
                <dl class="trip-plan-settings">
                    @if($trip->isTrekking())<div class="is-wide"><dt>{{ $trip->trip_type === 'hiking' ? 'Hiking' : 'Trekking' }} route</dt><dd>@if($trip->trekkingRoute)<a class="text-link" href="{{ route('treks.show', $trip->trekkingRoute) }}">{{ $trip->trekkingRoute->name }}</a> · {{ $trip->trekkingRoute->dayCount() }} {{ $trip->trekkingRoute->dayCount() === 1 ? 'day' : 'days' }}@else Not chosen @endif</dd></div>@endif
                    <div><dt>Party and budget</dt><dd>{{ $trip->traveler_type ? ucfirst($trip->traveler_type).' · ' : '' }}{{ ucfirst($trip->budget_flexibility) }} budget</dd></div>
                    <div><dt>Route</dt><dd>{{ $trip->route_type === 'return_to_start' ? 'Return to start' : 'Open route' }}</dd></div>
                    <div class="is-wide"><dt>Start location</dt><dd>{{ App\Support\ShortAddress::from($trip->start_location_text) ?: 'Unresolved' }}</dd></div>
                    <div class="is-wide"><dt>End location</dt><dd>{{ $trip->route_type === 'return_to_start' ? 'Same as start' : (App\Support\ShortAddress::from($trip->end_location_text) ?: 'Unresolved') }}</dd></div>
                    <div><dt>Daily window</dt><dd>{{ substr($trip->daily_start_time, 0, 5) }} – {{ substr($trip->daily_end_time, 0, 5) }}</dd></div>
                    <div><dt>Preferences</dt><dd>{{ ucfirst($trip->travel_pace) }} pace · {{ ucfirst($preference?->indoor_outdoor_preference ?? 'mixed') }}</dd></div>
                    <div class="is-wide"><dt>Transport</dt><dd>{{ $trip->transportModes->map(fn ($mode) => $mode->name.($mode->isSupported() ? '' : ' (currently unavailable)'))->join(', ') ?: 'None selected' }}</dd></div>
                    @if($trip->interests->isNotEmpty())
                        <div class="is-wide">
                            <dt>Interests</dt>
                            <dd class="trip-plan-chips">@foreach($trip->interests as $tag)<span>{{ $tag->name }}{{ $tag->is_active ? '' : ' (currently unavailable)' }}</span>@endforeach</dd>
                        </div>
                    @endif
                    @if(count($days))
                        <div class="is-wide">
                            <dt>Day by day</dt>
                            @foreach($days as $day)
                                <dd>{{ $day->date }} · {{ $day->is_rest_day ? 'Rest day' : substr($day->starts_at, 0, 5).' – '.substr($day->ends_at, 0, 5) }}</dd>
                            @endforeach
                        </div>
                    @endif
                </dl>
            </section>
        </div>

        <div class="itinerary-map">
            <div class="itinerary-map-header"><strong>{{ $trip->isTrekking() && $trip->trekkingRoute ? 'Route map' : 'Saved choices map' }}</strong><span>{{ $trip->isTrekking() && $trip->trekkingRoute ? 'Solid = mapped path, dashed = straight-line estimate' : 'Outlined pins = saved order, not a schedule' }}</span></div>
            <x-maps.interactive-map :config="$mapConfig" />
        </div>
    </div>

    @include('traveler.trips.confirm-dialog')
@endsection
