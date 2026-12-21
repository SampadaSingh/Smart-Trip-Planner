@extends('layouts.admin')

@section('title', 'Data Management')

@section('content')
    <header class="admin-page-header">
        <div>
            <p class="eyebrow">Data &amp; operations</p>
            <h1>Data Management</h1>
            <p>Catalog record counts, import history, data-quality governance and the maintenance actions that already exist in the application.</p>
        </div>
        <div class="admin-actions">
            <a class="button button-primary button-small" href="{{ route('admin.geographic.index') }}">New OSM import</a>
            <a class="button button-outline button-small" href="{{ route('admin.geographic.quality.index') }}">Quality report</a>
        </div>
    </header>

    @if (session('status'))<p class="notice notice-success" role="status">{{ session('status') }}</p>@endif

    <section class="admin-stats" aria-label="Catalog record counts">
        @foreach ($catalogCounts as $count)
            <article class="admin-stat"><span>{{ $count['label'] }}</span><strong>{{ number_format($count['value']) }}</strong></article>
        @endforeach
    </section>

    <div class="admin-grid admin-grid-2">
        <section class="admin-card" aria-labelledby="governance-heading">
            <h2 id="governance-heading">Governance queues</h2>
            <ul class="admin-list">
                @foreach ($governance as $item)
                    <li><a class="text-link" href="{{ $item['route'] }}">{{ $item['label'] }}</a><span @class(['admin-badge', 'is-good' => $item['value'] === 0, 'is-warn' => $item['value'] > 0])>{{ number_format($item['value']) }}</span></li>
                @endforeach
            </ul>
        </section>

        <section class="admin-card" aria-labelledby="maintenance-heading">
            <h2 id="maintenance-heading">Maintenance actions</h2>
            <p class="admin-hint">Each action runs an existing, authorized operation and is recorded in the admin activity log.</p>
            @if ($latestAudit)
                <p class="admin-hint">Latest quality audit: #{{ $latestAudit->id }} on {{ $latestAudit->created_at?->format('M j, Y H:i') }}@if ($latestAudit->duration_ms) ({{ number_format($latestAudit->duration_ms) }} ms)@endif.</p>
            @else
                <p class="admin-hint">No quality audit has been run yet.</p>
            @endif
            <div class="admin-actions">
                <form method="POST" action="{{ route('admin.geographic.quality.run') }}" data-confirm="Run the full data quality audit now? It recomputes scores and records duplicate candidates, which can take a while.">
                    @csrf
                    <button class="button button-outline button-small" type="submit">Run quality audit</button>
                </form>
                <form method="POST" action="{{ route('admin.geographic.duplicates.scan') }}" data-confirm="Scan destinations and attractions for duplicate candidates now? Nothing is merged automatically.">
                    @csrf
                    <button class="button button-outline button-small" type="submit">Scan for duplicates</button>
                </form>
            </div>
        </section>
    </div>

    <section class="admin-card" aria-labelledby="imports-heading">
        <h2 id="imports-heading">Import runs</h2>
        <div class="admin-table-wrap">
            <table class="admin-table">
                <thead><tr><th scope="col">Run</th><th scope="col">Operation</th><th scope="col">Status</th><th scope="col">Records</th><th scope="col">Started / finished</th><th scope="col">Requested by</th></tr></thead>
                <tbody>
                    @forelse ($runs as $run)
                        <tr>
                            <td>#{{ $run->id }}@if ($run->is_dry_run)<small>Dry run</small>@endif</td>
                            <td>{{ $run->source_provider ?? 'osm' }} · {{ $run->operation }}</td>
                            <td><span @class(['admin-badge', 'is-good' => $run->status === 'succeeded', 'is-warn' => in_array($run->status, ['queued', 'running', 'partial'], true), 'is-bad' => $run->status === 'failed'])>{{ ucfirst($run->status) }}</span></td>
                            <td>@forelse (collect($run->counters ?? [])->filter(fn ($value) => is_numeric($value))->take(4) as $label => $value)<small>{{ str_replace('_', ' ', $label) }}: {{ number_format($value) }}</small>@empty<small>No counts recorded</small>@endforelse</td>
                            <td>{{ $run->started_at?->format('M j, Y H:i') ?? 'Not started' }}<small>{{ $run->finished_at?->format('M j, Y H:i') ?? '' }}</small></td>
                            <td>{{ $run->requestedBy?->name ?? 'Command line' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><p class="admin-empty">No imports have been run.</p></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="admin-pagination">{{ $runs->links() }}</div>
    </section>

    <div class="admin-grid admin-grid-2">
        <section class="admin-card" aria-labelledby="activity-heading">
            <h2 id="activity-heading">Recent admin activity</h2>
            @if ($activity->isEmpty())
                <p class="admin-empty">No administrator actions have been logged.</p>
            @else
                <ul class="admin-list">
                    @foreach ($activity as $log)
                        <li><span>{{ $log->description ?? $log->action }}<br><small>{{ $log->action }}</small></span><small>{{ $log->admin?->name ?? 'System' }} · {{ $log->created_at?->format('M j, H:i') }}</small></li>
                    @endforeach
                </ul>
            @endif
        </section>
        <section class="admin-card" aria-labelledby="commands-heading">
            <h2 id="commands-heading">Command-line imports</h2>
            <p class="admin-hint">Large imports run from the server terminal, not the browser. Reference only.</p>
            <ul class="admin-list">
                @foreach ($commands as $command)
                    <li><code>php artisan {{ $command['name'] }}</code><small>{{ $command['purpose'] }}</small></li>
                @endforeach
            </ul>
        </section>
    </div>
@endsection
