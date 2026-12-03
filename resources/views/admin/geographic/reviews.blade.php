@extends('layouts.admin')
@section('title', 'Geographic review & stale queue')
@section('content')
<header class="workspace-welcome">
    <div>
        <p class="eyebrow">Geographic governance</p>
        <h1>Pending review &amp; stale records</h1>
        <p>Protect human-reviewed values from lower-confidence external overwrites, inspect boundary warnings, and review stale entries.</p>
    </div>
    <a class="button button-outline" href="{{ route('admin.geographic.index') }}">← Geographic data</a>
</header>

@if(session('status'))<p class="notice notice-success mt-4" role="status">{{ session('status') }}</p>@endif
@if($errors->any())<div class="notice notice-error mt-4" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

<section class="dashboard-section mt-6">
    <form method="GET" class="geographic-search mb-4">
        <div class="form-field">
            <label for="review-status-filter">Task status</label>
            <select id="review-status-filter" name="status">
                @foreach(['pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected', 'dismissed' => 'Dismissed', 'all' => 'All'] as $value => $label)
                    <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <button class="button button-outline" type="submit">Filter queue</button>
    </form>

    <h2>Review tasks ({{ $tasks->total() }})</h2>
    <div class="geographic-table-wrap">
        <table class="geographic-table">
            <thead><tr><th>Task</th><th>Record</th><th>Field / Type</th><th>Current vs Proposed</th><th>Provider / Confidence</th><th>Actions</th></tr></thead>
            <tbody>
                @forelse($tasks as $task)
                    @php
                        $entity = $task->entity_type === 'attraction'
                            ? $attractionsById->get($task->entity_id)
                            : $destinationsById->get($task->entity_id);
                    @endphp
                    <tr>
                        <td>#{{ $task->id }}<br><small>{{ $task->status }}</small></td>
                        <td>
                            @if($entity && $task->entity_type === 'attraction')
                                <a class="text-link" href="{{ route('admin.geographic.attractions.edit', $entity) }}">{{ $entity->name }}</a>
                            @elseif($entity)
                                {{ $entity->name }} (Destination)
                            @else
                                {{ ucfirst($task->entity_type) }} #{{ $task->entity_id }}
                            @endif
                        </td>
                        <td><strong>{{ $task->task_type }}</strong><br><small>{{ $task->field_name ?? 'general' }}</small><br><span class="field-hint">{{ $task->reason }}</span></td>
                        <td>
                            <strong>Current:</strong> {{ is_scalar($task->current_value) ? $task->current_value : json_encode($task->current_value) }}<br>
                            <strong>Proposed:</strong> {{ is_scalar($task->proposed_value) ? $task->proposed_value : json_encode($task->proposed_value) }}
                        </td>
                        <td>{{ $task->proposed_provider ?? 'external' }}<br>Confidence: {{ $task->proposed_confidence ?? '—' }}</td>
                        <td>
                            @if($task->status === 'pending')
                                <div class="flex flex-col gap-2">
                                    <form method="POST" action="{{ route('admin.geographic.reviews.resolve', $task) }}">
                                        @csrf
                                        <input type="hidden" name="resolution" value="approve_proposed">
                                        <button class="button button-primary button-small" type="submit">Approve proposed</button>
                                    </form>
                                    <form method="POST" action="{{ route('admin.geographic.reviews.resolve', $task) }}">
                                        @csrf
                                        <input type="hidden" name="resolution" value="keep_current">
                                        <button class="button button-outline button-small" type="submit">Keep current</button>
                                    </form>
                                    <form method="POST" action="{{ route('admin.geographic.reviews.resolve', $task) }}">
                                        @csrf
                                        <input type="hidden" name="resolution" value="dismiss">
                                        <button class="text-link" type="submit">Dismiss</button>
                                    </form>
                                </div>
                            @else
                                Resolved by {{ $task->resolvedBy?->name ?? 'System' }}<br>{{ $task->resolved_at?->format('Y-m-d H:i') }}
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6">No review tasks match the selected filter.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $tasks->links() }}
</section>

<section class="dashboard-section">
    <h2>Stale attractions ({{ $staleAttractions->count() }})</h2>
    <p class="field-hint mb-3">Records missing from newer snapshots are marked stale rather than deleted so trip links and curated reviews stay safe.</p>
    <div class="geographic-table-wrap">
        <table class="geographic-table">
            <thead><tr><th>Attraction</th><th>Destination / Category</th><th>Stale reason</th><th>Detected</th><th>Actions</th></tr></thead>
            <tbody>
                @forelse($staleAttractions as $stale)
                    <tr>
                        <td><a class="text-link" href="{{ route('admin.geographic.attractions.edit', $stale) }}">{{ $stale->name }}</a></td>
                        <td>{{ $stale->destination?->name }} / {{ $stale->category?->name ?? 'Uncategorized' }}</td>
                        <td>{{ $stale->stale_reason ?? 'Absent from latest external snapshot' }}</td>
                        <td>{{ $stale->stale_detected_at?->format('Y-m-d H:i') ?? '—' }}</td>
                        <td>
                            <div class="flex flex-wrap gap-2">
                                <form method="POST" action="{{ route('admin.geographic.attractions.status', $stale) }}">
                                    @csrf
                                    <input type="hidden" name="readiness_status" value="verified">
                                    <button class="button button-outline button-small" type="submit">Confirm active &amp; verify</button>
                                </form>
                                <form method="POST" action="{{ route('admin.geographic.attractions.status', $stale) }}">
                                    @csrf
                                    <input type="hidden" name="readiness_status" value="archived">
                                    <button class="text-link" type="submit">Archive</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5">No stale attractions awaiting review.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
@endsection
