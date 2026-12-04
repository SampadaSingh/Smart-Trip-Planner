@extends('layouts.admin')
@section('title', 'Duplicate place candidates')
@section('content')
<header class="workspace-welcome">
    <div>
        <p class="eyebrow">Geographic governance</p>
        <h1>Duplicate &amp; conflicting place candidates</h1>
        <p>Inspect matching candidates with confidence scores and blocking rules before merging or dismissing.</p>
    </div>
    <div class="flex flex-wrap gap-3">
        <a class="button button-outline" href="{{ route('admin.geographic.index') }}">← Geographic data</a>
        <form method="POST" action="{{ route('admin.geographic.duplicates.scan') }}">
            @csrf
            <button class="button button-primary" type="submit">Run duplicate scan</button>
        </form>
    </div>
</header>

@if(session('status'))<p class="notice notice-success mt-4" role="status">{{ session('status') }}</p>@endif

<section class="dashboard-section mt-6">
    <form method="GET" class="geographic-search mb-4">
        <div class="form-field">
            <label for="dup-status">Candidate status</label>
            <select id="dup-status" name="status">
                @foreach(['pending' => 'Pending review', 'merged' => 'Merged', 'dismissed' => 'Separate / dismissed', 'split' => 'Split', 'all' => 'All'] as $value => $label)
                    <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <button class="button button-outline" type="submit">Filter</button>
    </form>

    <div class="geographic-table-wrap">
        <table class="geographic-table">
            <thead><tr><th>Candidate</th><th>Left vs Right</th><th>Confidence</th><th>Distance</th><th>Blockers / Reasons</th><th>Status / Action</th></tr></thead>
            <tbody>
                @forelse($candidates as $candidate)
                    @php
                        $isAttraction = $candidate->left_type === 'attraction';
                        $left = $isAttraction ? $attractions->get($candidate->left_id) : $destinations->get($candidate->left_id);
                        $right = $isAttraction ? $attractions->get($candidate->right_id) : $destinations->get($candidate->right_id);
                    @endphp
                    <tr>
                        <td>#{{ $candidate->id }}<br><small>{{ ucfirst($candidate->left_type) }}</small></td>
                        <td>
                            <strong>{{ $left?->name ?? '#'.$candidate->left_id }}</strong>
                            <span class="field-hint">vs</span>
                            <strong>{{ $right?->name ?? '#'.$candidate->right_id }}</strong>
                        </td>
                        <td>{{ $candidate->confidence_level }}<br><small>{{ $candidate->match_score }}%</small></td>
                        <td>{{ $candidate->distance_meters !== null ? number_format((float) $candidate->distance_meters, 0).' m' : '—' }}</td>
                        <td>
                            <small>{{ implode(', ', $candidate->match_signals ?? []) }}</small>
                            @if(!empty($candidate->blocking_reasons))
                                <p class="field-error">Blocked: {{ implode(', ', $candidate->blocking_reasons) }}</p>
                            @endif
                        </td>
                        <td>
                            {{ ucfirst($candidate->status) }}<br>
                            <a class="text-link" href="{{ route('admin.geographic.duplicates.show', $candidate) }}">Compare &amp; decide →</a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6">No duplicate candidates found for this filter.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $candidates->links() }}
</section>
@endsection
