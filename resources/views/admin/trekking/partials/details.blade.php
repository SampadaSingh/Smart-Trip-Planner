<div class="admin-modal-body">
    <div class="admin-detail-head">
        <span class="admin-tile admin-tone-coral"><x-admin.icon name="mountain" size="20" /></span>
        <div>
            <strong>{{ $trek->name }}</strong>
            <span>{{ $trek->start_name ?? 'Start not recorded' }} → {{ $trek->end_name ?? 'End not recorded' }}</span>
        </div>
        <x-admin.badge :tone="$trek->is_active ? 'green' : 'neutral'">{{ $trek->is_active ? 'Published' : 'Draft' }}</x-admin.badge>
    </div>
    <dl class="admin-details admin-details-4">
        <div><dt>Type</dt><dd>{{ ucfirst($trek->route_type ?? 'trek') }}</dd></div>
        <div><dt>Difficulty</dt><dd>{{ $trek->difficulty ? ucfirst($trek->difficulty) : 'Not recorded' }}</dd></div>
        <div><dt>Region</dt><dd>{{ $trek->region ?? $trek->destination?->name ?? 'Not recorded' }}</dd></div>
        <div><dt>Duration</dt><dd>{{ $trek->typical_days ?? $trek->dayCount() }} days</dd></div>
        <div><dt>Distance</dt><dd>{{ $trek->total_distance_km ? number_format($trek->total_distance_km, 1).' km' : 'Not recorded' }}</dd></div>
        <div><dt>Max altitude</dt><dd>{{ $trek->max_altitude_m ? number_format($trek->max_altitude_m).' m' : 'Not recorded' }}</dd></div>
        <div><dt>Source</dt><dd>@if ($trek->source_url)<a class="admin-link" href="{{ $trek->source_url }}" rel="noopener noreferrer" target="_blank">{{ $trek->source_name ?? 'Source link' }}</a>@else{{ $trek->source_name ?? 'Not recorded' }}@endif</dd></div>
        <div><dt>Last verified</dt><dd>{{ $trek->last_verified_at?->format('M j, Y') ?? 'Not verified' }}</dd></div>
    </dl>

    <h3 class="admin-subheading">Stages <span class="admin-count">{{ $stages->count() }}</span></h3>
    <p class="admin-field-hint">Stages and trail lines come from the trek import (<code>php artisan catalog:import-treks</code>). Stages without stored geometry show no line on the map.</p>
    <div class="admin-table-wrap">
        <table class="admin-table admin-table-compact">
            <thead><tr><th scope="col">Day</th><th scope="col">From → to</th><th scope="col" class="num">Distance</th><th scope="col" class="num">Time</th><th scope="col">Trail</th></tr></thead>
            <tbody>
                @forelse ($stages as $stage)
                    <tr>
                        <td>Day {{ $stage->day_number }}</td>
                        <td>{{ $stage->from_name ?? '—' }} → {{ $stage->to_name ?? '—' }}<small>{{ ucfirst($stage->travel_mode ?? 'walk') }}@if ($stage->max_altitude_m) · max {{ number_format($stage->max_altitude_m) }} m @endif</small></td>
                        <td class="num">{{ $stage->distance_km !== null ? number_format((float) $stage->distance_km, 1).' km' : '—' }}</td>
                        <td class="num">{{ $stage->walking_duration_minutes ? intdiv($stage->walking_duration_minutes, 60).'h '.($stage->walking_duration_minutes % 60).'m' : '—' }}</td>
                        <td><x-admin.badge :tone="$stage->has_geometry ? 'green' : 'yellow'">{{ $stage->has_geometry ? 'Trail stored' : 'No trail line' }}</x-admin.badge></td>
                    </tr>
                @empty
                    <tr><td colspan="5"><x-admin.empty-state icon="route">This package has no stages yet.</x-admin.empty-state></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
<x-admin.modal-footer :in-modal="$inModal" :back-url="$backUrl">
    @if ($trek->is_active)
        <a class="admin-btn admin-btn-secondary" href="{{ route('treks.show', $trek) }}" target="_blank" rel="noopener">View trail map<x-admin.icon name="external" size="14" /></a>
    @endif
    <a class="admin-btn admin-btn-primary" href="{{ route('admin.trekking-packages.edit', $trek) }}" data-modal-url="{{ route('admin.trekking-packages.edit', $trek) }}" data-modal-size="lg"><x-admin.icon name="pencil" size="16" />Edit</a>
</x-admin.modal-footer>
