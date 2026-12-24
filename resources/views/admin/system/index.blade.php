@extends('layouts.admin')

@section('title', 'System Monitoring')

@section('content')
    <x-admin.page-header title="System Monitoring" description="Read-only checks taken when this page loads. Credentials, keys and connection strings are never displayed." />

    <section class="admin-stats admin-stats-3" aria-label="Health checks">
        <x-admin.stat-card data-check="database" label="Database" :value="$database['ok'] ? 'Connected' : 'Unavailable'" icon="database" :tone="$database['ok'] ? 'green' : 'coral'" :note="$database['driver'].($database['latency_ms'] !== null ? ' · '.$database['latency_ms'].' ms' : '')" />
        <x-admin.stat-card data-check="migrations" label="Migrations" :value="$migrations['ok'] ? 'Up to date' : count($migrations['pending']).' pending'" icon="layers" :tone="$migrations['ok'] ? 'blue' : 'yellow'" :note="$migrations['ran'].' of '.$migrations['total'].' files ran'" />
        <x-admin.stat-card data-check="cache" label="Cache" :value="$cache['ok'] ? 'Read/write OK' : 'Failed'" icon="zap" :tone="$cache['ok'] ? 'teal' : 'coral'" :note="$cache['store'].' store'" />
    </section>

    @if ($migrations['pending'])
        <div class="admin-alert admin-alert-warn" role="status">
            <x-admin.icon name="alert" size="18" />
            <div><strong>{{ count($migrations['pending']) }} pending {{ \Illuminate\Support\Str::plural('migration', count($migrations['pending'])) }}.</strong> Apply with <code>php artisan migrate</code> after a backup.
                <ul>@foreach ($migrations['pending'] as $name)<li>{{ $name }}</li>@endforeach</ul>
            </div>
        </div>
    @endif

    <div class="admin-grid admin-grid-2">
        <section class="admin-card" aria-labelledby="queue-heading" data-check="queue">
            <div class="admin-card-heading"><h2 id="queue-heading">Queue &amp; failed jobs</h2></div>
            <dl class="admin-details admin-details-1">
                <div><dt>Connection</dt><dd>{{ $queue['connection'] }} ({{ $queue['driver'] }})</dd></div>
                <div><dt>Waiting jobs</dt><dd>{{ $queue['pending'] !== null ? number_format($queue['pending']) : 'Not available for this driver' }}</dd></div>
                @if ($queue['oldest_available_at'])<div><dt>Oldest waiting</dt><dd>{{ $queue['oldest_available_at']->diffForHumans() }}</dd></div>@endif
                <div><dt>Failed jobs</dt><dd>@if ($failedJobs['available'])<x-admin.badge :tone="$failedJobs['count'] === 0 ? 'green' : 'yellow'">{{ number_format($failedJobs['count']) }}</x-admin.badge>@else Not tracked @endif</dd></div>
            </dl>
            @if ($failedJobs['recent']->isNotEmpty())
                <div class="admin-table-wrap">
                    <table class="admin-table admin-table-compact">
                        <thead><tr><th scope="col">ID</th><th scope="col">Queue</th><th scope="col">Exception</th><th scope="col">Failed at</th></tr></thead>
                        <tbody>@foreach ($failedJobs['recent'] as $job)<tr><td>{{ $job->id }}</td><td>{{ $job->queue }}</td><td>{{ $job->exception }}</td><td class="admin-nowrap">{{ $job->failed_at }}</td></tr>@endforeach</tbody>
                    </table>
                </div>
                <p class="admin-card-sub">Inspect or retry from the terminal with <code>php artisan queue:failed</code>.</p>
            @endif
        </section>

        <section class="admin-card" aria-labelledby="storage-heading" data-check="storage">
            <div class="admin-card-heading"><h2 id="storage-heading">Storage</h2></div>
            <ul class="admin-status-list">
                @foreach ($storage as $check)
                    <li><span>{{ $check['label'] }}</span><x-admin.badge :tone="$check['ok'] ? 'green' : 'yellow'">{{ $check['ok'] ? 'Yes' : 'No' }}</x-admin.badge></li>
                @endforeach
            </ul>
        </section>
    </div>

    <section class="admin-card" aria-labelledby="providers-heading" data-check="providers">
        <div class="admin-card-heading"><h2 id="providers-heading">Providers &amp; runtime</h2></div>
        <dl class="admin-details admin-details-3">
            @foreach ($providers as $row)<div><dt>{{ $row['label'] }}</dt><dd>{{ $row['value'] }}</dd></div>@endforeach
            @foreach ($runtime as $row)<div><dt>{{ $row['label'] }}</dt><dd>{{ $row['value'] }}</dd></div>@endforeach
        </dl>
    </section>
@endsection
