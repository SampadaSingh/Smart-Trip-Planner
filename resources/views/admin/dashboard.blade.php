@extends('layouts.admin')

@section('title', 'Dashboard')

@section('content')
    <x-admin.page-header title="Dashboard" />

    <section class="admin-welcome" aria-label="Welcome">
        <div>
            <p class="admin-welcome-title">Welcome back, Administrator!</p>
            <p>Here is what is happening across Smart Trip Planner today, {{ now()->format('l, F j') }}.</p>
        </div>
    </section>

    <section class="admin-stats admin-stats-5" aria-label="Platform totals">
        @foreach ($metrics as $metric)
            <x-admin.stat-card :metric="$metric['key']" :label="$metric['label']" :value="$metric['value']" :icon="$metric['icon']" :tone="$metric['tone']" :note="$metric['note']" />
        @endforeach
    </section>

    <div class="admin-grid admin-grid-2">
        <section class="admin-card" aria-labelledby="recent-users-heading">
            <div class="admin-card-heading">
                <h2 id="recent-users-heading">Recent Users</h2>
                <a class="admin-link" href="{{ route('admin.users.index') }}">View all<x-admin.icon name="arrow-right" size="14" /></a>
            </div>
            @if ($recentUsers->isEmpty())
                <x-admin.empty-state icon="users">No accounts have been registered yet.</x-admin.empty-state>
            @else
                <div class="admin-table-wrap">
                    <table class="admin-table">
                        <thead><tr><th scope="col">Name</th><th scope="col">Email</th><th scope="col">Registered</th><th scope="col">Status</th></tr></thead>
                        <tbody>
                            @foreach ($recentUsers as $user)
                                <tr>
                                    <td><a class="admin-row-link" href="{{ route('admin.users.show', $user->id) }}" data-modal-url="{{ route('admin.users.show', $user->id) }}">{{ $user->name }}</a></td>
                                    <td class="admin-muted">{{ $user->email }}</td>
                                    <td class="admin-nowrap">{{ $user->created_at?->format('M j, Y') }}</td>
                                    <td><x-admin.badge :tone="$user->is_active ? 'green' : 'red'">{{ $user->is_active ? 'Active' : 'Inactive' }}</x-admin.badge></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        <section class="admin-card" aria-labelledby="recent-trips-heading">
            <div class="admin-card-heading">
                <h2 id="recent-trips-heading">Recent Trips</h2>
                <a class="admin-link" href="{{ route('admin.reports.index') }}">View all<x-admin.icon name="arrow-right" size="14" /></a>
            </div>
            @if ($recentTrips->isEmpty())
                <x-admin.empty-state icon="route">No trips have been created yet.</x-admin.empty-state>
            @else
                <div class="admin-table-wrap">
                    <table class="admin-table">
                        <thead><tr><th scope="col">Traveler</th><th scope="col">Destination</th><th scope="col">Date</th><th scope="col">Status</th></tr></thead>
                        <tbody>
                            @foreach ($recentTrips as $trip)
                                <tr>
                                    <td>{{ $trip->user?->name ?? 'Unknown traveler' }}<small>{{ $trip->title }}</small></td>
                                    <td>{{ $trip->primaryDestination?->name ?? $trip->destinations->first()?->name ?? 'Not selected' }}</td>
                                    <td class="admin-nowrap">{{ $trip->start_date?->format('M j, Y') ?? 'No dates' }}</td>
                                    <td>@include('admin.partials.trip-status', ['status' => $trip->status])</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </div>

    <div class="admin-grid admin-grid-dashboard">
        <section class="admin-card" aria-labelledby="quick-links-heading">
            <div class="admin-card-heading"><h2 id="quick-links-heading">Quick Links</h2></div>
            <nav class="admin-quick-links" aria-label="Administrator quick links">
                @foreach ([
                    ['Manage Users', 'admin.users.index', 'users', 'green'],
                    ['Manage Destinations', 'admin.destinations.index', 'map-pin', 'blue'],
                    ['Manage Places', 'admin.places.index', 'landmark', 'yellow'],
                    ['Manage Trekking', 'admin.trekking-packages.index', 'mountain', 'coral'],
                    ['Manage Transport', 'admin.transport-pricing.index', 'bus', 'teal'],
                ] as [$text, $route, $icon, $tone])
                    <a class="admin-quick-link" href="{{ route($route) }}">
                        <span class="admin-tile admin-tone-{{ $tone }}"><x-admin.icon :name="$icon" size="18" /></span>
                        <span>{{ $text }}</span>
                        <x-admin.icon name="chevron-right" size="16" />
                    </a>
                @endforeach
            </nav>
        </section>

        <section class="admin-card" aria-labelledby="system-heading">
            <div class="admin-card-heading">
                <h2 id="system-heading">System Status</h2>
                <a class="admin-link" href="{{ route('admin.system-monitoring.index') }}">Details<x-admin.icon name="arrow-right" size="14" /></a>
            </div>
            @php($queue = $systemStatus['queue'])
            <ul class="admin-status-list">
                <li>
                    <span class="admin-tile admin-tone-green"><x-admin.icon name="database" size="16" /></span>
                    <span><strong>Database</strong><small>{{ $systemStatus['database']['driver'] }}@if ($systemStatus['database']['latency_ms'] !== null) · {{ $systemStatus['database']['latency_ms'] }} ms @endif</small></span>
                    <x-admin.badge :tone="$systemStatus['database']['ok'] ? 'green' : 'red'">{{ $systemStatus['database']['ok'] ? 'Connected' : 'Unavailable' }}</x-admin.badge>
                </li>
                <li>
                    <span class="admin-tile admin-tone-blue"><x-admin.icon name="layers" size="16" /></span>
                    <span><strong>Queue</strong><small>{{ $queue['connection'] }}@if ($queue['pending'] !== null) · {{ number_format($queue['pending']) }} waiting @endif</small></span>
                    @if ($queue['pending'] === null)
                        <x-admin.badge>Not tracked</x-admin.badge>
                    @else
                        <x-admin.badge :tone="$queue['pending'] > 0 ? 'yellow' : 'green'">{{ $queue['pending'] > 0 ? 'Jobs waiting' : 'Idle' }}</x-admin.badge>
                    @endif
                </li>
                <li>
                    <span class="admin-tile admin-tone-yellow"><x-admin.icon name="zap" size="16" /></span>
                    <span><strong>Cache</strong><small>{{ $systemStatus['cache']['store'] }} store</small></span>
                    <x-admin.badge :tone="$systemStatus['cache']['ok'] ? 'green' : 'red'">{{ $systemStatus['cache']['ok'] ? 'Read/write OK' : 'Failed' }}</x-admin.badge>
                </li>
            </ul>
        </section>
    </div>
@endsection
