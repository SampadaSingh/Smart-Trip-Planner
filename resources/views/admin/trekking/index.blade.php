@extends('layouts.admin')

@section('title', 'Trekking Packages')

@section('content')
    <header class="admin-page-header">
        <div>
            <p class="eyebrow">Platform management</p>
            <h1>Trekking Packages</h1>
            <p>Imported trekking and hiking routes with their stages. Published routes appear on the public trek pages.</p>
        </div>
        <div class="admin-actions"><a class="button button-outline button-small" href="{{ route('treks.index') }}">Open public trek list</a></div>
    </header>

    <section class="admin-card">
        <form method="GET" action="{{ route('admin.trekking-packages.index') }}" class="admin-filters" role="search" aria-label="Filter trekking packages">
            <div class="form-field is-wide"><label for="trek-q">Trek name</label><input id="trek-q" name="q" value="{{ $filters['q'] ?? '' }}" maxlength="120"></div>
            <div class="form-field"><label for="trek-difficulty">Difficulty</label>
                <select id="trek-difficulty" name="difficulty"><option value="">Any</option>@foreach ($difficulties as $difficulty)<option value="{{ $difficulty }}" @selected(($filters['difficulty'] ?? '') === $difficulty)>{{ ucfirst($difficulty) }}</option>@endforeach</select>
            </div>
            <div class="form-field"><label for="trek-region">Region</label>
                <select id="trek-region" name="region"><option value="">All regions</option>@foreach ($regions as $region)<option value="{{ $region }}" @selected(($filters['region'] ?? '') === $region)>{{ $region }}</option>@endforeach</select>
            </div>
            <div class="form-field"><label for="trek-status">Status</label>
                <select id="trek-status" name="status"><option value="">Any</option><option value="published" @selected(($filters['status'] ?? '') === 'published')>Published</option><option value="draft" @selected(($filters['status'] ?? '') === 'draft')>Draft (hidden)</option></select>
            </div>
            <button class="button button-primary button-small" type="submit">Filter</button>
            @if (array_filter($filters))<a class="text-link" href="{{ route('admin.trekking-packages.index') }}">Clear</a>@endif
        </form>

        <div class="admin-table-wrap">
            <table class="admin-table">
                <thead><tr><th scope="col">Trek</th><th scope="col">Difficulty</th><th scope="col">Region</th><th scope="col">Duration</th><th scope="col">Start → end</th><th scope="col">Status</th><th scope="col">Action</th></tr></thead>
                <tbody>
                    @forelse ($treks as $trek)
                        <tr>
                            <td>{{ $trek->name }}<small>{{ ucfirst($trek->route_type ?? 'trek') }} · {{ $trek->stages_count }} {{ \Illuminate\Support\Str::plural('stage', $trek->stages_count) }}</small></td>
                            <td>{{ $trek->difficulty ? ucfirst($trek->difficulty) : '—' }}</td>
                            <td>{{ $trek->region ?? '—' }}</td>
                            <td>{{ $trek->typical_days ?? $trek->stages_max_day_number ?? '—' }} days @if ($trek->total_distance_km)<small>{{ number_format($trek->total_distance_km, 1) }} km</small>@endif</td>
                            <td>{{ $trek->start_name ?? '—' }} → {{ $trek->end_name ?? '—' }}</td>
                            <td><span @class(['admin-badge', 'is-good' => $trek->is_active])>{{ $trek->is_active ? 'Published' : 'Draft' }}</span><small>{{ str_replace('_', ' ', $trek->readiness_status ?? '') }}</small></td>
                            <td><a class="text-link" href="{{ route('admin.trekking-packages.show', $trek) }}">Stages</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="7"><p class="admin-empty">No trekking routes match these filters. Routes are added with <code>php artisan catalog:import-treks</code>.</p></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="admin-pagination">{{ $treks->links() }}</div>
    </section>
@endsection
