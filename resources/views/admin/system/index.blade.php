@extends('layouts.admin')

@section('title', 'System Monitoring')

@section('content')
    <header class="admin-page-header">
        <div>
            <p class="eyebrow">Data &amp; operations</p>
            <h1>System Monitoring</h1>
            <p>Live, read-only checks taken when this page loads. Credentials, keys and connection strings are never displayed.</p>
        </div>
    </header>

    <div class="admin-grid admin-grid-3">
        <section class="admin-card" aria-labelledby="db-heading" data-check="database">
            <h2 id="db-heading">Database</h2>
            <dl class="admin-defs">
                <dt>Connection</dt><dd><span @class(['admin-badge', 'is-good' => $database['ok'], 'is-bad' => ! $database['ok']])>{{ $database['ok'] ? 'Connected' : 'Unavailable' }}</span></dd>
                <dt>Driver</dt><dd>{{ $database['driver'] }}</dd>
                <dt>Database</dt><dd>{{ $database['database'] ?? '—' }}</dd>
                <dt>Response</dt><dd>{{ $database['latency_ms'] !== null ? $database['latency_ms'].' ms' : '—' }}</dd>
            </dl>
        </section>

        <section class="admin-card" aria-labelledby="migrations-heading" data-check="migrations">
            <h2 id="migrations-heading">Migrations</h2>
            <dl class="admin-defs">
                <dt>Status</dt><dd><span @class(['admin-badge', 'is-good' => $migrations['ok'], 'is-warn' => ! $migrations['ok']])>{{ $migrations['ok'] ? 'Up to date' : count($migrations['pending']).' pending' }}</span></dd>
                <dt>Ran</dt><dd>{{ $migrations['ran'] }} of {{ $migrations['total'] }} files</dd>
            </dl>
            @if ($migrations['pending'])
                <ul class="admin-list mt-2">@foreach ($migrations['pending'] as $name)<li><small>{{ $name }}</small></li>@endforeach</ul>
                <p class="admin-hint">Apply with <code>php artisan migrate</code> after a backup.</p>
            @endif
        </section>

        <section class="admin-card" aria-labelledby="cache-heading" data-check="cache">
            <h2 id="cache-heading">Cache &amp; storage</h2>
            <dl class="admin-defs">
                <dt>Cache ({{ $cache['store'] }})</dt><dd><span @class(['admin-badge', 'is-good' => $cache['ok'], 'is-bad' => ! $cache['ok']])>{{ $cache['ok'] ? 'Read/write OK' : 'Failed' }}</span></dd>
                @foreach ($storage as $check)
                    <dt>{{ $check['label'] }}</dt><dd><span @class(['admin-badge', 'is-good' => $check['ok'], 'is-warn' => ! $check['ok']])>{{ $check['ok'] ? 'Yes' : 'No' }}</span></dd>
                @endforeach
            </dl>
        </section>
    </div>

    <div class="admin-grid admin-grid-2">
        <section class="admin-card" aria-labelledby="queue-heading" data-check="queue">
            <h2 id="queue-heading">Queue and failed jobs</h2>
            <dl class="admin-defs">
                <dt>Connection</dt><dd>{{ $queue['connection'] }} ({{ $queue['driver'] }})</dd>
                <dt>Waiting jobs</dt><dd>{{ $queue['pending'] !== null ? number_format($queue['pending']) : 'Not available for this driver' }}</dd>
                @if ($queue['oldest_available_at'])<dt>Oldest waiting</dt><dd>{{ $queue['oldest_available_at']->diffForHumans() }}</dd>@endif
                <dt>Failed jobs</dt><dd>@if ($failedJobs['available'])<span @class(['admin-badge', 'is-good' => $failedJobs['count'] === 0, 'is-warn' => $failedJobs['count'] > 0])>{{ number_format($failedJobs['count']) }}</span>@else Not tracked @endif</dd>
            </dl>
            @if ($failedJobs['recent']->isNotEmpty())
                <div class="admin-table-wrap mt-3">
                    <table class="admin-table">
                        <thead><tr><th scope="col">ID</th><th scope="col">Queue</th><th scope="col">Exception</th><th scope="col">Failed at</th></tr></thead>
                        <tbody>@foreach ($failedJobs['recent'] as $job)<tr><td>{{ $job->id }}</td><td>{{ $job->queue }}</td><td>{{ $job->exception }}</td><td>{{ $job->failed_at }}</td></tr>@endforeach</tbody>
                    </table>
                </div>
                <p class="admin-hint">Inspect or retry from the terminal with <code>php artisan queue:failed</code>.</p>
            @endif
            <p class="admin-hint">Imports are processed by a queue worker (<code>php artisan queue:work</code>).</p>
        </section>

        <section class="admin-card" aria-labelledby="providers-heading" data-check="providers">
            <h2 id="providers-heading">Providers and runtime</h2>
            <dl class="admin-defs">
                @foreach ($providers as $row)<dt>{{ $row['label'] }}</dt><dd>{{ $row['value'] }}</dd>@endforeach
                @foreach ($runtime as $row)<dt>{{ $row['label'] }}</dt><dd>{{ $row['value'] }}</dd>@endforeach
            </dl>
        </section>
    </div>
@endsection
