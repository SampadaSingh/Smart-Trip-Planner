@extends('layouts.admin')

@section('title', 'Reports & Analytics')

@php
    $label = fn ($value) => $value === null || $value === '' ? 'Not set' : ucfirst(str_replace('_', ' ', $value));
@endphp

@section('content')
    <header class="admin-page-header">
        <div>
            <p class="eyebrow">Insights</p>
            <h1>Reports &amp; Analytics</h1>
            <p>Counts computed from saved accounts and trips. Deleted trips are excluded.</p>
        </div>
    </header>

    <section class="admin-stats" aria-label="Last 30 days">
        <article class="admin-stat" data-metric="new-users"><span>New accounts</span><strong>{{ number_format($newUsers) }}</strong><small>Last 30 days</small></article>
        <article class="admin-stat" data-metric="new-trips"><span>New trips</span><strong>{{ number_format($newTrips) }}</strong><small>Last 30 days</small></article>
    </section>

    <div class="admin-grid admin-grid-2">
        @foreach ([
            ['id' => 'trips-status', 'title' => 'Trips by status', 'rows' => $tripsByStatus->map(fn ($row) => ['label' => $label($row->status), 'total' => $row->total]), 'empty' => 'No trips have been created yet.'],
            ['id' => 'trips-type', 'title' => 'Trips by type', 'rows' => $tripsByType->map(fn ($row) => ['label' => $label($row->trip_type), 'total' => $row->total]), 'empty' => 'No trips have been created yet.'],
            ['id' => 'users-role', 'title' => 'Users by role and status', 'rows' => $usersByRole->map(fn ($row) => ['label' => ($row->role === 'admin' ? 'Administrators' : 'Travelers').' · '.($row->is_active ? 'active' : 'inactive'), 'total' => $row->total]), 'empty' => 'No accounts exist yet.'],
            ['id' => 'popular-destinations', 'title' => 'Popular destinations', 'rows' => $popularDestinations->map(fn ($row) => ['label' => $row->name, 'total' => $row->total]), 'empty' => 'No trips have destinations selected yet.'],
            ['id' => 'transport-usage', 'title' => 'Transport modes selected for trips', 'rows' => $transportUsage->map(fn ($row) => ['label' => $row->name, 'total' => $row->total]), 'empty' => 'No trips have transport modes selected yet.'],
            ['id' => 'primary-transport', 'title' => 'Primary transport mode', 'rows' => $primaryTransport->map(fn ($row) => ['label' => $row->name, 'total' => $row->total]), 'empty' => 'No trips record a primary transport mode yet.'],
        ] as $report)
            @php($max = max(1, (int) collect($report['rows'])->max('total')))
            <section class="admin-card" aria-labelledby="{{ $report['id'] }}-heading" data-report="{{ $report['id'] }}">
                <h2 id="{{ $report['id'] }}-heading">{{ $report['title'] }}</h2>
                @if (collect($report['rows'])->isEmpty())
                    <p class="admin-empty">{{ $report['empty'] }}</p>
                @else
                    <table class="admin-table">
                        <thead><tr><th scope="col">Group</th><th scope="col" class="num">Count</th><th scope="col"><span class="sr-only">Share</span></th></tr></thead>
                        <tbody>
                            @foreach ($report['rows'] as $row)
                                <tr><td>{{ $row['label'] }}</td><td class="num">{{ number_format($row['total']) }}</td><td style="width: 40%"><div class="admin-bar" aria-hidden="true"><span style="width: {{ round($row['total'] / $max * 100) }}%"></span></div></td></tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </section>
        @endforeach
    </div>
@endsection
