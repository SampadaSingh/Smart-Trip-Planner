@extends('layouts.admin')

@section('title', 'Administration dashboard')

@section('content')
    <header class="admin-page-header">
        <div>
            <p class="eyebrow">Overview</p>
            <h1>Dashboard</h1>
            <p>Current totals from the database, the latest accounts and trips, and basic system health.</p>
        </div>
    </header>

    <section class="admin-stats" aria-label="Current database totals">
        @foreach ($metrics as $metric)
            <article class="admin-stat" data-metric="{{ $metric['key'] }}">
                <span>{{ $metric['label'] }}</span>
                <strong>{{ number_format($metric['value']) }}</strong>
                <small>{{ $metric['note'] }}</small>
            </article>
        @endforeach
    </section>

    <div class="admin-grid admin-grid-2">
        <section class="admin-card" aria-labelledby="recent-users-heading">
            <div class="admin-card-heading">
                <h2 id="recent-users-heading">Recent users</h2>
                <a class="text-link" href="{{ route('admin.users.index') }}">All users</a>
            </div>
            @if ($recentUsers->isEmpty())
                <p class="admin-empty">No accounts have been registered yet.</p>
            @else
                <ul class="admin-list">
                    @foreach ($recentUsers as $user)
                        <li>
                            <span><a class="text-link" href="{{ route('admin.users.show', $user->id) }}">{{ $user->name }}</a><br><small>{{ $user->email }}</small></span>
                            <span>
                                <span class="admin-badge">{{ ucfirst($user->role) }}</span>
                                <span @class(['admin-badge', 'is-good' => $user->is_active, 'is-bad' => ! $user->is_active])>{{ $user->is_active ? 'Active' : 'Inactive' }}</span>
                                <br><small>Joined {{ $user->created_at?->format('M j, Y') }}</small>
                            </span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section class="admin-card" aria-labelledby="recent-trips-heading">
            <div class="admin-card-heading">
                <h2 id="recent-trips-heading">Recent trips</h2>
                <a class="text-link" href="{{ route('admin.reports.index') }}">Trip reports</a>
            </div>
            @if ($recentTrips->isEmpty())
                <p class="admin-empty">No trips have been created yet.</p>
            @else
                <ul class="admin-list">
                    @foreach ($recentTrips as $trip)
                        <li>
                            <span><strong>{{ $trip->title }}</strong><br><small>{{ $trip->user?->name ?? 'Unknown traveler' }} · {{ ucfirst($trip->trip_type ?? 'unspecified') }}</small></span>
                            <span>
                                <span class="admin-badge">{{ ucfirst(str_replace('_', ' ', $trip->status)) }}</span>
                                <br><small>{{ $trip->start_date?->format('M j, Y') ?? 'No dates' }}@if ($trip->end_date) – {{ $trip->end_date->format('M j, Y') }}@endif</small>
                            </span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>

    <div class="admin-grid admin-grid-2">
        <section class="admin-card" aria-labelledby="quick-links-heading">
            <h2 id="quick-links-heading">Quick links</h2>
            <nav class="admin-quick-links" aria-label="Administrator quick links">
                <a href="{{ route('admin.places.index') }}">Review places &amp; attractions</a>
                <a href="{{ route('admin.destinations.index') }}">Browse destinations</a>
                <a href="{{ route('admin.trekking-packages.index') }}">Trekking packages</a>
                <a href="{{ route('admin.transport-pricing.index') }}">Transport &amp; pricing</a>
                <a href="{{ route('admin.data-management.index') }}">Imports &amp; data quality</a>
                <a href="{{ route('admin.geographic.reviews.index') }}">Review queue</a>
            </nav>
        </section>

        <section class="admin-card" aria-labelledby="system-heading">
            <div class="admin-card-heading">
                <h2 id="system-heading">System status</h2>
                <a class="text-link" href="{{ route('admin.system-monitoring.index') }}">Details</a>
            </div>
            <dl class="admin-defs">
                <dt>Database</dt>
                <dd><span @class(['admin-badge', 'is-good' => $systemStatus['database']['ok'], 'is-bad' => ! $systemStatus['database']['ok']])>{{ $systemStatus['database']['ok'] ? 'Connected' : 'Unavailable' }}</span> {{ $systemStatus['database']['driver'] }}</dd>
                <dt>Migrations</dt>
                <dd><span @class(['admin-badge', 'is-good' => $systemStatus['migrations_ok'], 'is-warn' => ! $systemStatus['migrations_ok']])>{{ $systemStatus['migrations_ok'] ? 'Up to date' : $systemStatus['pending_migrations'].' pending' }}</span></dd>
                <dt>Queue</dt>
                <dd>{{ $systemStatus['queue']['connection'] }}@if ($systemStatus['queue']['pending'] !== null) · {{ number_format($systemStatus['queue']['pending']) }} waiting @endif</dd>
                <dt>Failed jobs</dt>
                <dd>@if ($systemStatus['failed_jobs'] === null) Not tracked @else <span @class(['admin-badge', 'is-good' => $systemStatus['failed_jobs'] === 0, 'is-warn' => $systemStatus['failed_jobs'] > 0])>{{ number_format($systemStatus['failed_jobs']) }}</span> @endif</dd>
            </dl>
        </section>
    </div>
@endsection
