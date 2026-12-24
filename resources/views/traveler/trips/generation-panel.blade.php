@php
    use App\Services\Planning\TripItineraries;

    $state = $itineraries['state'] ?? null;
    $run = $itineraries['run'] ?? null;
    $proposal = $itineraries['proposal'] ?? null;
    $versions = $itineraries['versions'] ?? collect();
    $editable = auth()->user()->can('update', $trip);
    $sync = $editable && ($itineraries['sync'] ?? false);
    // A plan that already matches the trip is opened, not generated again.
    $canGenerate = $editable && ! $setupIssues && $state !== TripItineraries::GENERATING
        && ! $proposal && ! $sync && ! ($activeItinerary && ! $activeItinerary->outdated);
    $summary = $sync ? 'Your saved choices changed. Open your itinerary to add them.' : match ($state) {
        TripItineraries::GENERATING => 'Your itinerary is being generated.',
        TripItineraries::PROPOSED => 'A proposal is saved and waiting. Activate it to make it your itinerary.',
        TripItineraries::SELECTED => 'Your active itinerary matches the current trip.',
        TripItineraries::OUTDATED => 'The trip changed after your itinerary was made.',
        TripItineraries::FAILED => 'The last generation failed. Your earlier work is kept.',
        default => 'No itinerary yet.',
    };
@endphp
<section class="dashboard-section mt-6" id="trip-itinerary">
    <h2>Itinerary</h2>
    @if(! $itineraryStorageReady)
        <p class="field-hint mt-2">Itinerary storage is unavailable in this environment.</p>
    @else
        @if($editable)
            @if($setupIssues)
                <div class="notice notice-error mt-4"><p>Finish these trip settings before generating:</p><ul class="mt-2 list-disc pl-5">@foreach($setupIssues as $issue)<li>{{ $issue }}</li>@endforeach</ul><a class="text-link mt-2 inline-block" href="{{ route('traveler.trips.edit', $trip) }}">Edit trip settings</a></div>
            @elseif($thinDestinations)
                <p class="field-hint mt-2">We have no reviewed places for {{ implode(', ', $thinDestinations) }} yet.</p>
            @else
                <p class="field-hint mt-2">Trip setup is complete.</p>
            @endif
            <p class="mt-2" data-itinerary-state="{{ $state }}">{{ $summary }}</p>
        @elseif(! $activeItinerary)
            <p class="field-hint mt-2">No itinerary was activated for this trip.</p>
        @endif
        <div class="mt-4 flex flex-wrap items-center gap-4">
            @if($proposal)
                <a class="button {{ $editable ? 'button-primary' : 'button-outline' }}" href="{{ route('traveler.itineraries.show', [$trip, $proposal->id]) }}">Review proposal · Version {{ $proposal->version_number }}</a>
            @endif
            @if($sync)
                <a class="button button-primary" href="{{ route('traveler.itineraries.show', [$trip, $activeItinerary->id]) }}">Update my itinerary</a>
            @endif
            @if($canGenerate)
                @include('traveler.trips.generate-form', ['head' => $run?->id, 'label' => match ($state) {
                    TripItineraries::FAILED => 'Try generation again',
                    TripItineraries::OUTDATED => 'Generate updated itinerary',
                    default => 'Generate itinerary',
                }])
            @endif
            @if($editable && $state === TripItineraries::GENERATING)
                <button type="button" class="button button-primary" data-generation-show data-status-url="{{ route('traveler.itineraries.run', [$trip, $run]) }}">Show progress</button>
                <noscript><p class="field-hint">Reload this page to see whether your itinerary is ready.</p></noscript>
            @elseif($editable && $run && $run->status !== 'completed')
                <a class="text-link" href="{{ route('traveler.itineraries.run', [$trip, $run->id]) }}">View latest generation · {{ ucfirst($run->status) }}</a>
            @endif
            @if($activeItinerary)
                <a class="text-link" href="{{ route('traveler.itineraries.show', [$trip, $activeItinerary->id]) }}">Open active itinerary · Version {{ $activeItinerary->version_number }}@if($activeItinerary->outdated) · Outdated @endif</a>
            @endif
        </div>
        @if($editable)
            @include('traveler.trips.generation-modal')
        @endif
        @if($versions->isNotEmpty())
            <details class="mt-4">
                <summary class="cursor-pointer font-semibold">All saved versions ({{ $versions->count() }})</summary>
                <ul class="mt-2 space-y-1">
                    @foreach($versions as $version)
                        <li><a class="text-link" href="{{ route('traveler.itineraries.show', [$trip, $version->id]) }}">Version {{ $version->version_number }}</a> · {{ $version->label }}</li>
                    @endforeach
                </ul>
            </details>
        @endif
    @endif
</section>
