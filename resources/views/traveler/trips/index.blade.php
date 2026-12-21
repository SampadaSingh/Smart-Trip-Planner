@extends('layouts.traveler')

@section('title', 'My trips')

@section('content')

<section class="workspace-welcome"><div><p class="eyebrow">Your plans</p><h1>My trips</h1><p>Build a draft, choose stops and keep your travel preferences together.</p></div><a class="button button-primary" href="{{ route('traveler.trips.create') }}">Create trip draft</a></section>

@if(session('status'))<p class="notice notice-success" role="status">{{ session('status') }}</p>@endif

<ul class="trip-card-grid trip-list">
@forelse($trips as $trip)
    @php
        $version = $versions[$trip->id] ?? null;
        $route = $trip->isTrekking() ? $trip->trekkingRoute : null;
        $days = (int) $trip->start_date->diffInDays($trip->end_date) + 1;
        $places = $trip->destinations->pluck('name');
        $chips = [['label' => $route ? ($route->route_type === 'hike' ? 'Day hike' : 'Trek') : 'Sightseeing', 'tone' => 'kind']];
        if ($route && in_array($route->difficulty, ['easy', 'moderate', 'hard'], true)) {
            $chips[] = ['label' => ucfirst($route->difficulty), 'tone' => $route->difficulty];
        }
        if ($route?->max_altitude_m) {
            $chips[] = ['label' => number_format($route->max_altitude_m).' m', 'tone' => 'alt'];
        }
        $chips[] = ['label' => $trip->traveler_count.' '.((int) $trip->traveler_count === 1 ? 'traveller' : 'travellers'), 'tone' => 'plain'];
        $status = $trip->trashed() ? 'Archived' : ucfirst($trip->status);
        $badges = [['label' => $status, 'tone' => $trip->trashed() ? 'muted' : 'plain']];
        if ($version) {
            $badges[] = ['label' => $version->status === 'active' ? 'Itinerary ready' : 'Draft itinerary', 'tone' => $version->status === 'active' ? 'success' : 'accent'];
        }
        $estimate = $version && ! $route && (float) $version->total_estimated_cost > 0 ? $version->currency.' '.number_format((float) $version->total_estimated_cost, 0) : null;
        $budget = $trip->budget_amount !== null ? $trip->budget_currency.' '.number_format((float) $trip->budget_amount, 0) : null;
        $url = $version ? route('traveler.itineraries.show', [$trip, $version->id]) : route('traveler.trips.show', $trip);
    @endphp
    <li>
        <x-trip-card data-trip-card="{{ $trip->id }}" :kind="$route ? ($route->route_type === 'hike' ? 'hike' : 'trek') : 'sightseeing'" :title="$trip->title"
            :href="route('traveler.trips.show', $trip)" :place="$route?->region ?? ($places->isNotEmpty() ? $places->take(2)->implode(' · ') : null)" :days="$days"
            :chips="$chips" :badges="$badges"
            :excerpt="$trip->start_date->format('M j, Y').' – '.$trip->end_date->format('M j, Y').($route ? ($route->name !== $trip->title ? ' · '.$route->name : '') : ($places->count() > 2 ? ' · '.$places->implode(', ') : ''))"
            :price-lead="$estimate ? 'Estimated' : 'Budget'" :price="$estimate ?? $budget"
            :price-note="$estimate ? ($budget ? 'budget '.$budget : 'itinerary estimate') : ($budget ? 'set for this trip' : ($route ? 'trek costs not estimated' : 'not set'))"
            :action="['label' => $version ? 'View itinerary' : 'View trip', 'method' => 'get', 'url' => $url]" />
    </li>
@empty
    <li class="empty-state"><p>No trip drafts yet. Create a draft to save stops from Explore.</p></li>
@endforelse
</ul>
{{ $trips->links() }}

@endsection
