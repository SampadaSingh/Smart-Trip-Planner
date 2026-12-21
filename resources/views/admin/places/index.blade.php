@extends('layouts.admin')

@section('title', 'Places & Attractions')

@section('content')
    <header class="admin-page-header">
        <div>
            <p class="eyebrow">Platform management</p>
            <h1>Places &amp; Attractions</h1>
            <p>Curated attractions are used for planning. Imported OSM source records stay separate until an administrator reviews and promotes them.</p>
        </div>
        <div class="admin-actions">
            <a class="button button-outline button-small" href="{{ route('admin.geographic.reviews.index') }}">Review queue</a>
            <a class="button button-outline button-small" href="{{ route('admin.geographic.duplicates.index') }}">Duplicates</a>
        </div>
    </header>

    <nav class="admin-tabs" aria-label="Record type">
        <a href="{{ route('admin.places.index') }}" @if ($view === 'attractions') aria-current="page" @endif>Curated attractions ({{ number_format($counts['attractions']) }})</a>
        <a href="{{ route('admin.places.index', ['view' => 'sources']) }}" @if ($view === 'sources') aria-current="page" @endif>OSM source records ({{ number_format($counts['sources']) }})</a>
    </nav>

    <section class="admin-card">
        <form method="GET" action="{{ route('admin.places.index') }}" class="admin-filters" role="search" aria-label="Filter places">
            @if ($view === 'sources')<input type="hidden" name="view" value="sources">@endif
            <div class="form-field is-wide"><label for="place-q">Name</label><input id="place-q" name="q" value="{{ $filters['q'] ?? '' }}" maxlength="120"></div>
            <div class="form-field"><label for="place-category">Category</label>
                <select id="place-category" name="category"><option value="">All categories</option>@foreach ($categories as $category)<option value="{{ $category->id }}" @selected((string) ($filters['category'] ?? '') === (string) $category->id)>{{ $category->name }}</option>@endforeach</select>
            </div>
            @if ($view === 'attractions')
                <div class="form-field"><label for="place-verification">Verification</label>
                    <select id="place-verification" name="verification"><option value="">Any</option>@foreach ($verificationStates as $state)<option value="{{ $state }}" @selected(($filters['verification'] ?? '') === $state)>{{ ucfirst(str_replace('_', ' ', $state)) }}</option>@endforeach</select>
                </div>
                <div class="form-field"><label for="place-readiness">Readiness</label>
                    <select id="place-readiness" name="readiness"><option value="">Any</option>@foreach (\App\Models\Attraction::READINESS_STATES as $state)<option value="{{ $state }}" @selected(($filters['readiness'] ?? '') === $state)>{{ ucfirst(str_replace('_', ' ', $state)) }}</option>@endforeach</select>
                </div>
            @endif
            <button class="button button-primary button-small" type="submit">Filter</button>
            @if (array_filter(\Illuminate\Support\Arr::except($filters, 'view')))<a class="text-link" href="{{ route('admin.places.index', $view === 'sources' ? ['view' => 'sources'] : []) }}">Clear</a>@endif
        </form>

        <div class="admin-table-wrap">
            @if ($view === 'sources')
                <table class="admin-table">
                    <thead><tr><th scope="col">Source place</th><th scope="col">Category</th><th scope="col">Coordinates</th><th scope="col">Provenance</th><th scope="col">Action</th></tr></thead>
                    <tbody>
                        @forelse ($records as $place)
                            <tr>
                                <td>{{ $place->displayName() }}<small>{{ $place->city ?? 'No source city' }}</small></td>
                                <td>{{ $place->category?->name ?? 'Uncategorized' }}@if ($place->subcategory)<small>{{ $place->subcategory }}</small>@endif</td>
                                <td>@if ($place->latitude !== null){{ number_format($place->latitude, 5) }}, {{ number_format($place->longitude, 5) }}<small>{{ $place->coordinate_source ?? 'source' }}</small>@else<small>Not recorded</small>@endif</td>
                                <td>OSM {{ $place->osm_type }}/{{ $place->osm_id }}<small>{{ $place->source_license ?? 'License unrecorded' }} · synced {{ $place->last_synced_at?->format('Y-m-d') ?? 'never' }}</small>@if ($place->is_stale)<span class="admin-badge is-warn">Stale</span>@endif</td>
                                <td><a class="text-link" href="{{ route('admin.geographic.sources.show', $place) }}">Review source</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="5"><p class="admin-empty">No source records match these filters.</p></td></tr>
                        @endforelse
                    </tbody>
                </table>
            @else
                <table class="admin-table">
                    <thead><tr><th scope="col">Attraction</th><th scope="col">Destination / category</th><th scope="col">Coordinates</th><th scope="col">Verification</th><th scope="col">Source / provenance</th><th scope="col">Action</th></tr></thead>
                    <tbody>
                        @forelse ($records as $attraction)
                            <tr>
                                <td>{{ $attraction->name }}@unless ($attraction->is_active)<small>Inactive</small>@endunless</td>
                                <td>{{ $attraction->destination?->name ?? 'No destination' }}<small>{{ $attraction->category?->name ?? 'Uncategorized' }}</small></td>
                                <td>@if ($attraction->latitude !== null){{ number_format((float) $attraction->latitude, 5) }}, {{ number_format((float) $attraction->longitude, 5) }}<small>{{ $attraction->coordinate_source ?? 'source unrecorded' }}</small>@else<small>Not recorded</small>@endif</td>
                                <td>
                                    <span @class(['admin-badge', 'is-good' => $attraction->verification_status === 'verified'])>{{ ucfirst(str_replace('_', ' ', $attraction->verification_status ?? 'unverified')) }}</span>
                                    <small>Readiness: {{ str_replace('_', ' ', $attraction->readiness_status ?? 'draft') }}</small>
                                    @if ($attraction->is_stale)<span class="admin-badge is-warn">Stale</span>@endif
                                </td>
                                <td>{{ $attraction->source_name ?? $attraction->source_provider ?? $attraction->data_source ?? 'Unrecorded' }}@if ($attraction->osm_id)<small>OSM {{ $attraction->osm_type }}/{{ $attraction->osm_id }}</small>@endif<small>{{ $attraction->source_license ?? 'License unrecorded' }}</small></td>
                                <td><a class="text-link" href="{{ route('admin.geographic.attractions.edit', $attraction) }}">Review / edit</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="6"><p class="admin-empty">No attractions match these filters.</p></td></tr>
                        @endforelse
                    </tbody>
                </table>
            @endif
        </div>
        <div class="admin-pagination">{{ $records->links() }}</div>
    </section>
@endsection
