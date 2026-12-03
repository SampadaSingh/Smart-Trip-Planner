@extends('layouts.admin')
@section('title', 'Geographic data quality audit')
@section('content')
<header class="workspace-welcome">
    <div>
        <p class="eyebrow">Geographic governance · Nepal catalog</p>
        <h1>Data quality &amp; completeness audit</h1>
        <p>Non-destructive quality diagnostics across destinations, attractions, source places, and itinerary readiness.</p>
    </div>
    <div class="flex flex-wrap gap-3">
        <a class="button button-outline" href="{{ route('admin.geographic.index') }}">← Geographic data</a>
        <a class="button button-outline" href="{{ route('admin.geographic.quality.export') }}">Download JSON report</a>
        <form method="POST" action="{{ route('admin.geographic.quality.run') }}">
            @csrf
            <button class="button button-primary" type="submit">Recompute scores &amp; save audit</button>
        </form>
    </div>
</header>

@if(session('status'))<p class="notice notice-success mt-4" role="status">{{ session('status') }}</p>@endif

<section class="dashboard-section mt-6">
    <h2>Severity totals</h2>
    <div class="grid gap-4 sm:grid-cols-4 mt-4">
        @foreach(['critical' => 'Critical', 'high' => 'High', 'medium' => 'Medium', 'low' => 'Low'] as $key => $label)
            <div class="profile-form-section">
                <p class="eyebrow">{{ $label }}</p>
                <p class="text-2xl font-bold">{{ $report['severity_totals'][$key] ?? 0 }}</p>
            </div>
        @endforeach
    </div>
</section>

<section class="dashboard-section">
    <h2>Catalog totals</h2>
    <div class="geographic-table-wrap">
        <table class="geographic-table">
            <thead><tr><th>Metric</th><th>Value</th></tr></thead>
            <tbody>
                @foreach($report['totals'] as $metric => $value)
                    <tr><td>{{ str_replace('_', ' ', ucfirst($metric)) }}</td><td>{{ is_scalar($value) ? $value : json_encode($value) }}</td></tr>
                @endforeach
            </tbody>
        </table>
    </div>
</section>

<section class="dashboard-section">
    <h2>Quality issues &amp; suggested actions</h2>
    <div class="geographic-table-wrap">
        <table class="geographic-table">
            <thead><tr><th>Severity</th><th>Issue</th><th>Affected count</th><th>Suggested action</th><th>Sample records</th></tr></thead>
            <tbody>
                @forelse($report['issues'] as $issue)
                    <tr>
                        <td><strong>{{ strtoupper($issue['severity']) }}</strong></td>
                        <td>{{ $issue['title'] }}<br><small class="field-hint">{{ $issue['code'] }}</small></td>
                        <td>{{ $issue['count'] }}</td>
                        <td>{{ $issue['suggested_action'] }}</td>
                        <td>
                            @if(!empty($issue['samples']))
                                <pre class="geographic-json">{{ json_encode(array_slice($issue['samples'], 0, 5), JSON_UNESCAPED_UNICODE) }}</pre>
                            @else
                                —
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5">No quality issues detected in this snapshot.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>

<section class="dashboard-section">
    <h2>Saved audit history</h2>
    <div class="geographic-table-wrap">
        <table class="geographic-table">
            <thead><tr><th>Audit</th><th>Ran at</th><th>Duration</th><th>Destinations</th><th>Attractions</th><th>Source places</th><th>Severity totals</th></tr></thead>
            <tbody>
                @forelse($history as $audit)
                    <tr>
                        <td>#{{ $audit->id }}</td>
                        <td>{{ $audit->created_at?->format('Y-m-d H:i:s') }}</td>
                        <td>{{ $audit->duration_ms }} ms</td>
                        <td>{{ $audit->totals_json['destinations'] ?? '—' }}</td>
                        <td>{{ $audit->totals_json['attractions'] ?? '—' }}</td>
                        <td>{{ $audit->totals_json['source_places'] ?? '—' }}</td>
                        <td>{{ json_encode($audit->summary_json) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7">No audit snapshots saved yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
@endsection
