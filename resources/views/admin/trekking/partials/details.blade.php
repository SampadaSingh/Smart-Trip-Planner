@php
    $reference = $trek->source_type === 'web_reference';
    $statusTone = $trek->is_active ? 'green' : 'neutral';
@endphp
<div class="admin-modal-body">
    <div class="admin-detail-head">
        <span class="admin-tile admin-tone-coral"><x-admin.icon name="mountain" size="20" /></span>
        <div>
            <strong>{{ $trek->name }}</strong>
            <span>{{ $trek->start_name ?? 'Start not recorded' }} → {{ $trek->end_name ?? 'End not recorded' }}</span>
        </div>
        <x-admin.badge :tone="$statusTone">{{ $trek->is_active ? 'Published' : 'Draft' }}</x-admin.badge>
        <x-admin.badge :tone="$trek->isVerified() ? 'green' : 'yellow'">{{ $trek->isVerified() ? 'Verified' : 'Unverified' }}</x-admin.badge>
    </div>

    @if ($reference)
        <p class="admin-note" data-reference-notice><x-admin.icon name="info" size="14" /><span>Imported reference from {{ $trek->source_name ?? 'a published itinerary' }}. Travellers see it only after you verify and publish it; verified lodging, meals and price also supplement {{ $trek->linkedRoute ? 'the curated route “'.$trek->linkedRoute->name.'”' : 'a linked curated route' }}.</span></p>
        @if ($trek->import_status === 'source_changed')
            <p class="admin-alert admin-alert-error" role="alert">The source page changed after this package was verified. Day-wise stages were kept as verified; compare with the source, then return it to review to accept the new import.</p>
        @endif
    @endif
    @error('verify')<p class="admin-alert admin-alert-error" role="alert">{{ $message }}</p>@enderror
    @error('publish')<p class="admin-alert admin-alert-error" role="alert">{{ $message }}</p>@enderror

    <dl class="admin-details admin-details-4">
        <div><dt>Type</dt><dd>{{ ucfirst($trek->route_type ?? 'trek') }}</dd></div>
        <div><dt>Difficulty</dt><dd>{{ $trek->difficulty ? ucfirst($trek->difficulty) : 'Not recorded' }}</dd></div>
        <div><dt>Region</dt><dd>{{ $trek->region ?? $trek->destination?->name ?? 'Not recorded' }}</dd></div>
        <div><dt>Duration</dt><dd>{{ $trek->typical_days ?? $trek->dayCount() }} days</dd></div>
        <div><dt>Distance</dt><dd>{{ $trek->total_distance_km ? number_format($trek->total_distance_km, 1).' km' : 'Not recorded' }}</dd></div>
        <div><dt>Max altitude</dt><dd>{{ $trek->max_altitude_m ? number_format($trek->max_altitude_m).' m' : 'Not recorded' }}</dd></div>
        <div><dt>Source</dt><dd>@if ($trek->source_url)<a class="admin-link" href="{{ $trek->source_url }}" rel="noopener noreferrer nofollow" target="_blank">{{ $trek->source_name ?? 'Source link' }}</a>@else{{ $trek->source_name ?? 'Not recorded' }}@endif</dd></div>
        <div><dt>Last verified</dt><dd>{{ $trek->last_verified_at?->format('M j, Y') ?? 'Not verified' }}@if ($trek->verifiedBy)<small>by {{ $trek->verifiedBy->name }}</small>@endif</dd></div>
        @if ($reference)
            <div><dt>Published price</dt><dd>{{ $trek->published_price !== null ? $trek->price_currency.' '.number_format((float) $trek->published_price, 2) : 'Not recorded' }}@if ($trek->price_basis)<small>{{ $trek->price_basis }}</small>@endif</dd></div>
            <div><dt>Accommodation</dt><dd>{{ $trek->accommodation_summary ?? 'Not recorded' }}</dd></div>
            <div><dt>Meals</dt><dd>{{ $trek->meals_summary ?? 'Not recorded' }}</dd></div>
            <div><dt>Transport</dt><dd>{{ $trek->transport_summary ?? 'Not recorded' }}</dd></div>
            <div><dt>Import</dt><dd>{{ ucfirst(str_replace('_', ' ', $trek->import_status ?? 'not imported')) }}@if ($trek->imported_at)<small>{{ $trek->imported_at->format('M j, Y H:i') }}</small>@endif</dd></div>
            <div><dt>Package id</dt><dd>{{ $trek->external_id ?? '—' }}</dd></div>
            <div><dt>Supplements</dt><dd>{{ $trek->linkedRoute?->name ?? 'No curated route linked' }}</dd></div>
            <div><dt>Kept on re-import</dt><dd>{{ $trek->verified_fields ? count($trek->verified_fields).' confirmed fields' : 'None yet' }}</dd></div>
        @endif
    </dl>

    <h3 class="admin-subheading">Missing or incomplete <span class="admin-count">{{ count($missing) }}</span></h3>
    @if ($missing)
        <ul class="admin-checklist" data-missing-fields>
            @foreach ($missing as $field => $label)<li><x-admin.icon name="alert" size="14" />{{ $label }}</li>@endforeach
        </ul>
        @if ($blockers)<p class="admin-field-hint">Before publishing: {{ implode('; ', $blockers) }}.</p>@endif
    @else
        <p class="admin-card-sub">All reviewed fields are present.</p>
    @endif

    @if ($reference && ($trek->inclusions || $trek->exclusions))
        <div class="admin-form-grid">
            <div><h3 class="admin-subheading">Included</h3><ul class="admin-list">@forelse ($trek->inclusions ?? [] as $item)<li>{{ $item }}</li>@empty<li class="admin-muted">Not recorded</li>@endforelse</ul></div>
            <div><h3 class="admin-subheading">Not included</h3><ul class="admin-list">@forelse ($trek->exclusions ?? [] as $item)<li>{{ $item }}</li>@empty<li class="admin-muted">Not recorded</li>@endforelse</ul></div>
        </div>
    @endif

    <h3 class="admin-subheading">Day-wise stages <span class="admin-count">{{ $stages->count() }}</span></h3>
    <p class="admin-field-hint">{{ $reference ? 'Stages come from catalog:import-trek-references; stops are placed from curated trek stops, destinations and attractions with the same name.' : 'Stages and trail lines come from the trek import (php artisan catalog:import-treks). Stages without stored geometry show no line on the map.' }}</p>
    <div class="admin-table-wrap">
        <table class="admin-table admin-table-compact">
            <thead><tr><th scope="col">Day</th><th scope="col">From → to</th><th scope="col" class="num">Distance</th><th scope="col" class="num">Time</th>@if ($reference)<th scope="col">Lodging · meals</th>@endif<th scope="col">Map</th></tr></thead>
            <tbody>
                @forelse ($stages as $stage)
                    @php($placed = $stage->from_latitude !== null && $stage->to_latitude !== null)
                    <tr>
                        <td>Day {{ $stage->day_number }}</td>
                        <td>@if ($stage->title)<strong>{{ $stage->title }}</strong><br>@endif{{ $stage->from_name ?? '—' }} → {{ $stage->to_name ?? '—' }}<small>{{ $stage->activity ?? ucfirst($stage->travel_mode ?? 'walk') }}@if ($stage->max_altitude_m) · max {{ number_format($stage->max_altitude_m) }} m @endif @if ($stage->overnight_altitude_m) · sleeps {{ number_format($stage->overnight_altitude_m) }} m @endif</small>
                            @if ($stage->description)<small class="admin-muted">{{ \Illuminate\Support\Str::limit($stage->description, 160) }}</small>@endif</td>
                        <td class="num">{{ $stage->distance_km !== null ? number_format((float) $stage->distance_km, 1).' km' : '—' }}</td>
                        <td class="num">{{ $stage->walking_duration_minutes ? intdiv($stage->walking_duration_minutes, 60).'h '.($stage->walking_duration_minutes % 60).'m' : '—' }}</td>
                        @if ($reference)<td>{{ $stage->accommodation ?? '—' }}<small>{{ $stage->meals ?? 'Meals not recorded' }}</small></td>@endif
                        <td>@if (! $placed)<x-admin.badge tone="red">Stop not placed</x-admin.badge> @endif<x-admin.badge :tone="$stage->has_geometry ? 'green' : 'yellow'">{{ $stage->has_geometry ? 'Trail stored' : 'No trail line' }}</x-admin.badge></td>
                    </tr>
                @empty
                    <tr><td colspan="{{ $reference ? 6 : 5 }}"><x-admin.empty-state icon="route">This package has no stages yet.</x-admin.empty-state></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
