@extends('layouts.marketing')
@section('title', $place->name.' | Smart Itinerary Planner')
@section('content')
<article class="site-container geographic-page">
    <a class="text-link" href="{{ route('geographic.explore', ['catalog' => 'attractions', 'destination_id' => $place->destination_id]) }}">← Explore {{ $place->destination?->name }}</a>
    <header class="workspace-welcome mt-6"><div><p class="eyebrow">Attraction catalog · {{ $place->category?->name ?? 'Place' }} · {{ $place->destination?->name }}</p><h1>{{ $place->name }}</h1><p>{{ $place->description ?? 'A description has not been verified for this place.' }}</p></div></header>
    @if(session('status'))<p class="notice notice-success" role="status">{{ session('status') }}</p>@endif
    <div class="discovery-layout">
        <div><dl class="place-facts">
            @foreach(['address'=>'Address','opening_hours'=>'OSM opening hours','phone'=>'Contact phone','estimated_visit_minutes'=>'Estimated visit (minutes)','accessibility_notes'=>'Accessibility'] as $field=>$label)<div><dt>{{ $label }}</dt><dd>{{ $place->$field ?? 'Unavailable' }}</dd></div>@endforeach
            <div><dt>Review status</dt><dd>{{ ucfirst(str_replace('_',' ',$place->verification_status ?? 'unverified')) }}</dd></div>
            <div><dt>Location precision</dt><dd>{{ match($place->coordinate_source) { 'osm_node'=>'OSM point; not a verified entrance', 'osm_center'=>'Representative map center', 'administrator'=>'Administrator supplied coordinates', default=>'Unverified coordinates' } }}</dd></div>
            <div><dt>Coordinates</dt><dd>{{ $place->latitude !== null && $place->longitude !== null ? $place->latitude.', '.$place->longitude : 'Unavailable' }}</dd></div>
            <div><dt>Source</dt><dd>{{ $place->source_name ?? $place->source_provider ?? 'Unavailable' }}</dd></div>
            <div><dt>Last synchronized</dt><dd>{{ $place->last_synced_at ? $place->last_synced_at->format('M j, Y H:i').' UTC' : 'Never synchronized' }}</dd></div>
            <div><dt>Last verified</dt><dd>{{ $place->last_verified_at?->format('M j, Y') ?? 'Not yet verified' }}</dd></div>
            <div><dt>Entry fee</dt><dd>{{ $place->entrance_fee === null ? 'Unknown fee; not assumed free' : $place->entrance_fee.' '.$place->fee_currency.' / '.str_replace('_',' ',$place->fee_basis ?? 'unknown basis') }}{{ $place->entrance_fee !== null && (float)$place->entrance_fee===0.0 ? ' (known zero entry fee)' : '' }}</dd></div>
            <div><dt>Fee evidence</dt><dd>{{ $place->fee_source_notes ?? 'Not supplied' }}</dd></div>
            <div><dt>Coordinate review evidence</dt><dd>{{ $place->coordinate_notes ?? 'Not supplied' }}</dd></div>
        </dl>
        @include('geographic.readiness')
        @include('geographic.schedule-preview')
        @foreach(['website'=>'Visit website','source_url'=>'View source'] as $field=>$label)@if($place->$field && in_array(strtolower(parse_url($place->$field, PHP_URL_SCHEME) ?? ''), ['http','https'], true))<a class="text-link mr-5" href="{{ $place->$field }}" target="_blank" rel="noopener noreferrer">{{ $label }} ↗</a>@endif @endforeach
        <p class="field-hint mt-4">Raw OSM hours may be incomplete. A map point or representative center is not a verified entrance. Verify local conditions before travel.</p>
        @auth @if(auth()->user()->is_active && auth()->user()->hasRole('traveler'))<form method="POST" action="{{ route($saved ? 'traveler.saved-places.destroy' : 'traveler.saved-places.store', $place) }}" class="mt-5">@csrf @if($saved)@method('DELETE')@endif<button class="button button-primary" type="submit">{{ $saved ? 'Remove from saved places' : 'Save place' }}</button></form>@endif @endauth
        </div>
        <x-maps.interactive-map :config="['tiles'=>config('geographic.tiles'), 'places'=>[app(\App\Services\Geographic\GeographicCatalogService::class)->serialize($place)]]" />
    </div>
    <p class="source-note">OSM-derived place information © OpenStreetMap contributors, available under the ODbL. Unavailable fees, hours and descriptions are not estimated automatically.</p>
</article>
@endsection
