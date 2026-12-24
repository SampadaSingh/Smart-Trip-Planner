@extends('layouts.admin')

@section('title', 'Data Management')

@section('content')
    <x-admin.page-header title="Data Management" description="Catalog record counts, import history and the maintenance operations that already exist in the application.">
        <a class="admin-btn admin-btn-secondary" href="{{ route('admin.geographic.quality.index') }}"><x-admin.icon name="file" size="16" />Quality report</a>
        <a class="admin-btn admin-btn-primary" href="{{ route('admin.geographic.index') }}"><x-admin.icon name="download" size="16" />New OSM import</a>
    </x-admin.page-header>

    <section class="admin-counts" aria-label="Catalog record counts">
        @foreach ($catalogCounts as $count)
            <div><span>{{ $count['label'] }}</span><strong>{{ number_format($count['value']) }}</strong></div>
        @endforeach
    </section>

    <div class="admin-grid admin-grid-2">
        <section class="admin-card" aria-labelledby="governance-heading">
            <div class="admin-card-heading"><h2 id="governance-heading">Review queues</h2></div>
            <ul class="admin-status-list">
                @foreach ($governance as $item)
                    <li>
                        <span><a class="admin-row-link" href="{{ $item['route'] }}">{{ $item['label'] }}</a></span>
                        <x-admin.badge :tone="$item['value'] > 0 ? 'yellow' : 'green'">{{ number_format($item['value']) }}</x-admin.badge>
                    </li>
                @endforeach
            </ul>
        </section>

        <section class="admin-card" aria-labelledby="maintenance-heading">
            <div class="admin-card-heading"><h2 id="maintenance-heading">Maintenance</h2></div>
            <p class="admin-card-sub">
                @if ($latestAudit)
                    Latest quality audit #{{ $latestAudit->id }} ran {{ $latestAudit->created_at?->format('M j, Y H:i') }}@if ($latestAudit->duration_ms) in {{ number_format($latestAudit->duration_ms) }} ms @endif.
                @else
                    No quality audit has been run yet.
                @endif
                Each action is recorded in the admin activity log.
            </p>
            <div class="admin-actions">
                <form method="POST" action="{{ route('admin.geographic.quality.run') }}" data-confirm="Run the full data quality audit now? It recomputes scores and records duplicate candidates, which can take a while." data-confirm-label="Run audit">
                    @csrf
                    <button class="admin-btn admin-btn-secondary" type="submit"><x-admin.icon name="refresh" size="16" />Run quality audit</button>
                </form>
                <form method="POST" action="{{ route('admin.geographic.duplicates.scan') }}" data-confirm="Scan destinations and attractions for duplicate candidates now? Nothing is merged automatically." data-confirm-label="Start scan">
                    @csrf
                    <button class="admin-btn admin-btn-secondary" type="submit"><x-admin.icon name="copy" size="16" />Scan for duplicates</button>
                </form>
            </div>
        </section>
    </div>

    <section class="admin-card admin-card-flush" aria-labelledby="imports-heading">
        <div class="admin-card-heading admin-card-heading-pad"><h2 id="imports-heading">Import runs</h2></div>
        <div class="admin-table-wrap">
            <table class="admin-table">
                <thead><tr><th scope="col">Run</th><th scope="col">Data source</th><th scope="col">Status</th><th scope="col" class="num">Records</th><th scope="col" class="num">Failed</th><th scope="col">Last operation</th><th scope="col" class="admin-actions-col"><span class="sr-only">Actions</span></th></tr></thead>
                <tbody>
                    @forelse ($runs as $run)
                        @php($counters = collect($run->counters ?? [])->filter(fn ($value) => is_numeric($value)))
                        @php($failed = $counters->only(['failed', 'errors', 'error_count', 'failed_records'])->sum())
                        @php($records = $counters->except(['failed', 'errors', 'error_count', 'failed_records'])->sum())
                        <tr>
                            <td class="admin-strong">#{{ $run->id }}@if ($run->is_dry_run)<small>Dry run</small>@endif</td>
                            <td>{{ strtoupper($run->source_provider ?? 'osm') }}<small>{{ ucfirst($run->operation) }}</small></td>
                            <td><x-admin.badge :tone="match ($run->status) { 'succeeded' => 'green', 'failed' => 'red', 'queued', 'running', 'partial' => 'yellow', default => 'neutral' }">{{ ucfirst($run->status) }}</x-admin.badge></td>
                            <td class="num">{{ $counters->isEmpty() ? '—' : number_format($records) }}</td>
                            <td class="num">{{ $counters->isEmpty() ? '—' : number_format($failed) }}</td>
                            <td class="admin-nowrap">{{ ($run->finished_at ?? $run->started_at)?->format('M j, Y H:i') ?? 'Not started' }}<small>{{ $run->requestedBy?->name ?? 'Command line' }}</small></td>
                            <td class="admin-row-actions">
                                <button type="button" class="admin-icon-button" data-modal-open="run-{{ $run->id }}" aria-label="View import #{{ $run->id }} details" title="View details"><x-admin.icon name="eye" size="16" /></button>
                                <x-admin.modal :id="'run-'.$run->id" :title="'Import #'.$run->id">
                                    <div class="admin-modal-body">
                                        <dl class="admin-details">
                                            <div><dt>Status</dt><dd>{{ ucfirst($run->status) }}@if ($run->is_dry_run) (dry run)@endif</dd></div>
                                            <div><dt>Operation</dt><dd>{{ strtoupper($run->source_provider ?? 'osm') }} · {{ $run->operation }}</dd></div>
                                            <div><dt>Started</dt><dd>{{ $run->started_at?->format('M j, Y H:i:s') ?? 'Not started' }}</dd></div>
                                            <div><dt>Finished</dt><dd>{{ $run->finished_at?->format('M j, Y H:i:s') ?? '—' }}</dd></div>
                                            <div><dt>Duration</dt><dd>{{ $run->duration_ms !== null ? number_format($run->duration_ms).' ms' : '—' }}</dd></div>
                                            <div><dt>Attempts</dt><dd>{{ $run->attempts ?? '—' }}</dd></div>
                                            <div><dt>Requested by</dt><dd>{{ $run->requestedBy?->name ?? 'Command line' }}</dd></div>
                                        </dl>
                                        <h3 class="admin-subheading">Record counts</h3>
                                        @if ($counters->isEmpty())
                                            <p class="admin-card-sub">No counts were recorded.</p>
                                        @else
                                            <dl class="admin-details admin-details-3">
                                                @foreach ($counters as $key => $value)<div><dt>{{ ucfirst(str_replace('_', ' ', $key)) }}</dt><dd>{{ number_format($value) }}</dd></div>@endforeach
                                            </dl>
                                        @endif
                                        @if ($run->error)
                                            <h3 class="admin-subheading">Error</h3>
                                            <p class="admin-alert admin-alert-error">{{ \Illuminate\Support\Str::limit($run->error, 400) }}</p>
                                        @endif
                                    </div>
                                    <footer class="admin-modal-footer">
                                        <button type="button" class="admin-btn admin-btn-secondary" data-modal-close>Close</button>
                                        <a class="admin-btn admin-btn-secondary" href="{{ route('admin.geographic.imports.errors', $run) }}"><x-admin.icon name="download" size="16" />Error CSV</a>
                                        @if (in_array($run->status, ['failed', 'partial'], true) && ($run->scope['source'] ?? null) !== 'trek_reference')
                                            <form method="POST" action="{{ route('admin.geographic.imports.retry', $run) }}" data-confirm="Queue a new import for the same scope as #{{ $run->id }}? The original run history is kept." data-confirm-label="Retry import">
                                                @csrf
                                                <button class="admin-btn admin-btn-primary" type="submit"><x-admin.icon name="refresh" size="16" />Retry</button>
                                            </form>
                                        @endif
                                    </footer>
                                </x-admin.modal>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7"><x-admin.empty-state icon="database">No imports have been run.</x-admin.empty-state></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($runs->hasPages())<div class="admin-pagination">{{ $runs->links('admin.partials.pagination') }}</div>@endif
    </section>

    <div class="admin-grid admin-grid-2">
        <section class="admin-card" aria-labelledby="activity-heading">
            <div class="admin-card-heading"><h2 id="activity-heading">Recent admin activity</h2></div>
            @if ($activity->isEmpty())
                <x-admin.empty-state icon="activity">No administrator actions have been logged.</x-admin.empty-state>
            @else
                <ul class="admin-mini-list">
                    @foreach ($activity as $log)
                        <li><span><strong>{{ $log->description ?? $log->action }}</strong><small>{{ $log->admin?->name ?? 'System' }} · {{ $log->created_at?->format('M j, H:i') }}</small></span></li>
                    @endforeach
                </ul>
            @endif
        </section>
        <section class="admin-card" aria-labelledby="commands-heading">
            <div class="admin-card-heading"><h2 id="commands-heading">Command-line imports</h2></div>
            <p class="admin-card-sub">Large imports run from the server terminal, never from the browser.</p>
            <ul class="admin-mini-list">
                @foreach ($commands as $command)
                    <li><span><code>php artisan {{ $command['name'] }}</code><small>{{ $command['purpose'] }}</small></span></li>
                @endforeach
            </ul>
        </section>
    </div>
@endsection
