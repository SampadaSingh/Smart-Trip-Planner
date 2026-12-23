{{-- The one actions menu for a trip. What it offers follows the trip's lifecycle state through TripPolicy. --}}
@php
    $state = $trip->state();
    $menu = 'trip-menu-'.$trip->id;
    $posts = array_filter([
        'complete' => auth()->user()->can('complete', $trip) ? ['Mark completed', 'Mark completed', "Mark “{$trip->title}” as completed? It moves to History and can no longer be edited."] : null,
        'duplicate' => auth()->user()->can('duplicate', $trip) ? ['Duplicate'] : null,
        'archive' => auth()->user()->can('archive', $trip) ? ['Archive'] : null,
        'restore' => auth()->user()->can('restore', $trip) ? ['Restore'] : null,
    ]);
@endphp
<div class="trip-menu">
    <button type="button" class="trip-menu__trigger" popovertarget="{{ $menu }}" style="anchor-name: --{{ $menu }}" aria-label="Actions for {{ $trip->title }}">
        <svg viewBox="0 0 24 24" width="20" height="20" fill="currentColor" aria-hidden="true"><circle cx="5" cy="12" r="1.8"/><circle cx="12" cy="12" r="1.8"/><circle cx="19" cy="12" r="1.8"/></svg>
    </button>
    <div id="{{ $menu }}" class="trip-menu__panel" popover="auto" style="position-anchor: --{{ $menu }}">
        @unless($onTripPage)
            @if($state === 'draft')
                <a href="{{ route('traveler.trips.edit', $trip) }}">Continue planning</a>
            @else
                <a href="{{ route('traveler.trips.show', $trip) }}">View</a>
                @if($state === 'upcoming')
                    <a href="{{ route('traveler.trips.edit', $trip) }}">Edit</a>
                @elseif($state === 'current')
                    <a href="{{ $activeItineraryId ? route('traveler.itineraries.show', [$trip, $activeItineraryId]) : route('traveler.trips.show', $trip).'#trip-choices' }}">Edit remaining itinerary</a>
                @endif
            @endif
        @endunless
        @foreach($posts as $action => $item)
            <form method="POST" action="{{ route('traveler.trips.'.$action, $trip) }}" @isset($item[2]) data-confirm="{{ $item[2] }}" data-confirm-title="{{ $item[0] }}" data-confirm-label="{{ $item[1] }}" @endisset>
                @csrf
                @if($action !== 'duplicate')<input type="hidden" name="input_revision" value="{{ $trip->input_revision }}">@endif
                <button type="submit">{{ $item[0] }}</button>
            </form>
        @endforeach
        <form method="POST" action="{{ route('traveler.trips.destroy', $trip) }}" data-confirm="“{{ $trip->title }}” will be removed from your trips, along with access to its itinerary and expenses. You cannot undo this." data-confirm-title="Delete this trip?" data-confirm-label="Delete trip">
            @csrf
            @method('DELETE')
            <input type="hidden" name="input_revision" value="{{ $trip->input_revision }}">
            <button type="submit" class="is-danger">Delete</button>
        </form>
    </div>
</div>
