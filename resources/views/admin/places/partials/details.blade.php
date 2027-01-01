@php($label = fn ($value) => $value === null || $value === '' ? 'Not recorded' : ucfirst(str_replace('_', ' ', $value)))
<div class="admin-modal-body">
    <div class="admin-detail-head">
        <span class="admin-tile admin-tone-yellow"><x-admin.icon name="landmark" size="20" /></span>
        <div>
            <strong>{{ $place->name }}</strong>
            <span>{{ $place->category?->name ?? 'Uncategorized' }} · {{ $place->destination?->name ?? 'No destination' }}</span>
        </div>
        <x-admin.badge :tone="$place->verification_status === 'verified' ? 'green' : ($place->verification_status === 'needs_review' ? 'yellow' : 'neutral')">{{ $label($place->verification_status ?? 'unverified') }}</x-admin.badge>
    </div>
    <dl class="admin-details">
        <div><dt>Readiness</dt><dd>{{ $label($place->readiness_status ?? 'draft') }}</dd></div>
        <div><dt>Visibility</dt><dd>{{ $place->is_active ? 'Active' : 'Inactive' }}@if ($place->is_stale) · stale @endif</dd></div>
        <div><dt>Coordinates</dt><dd>@if ($place->latitude !== null){{ number_format((float) $place->latitude, 5) }}, {{ number_format((float) $place->longitude, 5) }}@else Not recorded @endif</dd></div>
        <div><dt>Coordinate origin</dt><dd>{{ $label($place->coordinate_source) }}</dd></div>
        <div><dt>Visit duration</dt><dd>{{ $place->estimated_visit_minutes ? \App\Support\Duration::text($place->estimated_visit_minutes, false) : 'Unknown' }}</dd></div>
        <div><dt>Nepali entrance fee</dt><dd>{{ $place->nepali_entrance_fee !== null ? trim(($place->fee_currency ?? '').' '.$place->nepali_entrance_fee) : 'Not recorded' }}</dd></div>
        <div><dt>Entrance fee</dt><dd>{{ $place->entrance_fee !== null ? trim(($place->fee_currency ?? '').' '.$place->entrance_fee) : 'Unknown' }}</dd></div>
        <div><dt>Data source</dt><dd>{{ $place->source_name ?? $place->source_provider ?? $place->data_source ?? 'Unrecorded' }}</dd></div>
        <div><dt>OSM identity</dt><dd>{{ $place->osm_id ? $place->osm_type.'/'.$place->osm_id : 'None' }}</dd></div>
        <div><dt>License</dt><dd>{{ $place->source_license ?? 'Unrecorded' }}</dd></div>
        <div><dt>Quality score</dt><dd>{{ $place->quality_score !== null ? (int) $place->quality_score.'/100' : 'Not scored' }}</dd></div>
    </dl>
    @if ($place->short_description)
        <h3 class="admin-subheading">Summary</h3>
        <p class="admin-prose">{{ $place->short_description }}</p>
    @endif
    <h3 class="admin-subheading">Planning readiness</h3>
    @if ($readiness['ready'])
        <p class="admin-note admin-note-good"><x-admin.icon name="check" size="14" /><span>All planning evidence checks pass.</span></p>
    @else
        <ul class="admin-checklist">
            @foreach (array_slice($readiness['missing'], 0, 6) as $missing)<li><x-admin.icon name="alert" size="14" />{{ is_array($missing) ? $missing['message'] : $missing }}</li>@endforeach
            @if (count($readiness['missing']) > 6)<li>{{ count($readiness['missing']) - 6 }} more checks in the full editor.</li>@endif
        </ul>
    @endif
</div>
<x-admin.modal-footer :in-modal="$inModal" :back-url="$backUrl">
    <a class="admin-btn admin-btn-secondary" href="{{ route('admin.geographic.attractions.edit', $place) }}">Full planning editor</a>
    <a class="admin-btn admin-btn-primary" href="{{ route('admin.places.edit', $place) }}" data-modal-url="{{ route('admin.places.edit', $place) }}" data-modal-size="lg"><x-admin.icon name="pencil" size="16" />Edit</a>
</x-admin.modal-footer>