<x-admin.modal-footer :in-modal="$inModal" :back-url="$backUrl">
    @if ($trek->is_active)
        <a class="admin-btn admin-btn-secondary" href="{{ route('treks.show', $trek) }}" target="_blank" rel="noopener">View trail map<x-admin.icon name="external" size="14" /></a>
    @endif
    @if ($reference || $trek->isVerified())
        <form method="POST" action="{{ route('admin.trekking-packages.verify', $trek) }}" data-confirm="{{ $trek->isVerified() ? 'Return '.$trek->name.' to review? Imported packages are unpublished until verified again.' : 'Verify '.$trek->name.'? Its current package values will be kept on future imports.' }}" data-confirm-label="{{ $trek->isVerified() ? 'Return to review' : 'Verify package' }}">
            @csrf
            <input type="hidden" name="decision" value="{{ $trek->isVerified() ? 'unverify' : 'verify' }}">
            <button class="admin-btn admin-btn-secondary" type="submit"><x-admin.icon name="{{ $trek->isVerified() ? 'refresh' : 'check' }}" size="16" />{{ $trek->isVerified() ? 'Return to review' : 'Verify' }}</button>
        </form>
    @endif
    <form method="POST" action="{{ route('admin.trekking-packages.publish', $trek) }}" data-confirm="{{ $trek->is_active ? 'Unpublish '.$trek->name.'? It disappears from the trek pages and recommendations.' : 'Publish '.$trek->name.' on the trek pages?' }}" data-confirm-label="{{ $trek->is_active ? 'Unpublish' : 'Publish' }}">
        @csrf
        <input type="hidden" name="published" value="{{ $trek->is_active ? 0 : 1 }}">
        <button class="admin-btn admin-btn-secondary" type="submit" @disabled(! $trek->is_active && $blockers)>{{ $trek->is_active ? 'Unpublish' : 'Publish' }}</button>
    </form>
    <a class="admin-btn admin-btn-primary" href="{{ route('admin.trekking-packages.edit', $trek) }}" data-modal-url="{{ route('admin.trekking-packages.edit', $trek) }}" data-modal-size="lg"><x-admin.icon name="pencil" size="16" />Edit</a>
</x-admin.modal-footer>
