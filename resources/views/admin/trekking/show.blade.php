@extends('layouts.admin')

@section('title', $trek->name.' · Trekking Packages')

@section('content')
    <a class="text-link" href="{{ route('admin.trekking-packages.index') }}">← All trekking packages</a>
    <header class="admin-page-header mt-3">
        <div>
            <p class="eyebrow">Trekking package</p>
            <h1>{{ $trek->name }}</h1>
            <p>{{ $trek->start_name ?? 'Start not recorded' }} → {{ $trek->end_name ?? 'End not recorded' }}</p>
        </div>
        @if ($trek->is_active)
            <div class="admin-actions"><a class="button button-outline button-small" href="{{ route('treks.show', $trek) }}">View trail map</a></div>
        @endif
    </header>

    <div class="admin-grid admin-grid-2">
        <section class="admin-card" aria-labelledby="trek-facts-heading">
            <h2 id="trek-facts-heading">Route facts</h2>
            <dl class="admin-defs">
                <dt>Status</dt><dd><span @class(['admin-badge', 'is-good' => $trek->is_active])>{{ $trek->is_active ? 'Published' : 'Draft' }}</span> {{ str_replace('_', ' ', $trek->readiness_status ?? '') }}</dd>
                <dt>Type</dt><dd>{{ ucfirst($trek->route_type ?? 'trek') }}</dd>
                <dt>Difficulty</dt><dd>{{ $trek->difficulty ? ucfirst($trek->difficulty) : 'Not recorded' }}</dd>
                <dt>Region</dt><dd>{{ $trek->region ?? $trek->destination?->name ?? 'Not recorded' }}</dd>
                <dt>Duration</dt><dd>{{ $trek->typical_days ?? $trek->dayCount() }} days</dd>
                <dt>Distance</dt><dd>{{ $trek->total_distance_km ? number_format($trek->total_distance_km, 1).' km' : 'Not recorded' }}</dd>
                <dt>Max altitude</dt><dd>{{ $trek->max_altitude_m ? number_format($trek->max_altitude_m).' m' : 'Not recorded' }}</dd>
            </dl>
        </section>
        <section class="admin-card" aria-labelledby="trek-source-heading">
            <h2 id="trek-source-heading">Source &amp; notes</h2>
            <dl class="admin-defs">
                <dt>Source</dt><dd>@if ($trek->source_url)<a class="text-link" href="{{ $trek->source_url }}" rel="noopener noreferrer" target="_blank">{{ $trek->source_name ?? 'Source link' }}</a>@else{{ $trek->source_name ?? 'Not recorded' }}@endif</dd>
                <dt>Last verified</dt><dd>{{ $trek->last_verified_at?->format('M j, Y') ?? 'Not verified' }}</dd>
                <dt>Permits</dt><dd>{{ $trek->permit_notes ?: 'Not recorded' }}</dd>
                <dt>Season</dt><dd>{{ $trek->season_notes ?: 'Not recorded' }}</dd>
            </dl>
        </section>
    </div>

    <section class="admin-card" aria-labelledby="stages-heading">
        <h2 id="stages-heading">Stages and itinerary points</h2>
        <p class="admin-hint">Trail lines come only from stored stage geometry. Stages without geometry show no line on the map.</p>
        <div class="admin-table-wrap">
            <table class="admin-table">
                <thead><tr><th scope="col">Day</th><th scope="col">From → to</th><th scope="col">Mode</th><th scope="col" class="num">Distance</th><th scope="col" class="num">Walking time</th><th scope="col" class="num">Gain / loss</th><th scope="col">Trail data</th></tr></thead>
                <tbody>
                    @forelse ($stages as $stage)
                        <tr>
                            <td>Day {{ $stage->day_number }}<small>Stage {{ $stage->stage_order }}</small></td>
                            <td>{{ $stage->from_name ?? '—' }} → {{ $stage->to_name ?? '—' }}@if ($stage->max_altitude_m)<small>Max {{ number_format($stage->max_altitude_m) }} m</small>@endif</td>
                            <td>{{ ucfirst($stage->travel_mode ?? 'walk') }}</td>
                            <td class="num">{{ $stage->distance_km !== null ? number_format((float) $stage->distance_km, 1).' km' : '—' }}</td>
                            <td class="num">{{ $stage->walking_duration_minutes ? intdiv($stage->walking_duration_minutes, 60).'h '.($stage->walking_duration_minutes % 60).'m' : '—' }}</td>
                            <td class="num">{{ $stage->elevation_gain_m ?? '—' }} / {{ $stage->elevation_loss_m ?? '—' }} m</td>
                            <td>
                                <span @class(['admin-badge', 'is-good' => $stage->has_geometry, 'is-warn' => ! $stage->has_geometry])>{{ $stage->has_geometry ? 'Trail stored' : 'No trail line' }}</span>
                                <small>{{ $stage->geometry_source ?? $stage->source_name ?? '' }}</small>
                                <small>{{ $stage->from_latitude !== null && $stage->to_latitude !== null ? 'Endpoints recorded' : 'Endpoints incomplete' }}</small>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7"><p class="admin-empty">This route has no stages.</p></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection
