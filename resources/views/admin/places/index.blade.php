@extends('layouts.admin')

@section('title', 'Places & Attractions')

@php($label = fn ($value) => ucfirst(str_replace('_', ' ', $value ?? '')))

@section('content')
    <x-admin.page-header title="Places & Attractions" description="Curated places used for planning. Imported OpenStreetMap records stay separate until reviewed and promoted.">
        <a class="admin-btn admin-btn-secondary" href="{{ route('admin.geographic.reviews.index') }}"><x-admin.icon name="clipboard" size="16" />Review queue</a>
        <a class="admin-btn admin-btn-secondary" href="{{ route('admin.geographic.duplicates.index') }}"><x-admin.icon name="copy" size="16" />Duplicates</a>
        <a class="admin-btn admin-btn-primary" href="{{ route('admin.places.index', ['view' => 'sources']) }}" title="New places are added by reviewing and promoting an imported OSM source record"><x-admin.icon name="plus" size="16" />Add from OSM source</a>
    </x-admin.page-header>

    <nav class="admin-tabs" aria-label="Record type">
        <a href="{{ route('admin.places.index') }}" @if ($view === 'attractions') aria-current="page" @endif>Curated places <span class="admin-count">{{ number_format($counts['attractions']) }}</span></a>
        <a href="{{ route('admin.places.index', ['view' => 'sources']) }}" @if ($view === 'sources') aria-current="page" @endif>OSM source records <span class="admin-count">{{ number_format($counts['sources']) }}</span></a>
    </nav>

    <section class="admin-card admin-card-flush">
        <div class="admin-card-toolbar">
            <x-admin.search-bar :action="route('admin.places.index')" :value="$filters['q'] ?? ''" placeholder="Search places" label="Search places"
                :clear="(bool) array_filter(\Illuminate\Support\Arr::except($filters, 'view'))" :clear-url="route('admin.places.index', $view === 'sources' ? ['view' => 'sources'] : [])">
                @if ($view === 'sources')<input type="hidden" name="view" value="sources">@endif
                @if ($view === 'attractions')
                    <x-destination-picker class="admin-filter admin-filter-picker" name="destination" :value="$filters['destination'] ?? null" empty-label="All destinations" placeholder="All destinations" aria-label="Destination" include-inactive />
                @endif
                <x-admin.select name="category" label="Category" placeholder="All categories" :options="$categories->pluck('name', 'id')" :selected="$filters['category'] ?? ''" />
                @if ($view === 'attractions')
                    <x-admin.select name="verification" label="Verification" placeholder="Any verification" :options="$verificationStates->mapWithKeys(fn ($state) => [$state => $label($state)])" :selected="$filters['verification'] ?? ''" />
                    <x-admin.select name="readiness" label="Readiness" placeholder="Any readiness" :options="collect(\App\Models\Attraction::READINESS_STATES)->mapWithKeys(fn ($state) => [$state => $label($state)])" :selected="$filters['readiness'] ?? ''" />
                @endif
            </x-admin.search-bar>
        </div>

        <div class="admin-table-wrap">
            @if ($view === 'sources')
                <table class="admin-table">
                    <thead><tr><th scope="col">Source place</th><th scope="col">Category</th><th scope="col">OSM identity</th><th scope="col">Last synced</th><th scope="col" class="admin-actions-col"><span class="sr-only">Actions</span></th></tr></thead>
                    <tbody>
                        @forelse ($records as $place)
                            <tr>
                                <td class="admin-strong">{{ $place->displayName() }}<small>{{ $place->city ?? 'No source city' }}</small></td>
                                <td>{{ $place->category?->name ?? 'Uncategorized' }}@if ($place->subcategory)<small>{{ $place->subcategory }}</small>@endif</td>
                                <td class="admin-muted">{{ $place->osm_type }}/{{ $place->osm_id }}<small>{{ $place->source_license ?? 'License unrecorded' }}</small></td>
                                <td class="admin-nowrap">{{ $place->last_synced_at?->format('M j, Y') ?? 'Never' }}@if ($place->is_stale) <x-admin.badge tone="yellow">Stale</x-admin.badge>@endif</td>
                                <td class="admin-row-actions"><a class="admin-btn admin-btn-secondary admin-btn-sm" href="{{ route('admin.geographic.sources.show', $place) }}">Review</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="5"><x-admin.empty-state icon="landmark">No source records match these filters.</x-admin.empty-state></td></tr>
                        @endforelse
                    </tbody>
                </table>
            @else
                <table class="admin-table">
                    <thead><tr><th scope="col">Place</th><th scope="col">Category</th><th scope="col">Destination</th><th scope="col">Verification</th><th scope="col">Data source</th><th scope="col" class="admin-actions-col"><span class="sr-only">Actions</span></th></tr></thead>
                    <tbody>
                        @forelse ($records as $attraction)
                            <tr>
                                <td class="admin-strong">{{ $attraction->name }}@unless ($attraction->is_active)<small>Inactive</small>@endunless</td>
                                <td>{{ $attraction->category?->name ?? 'Uncategorized' }}</td>
                                <td>{{ $attraction->destination?->name ?? '—' }}</td>
                                <td>
                                    <x-admin.badge :tone="$attraction->verification_status === 'verified' ? 'green' : ($attraction->verification_status === 'needs_review' ? 'yellow' : 'neutral')">{{ $label($attraction->verification_status ?? 'unverified') }}</x-admin.badge>
                                    @if ($attraction->is_stale)<x-admin.badge tone="yellow">Stale</x-admin.badge>@endif
                                </td>
                                <td class="admin-muted">{{ $attraction->source_name ?? $attraction->source_provider ?? $attraction->data_source ?? 'Unrecorded' }}@if ($attraction->osm_id)<small>OSM {{ $attraction->osm_type }}/{{ $attraction->osm_id }}</small>@endif</td>
                                <td class="admin-row-actions">
                                    <x-admin.row-action :href="route('admin.places.show', $attraction)" icon="eye" :label="'View '.$attraction->name" title="Place details" />
                                    <x-admin.row-action :href="route('admin.places.edit', $attraction)" icon="pencil" :label="'Edit '.$attraction->name" :title="'Edit '.$attraction->name" size="lg" />
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6"><x-admin.empty-state icon="landmark">No places match these filters.</x-admin.empty-state></td></tr>
                        @endforelse
                    </tbody>
                </table>
            @endif
        </div>
        @if ($records->hasPages())<div class="admin-pagination">{{ $records->links('admin.partials.pagination') }}</div>@endif
    </section>
@endsection
