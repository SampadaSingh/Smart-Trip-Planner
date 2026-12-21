@php($label = fn ($value) => $value === null || $value === '' ? 'Not recorded' : ucfirst(str_replace('_', ' ', $value)))
<div class="admin-modal-body">
    <div class="admin-detail-head">
        <span class="admin-tile admin-tone-blue"><x-admin.icon name="map-pin" size="20" /></span>
        <div>
            <strong>{{ $destination->name }}</strong>
            <span>{{ $label($destination->destination_type) }}@if ($destination->parent) in {{ $destination->parent->name }}@endif</span>
        </div>
        <x-admin.badge :tone="$destination->is_active ? 'green' : 'neutral'">{{ $destination->is_active ? 'Visible' : 'Hidden' }}</x-admin.badge>
    </div>
    <dl class="admin-details">
        <div><dt>Province</dt><dd>{{ $destination->province ?? 'Not recorded' }}</dd></div>
        <div><dt>District</dt><dd>{{ $destination->district ?? 'Not recorded' }}</dd></div>
        <div><dt>Municipality</dt><dd>{{ $destination->municipality ?? 'Not recorded' }}</dd></div>
        <div><dt>Coordinates</dt><dd>@if ($destination->latitude !== null){{ number_format((float) $destination->latitude, 5) }}, {{ number_format((float) $destination->longitude, 5) }}@else Not recorded @endif</dd></div>
        <div><dt>Lifecycle</dt><dd>{{ $label($destination->status) }}</dd></div>
        <div><dt>Readiness</dt><dd>{{ $label($destination->readiness_status) }}</dd></div>
        <div><dt>Places</dt><dd>{{ number_format($destination->attractions_count) }}</dd></div>
        <div><dt>Child destinations</dt><dd>{{ number_format($destination->children_count) }}</dd></div>
        <div><dt>Data source</dt><dd>{{ $destination->data_source ?? 'Not recorded' }}</dd></div>
        <div><dt>Quality score</dt><dd>{{ $destination->quality_score !== null ? (int) $destination->quality_score.'%' : 'Not scored' }}</dd></div>
    </dl>
    @if ($destination->description)
        <h3 class="admin-subheading">Description</h3>
        <p class="admin-prose">{{ $destination->description }}</p>
    @endif
</div>
<x-admin.modal-footer :in-modal="$inModal" :back-url="$backUrl">
    <a class="admin-btn admin-btn-primary" href="{{ route('admin.destinations.edit', $destination) }}" data-modal-url="{{ route('admin.destinations.edit', $destination) }}" data-modal-size="lg"><x-admin.icon name="pencil" size="16" />Edit</a>
</x-admin.modal-footer>
