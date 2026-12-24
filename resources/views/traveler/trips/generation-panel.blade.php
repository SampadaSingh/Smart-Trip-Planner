<section class="dashboard-section mt-6" id="trip-itinerary">
    <h2>Itinerary</h2>
    @if(! $itineraryStorageReady)
        <p class="field-hint mt-2">Itinerary storage is unavailable in this environment.</p>
    @elseif(auth()->user()->cannot('update', $trip))
    <div class="mt-4 flex flex-wrap items-center gap-4">
        @if($activeItinerary)
            <a class="text-link" href="{{ route('traveler.itineraries.show', [$trip, $activeItinerary->id]) }}">Open active itinerary · Version {{ $activeItinerary->version_number }}</a>
        @else
            <p class="field-hint">No itinerary was activated for this trip.</p>
        @endif
    </div>
    @else
    <p class="field-hint mt-2">We plan the whole journey: getting there, changes on the way, meals, places to visit and the way back, using your interests, budget, transport, pace and daily hours. Attraction choices are optional refinements. The estimate covers reviewed admissions and dated transport price estimates. A proposal becomes your active itinerary when you activate it.</p>
    @if($setupIssues)
        <div class="notice notice-error mt-4"><p>Finish these trip settings before generating:</p><ul class="mt-2 list-disc pl-5">@foreach($setupIssues as $issue)<li>{{ $issue }}</li>@endforeach</ul><a class="text-link mt-2 inline-block" href="{{ route('traveler.trips.edit', $trip) }}">Edit trip settings</a></div>
    @else
        <p class="field-hint mt-2">Trip setup is complete. Generation will still check reviewed attractions, road routes, fares and opening hours.</p>
        @if($thinDestinations)
            <p class="field-hint mt-2">We have no reviewed places for {{ implode(', ', $thinDestinations) }} yet. You still get a full plan with the journey, meals, time to explore and suggestions from the map.</p>
        @endif
    @endif
    <div class="mt-4 flex flex-wrap items-center gap-4">
        @can('update', $trip)
            @if(!$setupIssues && (! $generation || $generation->input_revision !== $trip->input_revision || ! $generation->isPending()))
                @include('traveler.trips.generate-form', ['head' => $generation?->id, 'label' => $generation?->status === 'failed' ? 'Try generation again' : 'Generate itinerary'])
            @endif
        @endcan
        @if($generation)
            <a class="text-link" href="{{ route('traveler.itineraries.run', [$trip, $generation]) }}">View latest generation · {{ ucfirst($generation->status) }}</a>
        @endif
        @if($activeItinerary)
            <a class="text-link" href="{{ route('traveler.itineraries.show', [$trip, $activeItinerary->id]) }}">Open active itinerary · Version {{ $activeItinerary->version_number }}</a>
        @endif
    </div>
    @endif
</section>
