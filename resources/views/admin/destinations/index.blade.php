@extends('layouts.admin')

@section('title', 'Destinations')

@section('content')
    <header class="admin-page-header">
        <div>
            <p class="eyebrow">Platform management</p>
            <h1>Destinations</h1>
            <p>Cities, towns, villages and regions in the catalog. Edits use the existing destination form, which keeps parent links and attractions intact.</p>
        </div>
        <div class="admin-actions"><a class="button button-outline button-small" href="{{ route('admin.geographic.index') }}#manage-destinations">Create or edit destinations</a></div>
    </header>

    <section class="admin-card">
        <form method="GET" action="{{ route('admin.destinations.index') }}" class="admin-filters" role="search" aria-label="Filter destinations">
            <div class="form-field is-wide"><label for="destination-q">Name</label><input id="destination-q" name="q" value="{{ $filters['q'] ?? '' }}" maxlength="120"></div>
            <div class="form-field"><label for="destination-type">Type</label>
                <select id="destination-type" name="type"><option value="">All types</option>@foreach (\App\Models\Destination::DESTINATION_TYPES as $type)<option value="{{ $type }}" @selected(($filters['type'] ?? '') === $type)>{{ ucfirst(str_replace('_', ' ', $type)) }}</option>@endforeach</select>
            </div>
            <div class="form-field"><label for="destination-province">Province</label>
                <select id="destination-province" name="province"><option value="">All provinces</option>@foreach ($provinces as $province)<option value="{{ $province }}" @selected(($filters['province'] ?? '') === $province)>{{ $province }}</option>@endforeach</select>
            </div>
            <div class="form-field"><label for="destination-status">Status</label>
                <select id="destination-status" name="status"><option value="">Any status</option>@foreach (\App\Models\Destination::STATUSES as $status)<option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ ucfirst(str_replace('_', ' ', $status)) }}</option>@endforeach</select>
            </div>
            <div class="form-field"><label for="destination-active">Visible to travelers</label>
                <select id="destination-active" name="active"><option value="">Either</option><option value="yes" @selected(($filters['active'] ?? '') === 'yes')>Yes</option><option value="no" @selected(($filters['active'] ?? '') === 'no')>No</option></select>
            </div>
            <button class="button button-primary button-small" type="submit">Filter</button>
            @if (array_filter($filters))<a class="text-link" href="{{ route('admin.destinations.index') }}">Clear</a>@endif
        </form>

        <p class="admin-hint">{{ number_format($destinations->total()) }} matching destinations</p>
        <div class="admin-table-wrap">
            <table class="admin-table">
                <thead><tr><th scope="col">Destination</th><th scope="col">Type</th><th scope="col">Region</th><th scope="col">Coordinates</th><th scope="col">Status</th><th scope="col" class="num">Attractions</th><th scope="col">Action</th></tr></thead>
                <tbody>
                    @forelse ($destinations as $destination)
                        <tr>
                            <td>{{ $destination->name }}@if ($destination->parent)<small>in {{ $destination->parent->name }}</small>@endif</td>
                            <td>{{ ucfirst(str_replace('_', ' ', $destination->destination_type)) }}</td>
                            <td>{{ $destination->province ?? '—' }}@if ($destination->district)<small>{{ $destination->district }}</small>@endif</td>
                            <td>@if ($destination->latitude !== null){{ number_format((float) $destination->latitude, 4) }}, {{ number_format((float) $destination->longitude, 4) }}@else<small>Not recorded</small>@endif</td>
                            <td><span class="admin-badge">{{ ucfirst(str_replace('_', ' ', $destination->status ?? 'unknown')) }}</span>@unless ($destination->is_active)<small>Hidden from travelers</small>@endunless<small>{{ $destination->data_source }}</small></td>
                            <td class="num">{{ number_format($destination->attractions_count) }}</td>
                            <td><a class="text-link" href="{{ route('admin.geographic.index', ['destination_q' => $destination->name]) }}#manage-destinations">Edit</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="7"><p class="admin-empty">No destinations match these filters.</p></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="admin-pagination">{{ $destinations->links() }}</div>
    </section>
@endsection
