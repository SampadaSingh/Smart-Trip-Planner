@extends('layouts.admin')
@section('title', 'Compare duplicate candidate #'.$candidate->id)
@section('content')
<header class="workspace-welcome">
    <div>
        <p class="eyebrow">Duplicate resolution · {{ ucfirst($candidate->left_type) }}</p>
        <h1>Side-by-side comparison (#{{ $candidate->id }})</h1>
        <p>Confidence: <strong>{{ $candidate->confidence_level }}</strong> ({{ $candidate->match_score }}%) · Distance: {{ $candidate->distance_meters !== null ? number_format((float) $candidate->distance_meters, 0).' m' : 'Unknown' }}</p>
    </div>
    <a class="button button-outline" href="{{ route('admin.geographic.duplicates.index') }}">← Duplicate candidates</a>
</header>

@if($errors->any())<div class="notice notice-error mt-4" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

@if(!empty($candidate->blocking_reasons))
    <div class="notice notice-error mt-4">
        <strong>Automatic merge is blocked:</strong> {{ implode(', ', $candidate->blocking_reasons) }}. Carefully confirm whether these are truly the same physical place before merging manually.
    </div>
@endif

@php
    $isAttraction = $candidate->left_type === 'attraction';
    $fields = $isAttraction
        ? ['id', 'name', 'canonical_name', 'local_name', 'slug', 'latitude', 'longitude', 'osm_type', 'osm_id', 'wikidata_id', 'geonames_id', 'website', 'quality_score', 'readiness_status', 'verification_status', 'description', 'opening_hours', 'entrance_fee']
        : ['id', 'name', 'canonical_name', 'slug', 'destination_type', 'country_code', 'province', 'district', 'latitude', 'longitude', 'osm_type', 'osm_id', 'wikidata_id', 'geonames_id', 'official_website', 'quality_score', 'status'];
@endphp

<section class="dashboard-section mt-6">
    <div class="geographic-table-wrap">
        <table class="geographic-table">
            <thead><tr><th>Field</th><th>Left (#{{ $left->id }} {{ $left->name }})</th><th>Right (#{{ $right->id }} {{ $right->name }})</th></tr></thead>
            <tbody>
                @foreach($fields as $field)
                    <tr>
                        <td>{{ str_replace('_', ' ', ucfirst($field)) }}</td>
                        <td>{{ is_scalar($left->$field) ? $left->$field : json_encode($left->$field) }}</td>
                        <td>{{ is_scalar($right->$field) ? $right->$field : json_encode($right->$field) }}</td>
                    </tr>
                @endforeach
                @if($isAttraction)
                    <tr><td>Destination</td><td>{{ $left->destination?->name }}</td><td>{{ $right->destination?->name }}</td></tr>
                    <tr><td>Category</td><td>{{ $left->category?->name ?? 'Uncategorized' }}</td><td>{{ $right->category?->name ?? 'Uncategorized' }}</td></tr>
                    <tr><td>Aliases</td><td>{{ $left->aliases->pluck('alias')->implode(', ') ?: 'None' }}</td><td>{{ $right->aliases->pluck('alias')->implode(', ') ?: 'None' }}</td></tr>
                    <tr><td>Media count</td><td>{{ $left->media->count() }}</td><td>{{ $right->media->count() }}</td></tr>
                @endif
            </tbody>
        </table>
    </div>
</section>

@if($candidate->status === 'pending')
<section class="dashboard-section grid gap-6 md:grid-cols-2">
    <div class="profile-form-section">
        <h2>Merge into one canonical record</h2>
        <p class="field-hint mb-3">Preserves saved places, trip preferences, itinerary stops, aliases, media, and provenance while archiving the secondary record.</p>
        <form method="POST" action="{{ route('admin.geographic.duplicates.merge', $candidate) }}" class="auth-form">
            @csrf
            <div class="form-field">
                <label for="primary-record">Keep as canonical primary record</label>
                <select id="primary-record" name="primary_id" required>
                    <option value="{{ $left->id }}">#{{ $left->id }} · {{ $left->name }} (Quality {{ (int) ($left->quality_score ?? 0) }}%)</option>
                    <option value="{{ $right->id }}">#{{ $right->id }} · {{ $right->name }} (Quality {{ (int) ($right->quality_score ?? 0) }}%)</option>
                </select>
            </div>
            <div class="form-field">
                <label for="merge-reason">Audit note / reason</label>
                <input id="merge-reason" name="reason" maxlength="500" placeholder="Same physical monument; OSM node + way deduplicated">
            </div>
            <button class="button button-primary" type="submit">Merge records cleanly</button>
        </form>
    </div>

    <div class="profile-form-section">
        <h2>Keep separate (dismiss candidate)</h2>
        <p class="field-hint mb-3">Mark this pair as distinct physical places (e.g., museum vs entrance gate or viewpoint).</p>
        <form method="POST" action="{{ route('admin.geographic.duplicates.dismiss', $candidate) }}" class="auth-form">
            @csrf
            <div class="form-field">
                <label for="dismiss-reason">Reason they are distinct</label>
                <input id="dismiss-reason" name="reason" maxlength="500" placeholder="Distinct physical features / viewpoints">
            </div>
            <button class="button button-outline" type="submit">Mark as separate entities</button>
        </form>
    </div>
</section>
@endif
@endsection
