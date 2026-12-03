@extends('layouts.marketing')
@section('title', $place->name.' | Smart Itinerary Planner')
@section('content')
<article class="site-container geographic-page">
    <a class="text-link" href="{{ route('geographic.explore', ['catalog' => 'attractions', 'destination_id' => $place->destination_id]) }}">← Explore {{ $place->destination?->name }}</a>
    <header class="workspace-welcome mt-6">
        <div>
            <p class="eyebrow">Attraction catalog · {{ $place->category?->name ?? 'Place' }} · {{ $place->destination?->name }}</p>
            <h1>{{ $place->name }}@if($place->local_name) <span class="text-base font-normal text-slate-500">({{ $place->local_name }})</span>@endif</h1>
            <p>{{ $place->description ?? 'A description has not been verified for this place.' }}</p>
            @if($factSummary)
                <p class="field-hint mt-2"><strong>Fact-backed summary (no unverified details invented):</strong> {{ $factSummary }}</p>
            @endif
            <div class="mt-3 flex flex-wrap gap-2 text-xs">
                <span class="rounded bg-slate-100 px-2 py-1">Readiness: {{ ucfirst(str_replace('_', ' ', $place->readiness_status ?? 'draft')) }}</span>
                <span class="rounded bg-slate-100 px-2 py-1">Quality score: {{ (int) ($place->quality_score ?? 0) }}/100</span>
                <span class="rounded bg-slate-100 px-2 py-1">{{ $place->last_verified_at ? 'Last verified '.$place->last_verified_at->format('M j, Y') : 'Verification status: Unverified' }}</span>
                @if($place->is_stale)<span class="rounded bg-amber-100 px-2 py-1 text-amber-900">Stale: absent from latest external snapshot</span>@endif
            </div>
        </div>
    </header>
    @if(session('status'))<p class="notice notice-success" role="status">{{ session('status') }}</p>@endif
    <div class="discovery-layout">
        <div>
            @if($place->media->isNotEmpty())
                <div class="mb-5 grid gap-3 sm:grid-cols-2">
                    @foreach($place->media as $photo)
                        @php
                            $photoUrl = $photo->displayUrl();
                        @endphp
                        @if($photoUrl)
                            <figure class="rounded border border-slate-200 p-2">
                                <img class="itinerary-photo w-full" src="{{ $photoUrl }}" alt="{{ $photo->caption ?? $place->name }}" loading="lazy">
                                <figcaption class="field-hint mt-2 text-xs">
                                    {{ $photo->formattedAttribution() }}
                                    @if($photo->source_url && in_array(strtolower(parse_url($photo->source_url, PHP_URL_SCHEME) ?? ''), ['http', 'https'], true))
                                        · <a class="text-link" href="{{ $photo->source_url }}" target="_blank" rel="noopener noreferrer">Source ↗</a>
                                    @endif
                                </figcaption>
                            </figure>
                        @endif
                    @endforeach
                </div>
            @elseif($place->image_path)
                <figure class="mb-5"><img class="itinerary-photo" src="{{ asset($place->image_path) }}" alt="{{ $place->name }}" loading="lazy"></figure>
            @endif

            <dl class="place-facts">
                @foreach(['address' => 'Address', 'opening_hours' => 'OSM opening hours', 'phone' => 'Contact phone', 'email' => 'Contact email', 'accessibility_notes' => 'Accessibility'] as $field => $label)
                    <div><dt>{{ $label }}</dt><dd>{{ $place->$field ?? 'Unavailable' }}</dd></div>
                @endforeach
                <div>
                    <dt>Estimated visit (minutes)</dt>
                    <dd>
                        @if($place->estimated_visit_minutes !== null)
                            {{ $place->estimated_visit_minutes }}
                            ({{ in_array('estimated_visit_minutes', $place->curated_fields ?? [], true) ? 'Verified' : 'Estimated' }})
                        @else
                            Unavailable
                        @endif
                    </dd>
                </div>
                <div><dt>Indoor / outdoor</dt><dd>{{ ucfirst(str_replace('_', ' ', $place->indoor_outdoor ?? 'unknown')) }}</dd></div>
                <div><dt>Suitability</dt><dd>Children: {{ $place->child_suitability ?? 'unknown' }} · Elderly: {{ $place->elderly_suitability ?? 'unknown' }} · Mobility: {{ $place->mobility_suitability ?? 'unknown' }}</dd></div>
                @if($place->aliases->isNotEmpty())
                    <div><dt>Alternate names & transliterations</dt><dd>{{ $place->aliases->pluck('alias')->unique()->implode(', ') }}</dd></div>
                @endif
                <div><dt>Review status</dt><dd>{{ ucfirst(str_replace('_', ' ', $place->verification_status ?? 'unverified')) }}</dd></div>
                <div><dt>Location precision</dt><dd>{{ match($place->coordinate_source) { 'osm_node' => 'OSM point; not a verified entrance', 'osm_center' => 'Representative map center (estimated)', 'osm_bbox_midpoint' => 'Bounding-box midpoint (estimated)', 'administrator' => 'Administrator supplied coordinates (verified)', default => 'Unverified coordinates (estimated)' } }}</dd></div>
                <div><dt>Coordinates</dt><dd>{{ $place->latitude !== null && $place->longitude !== null ? $place->latitude.', '.$place->longitude : 'Unavailable' }}</dd></div>
                <div><dt>Source</dt><dd>{{ $place->source_name ?? $place->source_provider ?? 'Unavailable' }}@if($place->source_license) ({{ $place->source_license }})@endif</dd></div>
                <div><dt>Last synchronized</dt><dd>{{ $place->last_synced_at ? $place->last_synced_at->format('M j, Y H:i').' UTC' : 'Never synchronized' }}</dd></div>
                <div><dt>Last verified</dt><dd>{{ $place->last_verified_at?->format('M j, Y') ?? 'Not yet verified' }}</dd></div>
                <div><dt>Entry fee</dt><dd>{{ $place->entrance_fee === null ? 'Unknown fee; not assumed free' : $place->entrance_fee.' '.$place->fee_currency.' / '.str_replace('_', ' ', $place->fee_basis ?? 'unknown basis') }}{{ $place->entrance_fee !== null && (float) $place->entrance_fee === 0.0 ? ' (known zero entry fee)' : '' }}{{ $place->fee_verified_at ? ' · Verified '.$place->fee_verified_at->format('M j, Y') : '' }}</dd></div>
                <div><dt>Fee evidence</dt><dd>{{ $place->fee_source_notes ?? 'Not supplied' }}</dd></div>
                <div><dt>Coordinate review evidence</dt><dd>{{ $place->coordinate_notes ?? 'Not supplied' }}</dd></div>
                @if($place->visitor_notes)<div><dt>Visitor notes</dt><dd>{{ $place->visitor_notes }}</dd></div>@endif
            </dl>
            @include('geographic.readiness')
            @include('geographic.schedule-preview')
            @foreach(['website' => 'Visit website', 'source_url' => 'View source'] as $field => $label)
                @if($place->$field && in_array(strtolower(parse_url($place->$field, PHP_URL_SCHEME) ?? ''), ['http', 'https'], true))
                    <a class="text-link mr-5" href="{{ $place->$field }}" target="_blank" rel="noopener noreferrer">{{ $label }} ↗</a>
                @endif
            @endforeach
            <p class="field-hint mt-4">Raw OSM hours may be incomplete. A map point or representative center is not a verified entrance. Verify local conditions before travel.</p>
            @auth
                @if(auth()->user()->is_active && auth()->user()->hasRole('traveler'))
                    <form method="POST" action="{{ route($saved ? 'traveler.saved-places.destroy' : 'traveler.saved-places.store', $place) }}" class="mt-5">
                        @csrf
                        @if($saved)@method('DELETE')@endif
                        <button class="button button-primary" type="submit">{{ $saved ? 'Remove from saved places' : 'Save place' }}</button>
                    </form>
                @endif
            @endauth
        </div>
        <x-maps.interactive-map :config="['tiles' => config('geographic.tiles'), 'places' => [app(\App\Services\Geographic\GeographicCatalogService::class)->serialize($place)]]" />
    </div>
    <p class="source-note">OSM-derived place information © OpenStreetMap contributors, available under the ODbL. Unavailable fees, hours and descriptions are not estimated automatically.</p>
</article>
@endsection
