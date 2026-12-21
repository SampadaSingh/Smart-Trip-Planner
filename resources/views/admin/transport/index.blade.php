@extends('layouts.admin')

@section('title', 'Transport & Pricing')

@section('content')
    <header class="admin-page-header">
        <div>
            <p class="eyebrow">Platform management</p>
            <h1>Transport &amp; Pricing</h1>
            <p>Transport modes, routing profiles, distance-based rates and published route fares used by the cost estimator. Routing and pricing logic is unchanged.</p>
        </div>
        <div class="admin-actions">
            <a class="button button-outline button-small" href="{{ route('admin.geographic.references.index', 'transport-modes') }}">Manage modes</a>
            <a class="button button-outline button-small" href="{{ route('admin.geographic.references.index', 'transport-rates') }}">Manage rates</a>
        </div>
    </header>

    <section class="admin-card" aria-labelledby="modes-heading">
        <h2 id="modes-heading">Transport modes and routing profiles</h2>
        <p class="admin-hint">Road routing profiles available from the configured OSRM service: {{ implode(', ', $routingProfiles) ?: 'none' }}. Other modes use speed and distance-factor estimates.</p>
        <div class="admin-table-wrap">
            <table class="admin-table">
                <thead><tr><th scope="col">Mode</th><th scope="col">Routing profile</th><th scope="col" class="num">Speed (km/h)</th><th scope="col" class="num">Distance factor</th><th scope="col">Status</th><th scope="col" class="num">Rates / fares</th><th scope="col">Action</th></tr></thead>
                <tbody>
                    @forelse ($modes as $mode)
                        <tr>
                            <td>{{ $mode->name }}<small>{{ $mode->mode_code }}</small></td>
                            <td>{{ $mode->routing_profile ?? 'Estimate only' }}</td>
                            <td class="num">{{ $mode->estimated_speed_kph ?? '—' }}@if ($mode->speed_min_kph || $mode->speed_max_kph)<small>{{ $mode->speed_min_kph ?? '?' }}–{{ $mode->speed_max_kph ?? '?' }}</small>@endif</td>
                            <td class="num">{{ $mode->distance_factor ?? '—' }}</td>
                            <td><span @class(['admin-badge', 'is-good' => $mode->isSupported(), 'is-warn' => $mode->is_active && ! $mode->isSupported()])>{{ $mode->isSupported() ? 'Supported' : ($mode->is_active ? 'Active, not routable' : 'Inactive') }}</span></td>
                            <td class="num">{{ $mode->rates_count }} / {{ $mode->route_fares_count }}</td>
                            <td><a class="text-link" href="{{ route('admin.geographic.references.edit', ['transport-modes', $mode->id]) }}">Edit</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="7"><p class="admin-empty">No transport modes are configured.</p></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="admin-card" aria-labelledby="rates-heading">
        <h2 id="rates-heading">Pricing rules</h2>
        <div class="admin-table-wrap">
            <table class="admin-table">
                <thead><tr><th scope="col">Mode / scope</th><th scope="col">Method</th><th scope="col" class="num">Base</th><th scope="col" class="num">Per km</th><th scope="col" class="num">Minimum</th><th scope="col">Effective</th><th scope="col">Evidence</th><th scope="col">Action</th></tr></thead>
                <tbody>
                    @forelse ($rates as $rate)
                        <tr>
                            <td>{{ $rate->mode?->name ?? 'Unknown mode' }}<small>{{ $rate->destination?->name ?? 'All destinations' }}@if ($rate->cost_kind) · {{ str_replace('_', ' ', $rate->cost_kind) }}@endif</small></td>
                            <td>{{ str_replace('_', ' ', $rate->rate_method ?? '—') }}@if ($rate->fare_basis)<small>{{ str_replace('_', ' ', $rate->fare_basis) }}</small>@endif</td>
                            <td class="num">{{ $rate->base_fare !== null ? $rate->currency.' '.$rate->base_fare : '—' }}</td>
                            <td class="num">{{ $rate->rate_per_km ?? '—' }}</td>
                            <td class="num">{{ $rate->minimum_fare ?? '—' }}</td>
                            <td>{{ $rate->effective_from?->format('Y-m-d') ?? 'Open' }} – {{ $rate->effective_to?->format('Y-m-d') ?? 'open' }}@unless ($rate->is_active)<small>Inactive</small>@endunless</td>
                            <td><span @class(['admin-badge', 'is-good' => ! $rate->is_estimate && $rate->verified_at, 'is-warn' => $rate->is_estimate])>{{ $rate->is_estimate ? 'Estimate' : ($rate->verified_at ? 'Verified '.$rate->verified_at->format('Y-m-d') : 'Unverified') }}</span>@if ($rate->source_notes)<small>{{ \Illuminate\Support\Str::limit($rate->source_notes, 90) }}</small>@endif</td>
                            <td><a class="text-link" href="{{ route('admin.geographic.references.edit', ['transport-rates', $rate->id]) }}">Edit</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="8"><p class="admin-empty">No pricing rules are recorded.</p></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="admin-card" aria-labelledby="fares-heading" id="route-fares">
        <h2 id="fares-heading">Published route fares</h2>
        <p class="admin-hint">Imported from official fare notices with <code>php artisan transport:import-dotm</code>. Fares are read-only here.</p>
        <form method="GET" action="{{ route('admin.transport-pricing.index') }}#route-fares" class="admin-filters" role="search" aria-label="Filter route fares">
            <div class="form-field is-wide"><label for="fare-q">Origin or destination</label><input id="fare-q" name="q" value="{{ $filters['q'] ?? '' }}" maxlength="120"></div>
            <div class="form-field"><label for="fare-mode">Mode</label>
                <select id="fare-mode" name="mode"><option value="">All modes</option>@foreach ($modes as $mode)<option value="{{ $mode->id }}" @selected((string) ($filters['mode'] ?? '') === (string) $mode->id)>{{ $mode->name }}</option>@endforeach</select>
            </div>
            <div class="form-field"><label for="fare-validity">Validity</label>
                <select id="fare-validity" name="validity"><option value="">Any</option>@foreach ($validityStates as $state)<option value="{{ $state }}" @selected(($filters['validity'] ?? '') === $state)>{{ ucfirst(str_replace('_', ' ', $state)) }}</option>@endforeach</select>
            </div>
            <button class="button button-primary button-small" type="submit">Filter</button>
            @if (array_filter($filters))<a class="text-link" href="{{ route('admin.transport-pricing.index') }}#route-fares">Clear</a>@endif
        </form>
        <div class="admin-table-wrap">
            <table class="admin-table">
                <thead><tr><th scope="col">Route</th><th scope="col">Mode</th><th scope="col" class="num">Distance</th><th scope="col" class="num">Normal / deluxe</th><th scope="col">Effective</th><th scope="col">Evidence / source</th></tr></thead>
                <tbody>
                    @forelse ($fares as $fare)
                        <tr>
                            <td>{{ $fare->origin }} → {{ $fare->destination }}</td>
                            <td>{{ $fare->mode?->name ?? '—' }}</td>
                            <td class="num">{{ $fare->distance_km !== null ? $fare->distance_km.' km' : '—' }}</td>
                            <td class="num">{{ $fare->currency }} {{ $fare->normal_fare ?? '—' }}<small>{{ $fare->deluxe_fare ?? '—' }}</small></td>
                            <td>{{ $fare->effective_from?->format('Y-m-d') ?? 'Open' }} – {{ $fare->effective_to?->format('Y-m-d') ?? 'open' }}</td>
                            <td><span @class(['admin-badge', 'is-good' => $fare->validity_status === 'current', 'is-warn' => $fare->validity_status && $fare->validity_status !== 'current'])>{{ ucfirst(str_replace('_', ' ', $fare->validity_status ?? 'unknown')) }}</span> {{ str_replace('_', ' ', $fare->evidence_type ?? '') }}<small>@if ($fare->source_url)<a class="text-link" href="{{ $fare->source_url }}" rel="noopener noreferrer" target="_blank">{{ $fare->source_name ?? 'Source' }}</a>@else{{ $fare->source_name ?? 'Source unrecorded' }}@endif</small></td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><p class="admin-empty">No route fares match these filters.</p></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="admin-pagination">{{ $fares->fragment('route-fares')->links() }}</div>
    </section>
@endsection
