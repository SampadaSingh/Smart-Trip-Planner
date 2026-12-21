@extends('layouts.admin')

@section('title', 'Reports & Analytics')

@php
    $label = fn ($value) => $value === null || $value === '' ? 'Not set' : ucfirst(str_replace('_', ' ', $value));
    // Trip planning activity: a small SVG line chart drawn from trips created per day.
    [$w, $h, $pad] = [640, 200, 28];
    $peak = max(1, (int) $tripActivity->max('total'));
    $top = $peak <= 4 ? 4 : (int) (ceil($peak / 4) * 4);
    $step = ($w - $pad * 2) / max(1, $tripActivity->count() - 1);
    $points = $tripActivity->values()->map(fn ($day, $i) => [round($pad + $i * $step, 1), round($h - $pad - ($day['total'] / $top) * ($h - $pad * 2), 1)]);
    $line = $points->map(fn ($p) => $p[0].','.$p[1])->implode(' ');
    $area = 'M'.$points->first()[0].','.($h - $pad).' L'.$line.' L'.$points->last()[0].','.($h - $pad).' Z';
@endphp

@section('content')
    <x-admin.page-header title="Reports & Analytics" description="Counts computed from saved accounts and trips. Deleted trips are excluded." />

    <section class="admin-stats" aria-label="Report totals">
        <x-admin.stat-card metric="new-users" label="New accounts" :value="$newUsers" icon="users" tone="green" note="Last 30 days" />
        <x-admin.stat-card metric="new-trips" label="New trips" :value="$newTrips" icon="route" tone="blue" note="Last 30 days" />
        <x-admin.stat-card metric="all-users" label="All accounts" :value="$totals['users']" icon="users" tone="yellow" note="All roles" />
        <x-admin.stat-card metric="all-trips" label="All trips" :value="$totals['trips']" icon="mountain" tone="coral" note="Excludes deleted trips" />
    </section>

    <div class="admin-grid admin-grid-dashboard">
        <section class="admin-card" aria-labelledby="activity-heading" data-report="trip-activity">
            <div class="admin-card-heading">
                <div><h2 id="activity-heading">Trip planning activity</h2><p class="admin-card-sub">Trips created per day, last 30 days</p></div>
                <span class="admin-legend"><i></i>Trips created</span>
            </div>
            @if ($newTrips === 0)
                <x-admin.empty-state icon="chart">No trips were created in the last 30 days.</x-admin.empty-state>
            @else
                <svg class="admin-chart" viewBox="0 0 {{ $w }} {{ $h }}" role="img" aria-label="Line chart of trips created per day over the last 30 days; peak {{ $peak }} in one day">
                    @foreach ([0, 0.5, 1] as $fraction)
                        @php($y = round($h - $pad - $fraction * ($h - $pad * 2), 1))
                        <line x1="{{ $pad }}" x2="{{ $w - $pad / 2 }}" y1="{{ $y }}" y2="{{ $y }}" class="admin-chart-grid" />
                        <text x="{{ $pad - 8 }}" y="{{ $y + 4 }}" text-anchor="end" class="admin-chart-label">{{ (int) ($top * $fraction) }}</text>
                    @endforeach
                    <path d="{{ $area }}" class="admin-chart-area" />
                    <polyline points="{{ $line }}" class="admin-chart-line" />
                    @foreach ($tripActivity->values() as $i => $day)
                        @if (($i % 7 === 0 && $i < $tripActivity->count() - 4) || $i === $tripActivity->count() - 1)
                            <text x="{{ $points[$i][0] }}" y="{{ $h - 6 }}" text-anchor="middle" class="admin-chart-label">{{ $day['date']->format('M j') }}</text>
                        @endif
                        @if ($day['total'] > 0)<circle cx="{{ $points[$i][0] }}" cy="{{ $points[$i][1] }}" r="3" class="admin-chart-dot"><title>{{ $day['date']->format('M j') }}: {{ $day['total'] }} {{ \Illuminate\Support\Str::plural('trip', $day['total']) }}</title></circle>@endif
                    @endforeach
                </svg>
            @endif
        </section>

        <section class="admin-card" aria-labelledby="popular-destinations-heading" data-report="popular-destinations">
            <div class="admin-card-heading"><div><h2 id="popular-destinations-heading">Top destinations</h2><p class="admin-card-sub">Ranked by trips planned</p></div></div>
            @if ($popularDestinations->isEmpty())
                <x-admin.empty-state icon="map-pin">No trips have destinations selected yet.</x-admin.empty-state>
            @else
                <table class="admin-table admin-table-compact">
                    <thead class="sr-only"><tr><th scope="col">Destination</th><th scope="col">Trips</th></tr></thead>
                    <tbody>
                        @foreach ($popularDestinations->take(6) as $row)
                            <tr><td><span class="admin-rank-name"><span class="admin-tile admin-tile-sm admin-tone-blue"><x-admin.icon name="map-pin" size="14" /></span>{{ $row->name }}</span></td><td class="num admin-strong">{{ number_format($row->total) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>
    </div>

    <div class="admin-grid admin-grid-3">
        @foreach ([
            ['id' => 'trips-status', 'title' => 'Trips by status', 'rows' => $tripsByStatus->map(fn ($row) => ['label' => $label($row->status), 'total' => $row->total]), 'empty' => 'No trips have been created yet.', 'tone' => 'green'],
            ['id' => 'trips-type', 'title' => 'Trips by type', 'rows' => $tripsByType->map(fn ($row) => ['label' => $label($row->trip_type), 'total' => $row->total]), 'empty' => 'No trips have been created yet.', 'tone' => 'blue'],
            ['id' => 'users-role', 'title' => 'Users by role and status', 'rows' => $usersByRole->map(fn ($row) => ['label' => ($row->role === 'admin' ? 'Administrators' : 'Travelers').' · '.($row->is_active ? 'active' : 'inactive'), 'total' => $row->total]), 'empty' => 'No accounts exist yet.', 'tone' => 'yellow'],
            ['id' => 'transport-usage', 'title' => 'Transport modes selected', 'rows' => $transportUsage->map(fn ($row) => ['label' => $row->name, 'total' => $row->total]), 'empty' => 'No trips have transport modes selected yet.', 'tone' => 'teal'],
            ['id' => 'primary-transport', 'title' => 'Primary transport mode', 'rows' => $primaryTransport->map(fn ($row) => ['label' => $row->name, 'total' => $row->total]), 'empty' => 'No trips record a primary transport mode yet.', 'tone' => 'coral'],
        ] as $report)
            @php($max = max(1, (int) collect($report['rows'])->max('total')))
            <section class="admin-card" aria-labelledby="{{ $report['id'] }}-heading" data-report="{{ $report['id'] }}">
                <div class="admin-card-heading"><h2 id="{{ $report['id'] }}-heading">{{ $report['title'] }}</h2></div>
                @if (collect($report['rows'])->isEmpty())
                    <x-admin.empty-state icon="chart">{{ $report['empty'] }}</x-admin.empty-state>
                @else
                    <table class="admin-table admin-table-compact admin-bars">
                        <thead class="sr-only"><tr><th scope="col">Group</th><th scope="col">Count</th><th scope="col">Share</th></tr></thead>
                        <tbody>
                            @foreach ($report['rows'] as $row)
                                <tr><td>{{ $row['label'] }}</td><td class="num admin-strong">{{ number_format($row['total']) }}</td><td class="admin-bar-cell"><div class="admin-bar admin-tone-{{ $report['tone'] }}" aria-hidden="true"><span style="width: {{ round($row['total'] / $max * 100) }}%"></span></div></td></tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </section>
        @endforeach
    </div>
@endsection
