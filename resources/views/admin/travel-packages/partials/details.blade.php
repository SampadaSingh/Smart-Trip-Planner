@php
    $text = fn ($value) => filled($value) ? $value : 'Not stated by the source';
    $categories = collect($package->source_categories ?? [])->map(fn ($category) => ucfirst(str_replace('-', ' ', $category)))->implode(', ');
    $unresolved = $package->days->filter(fn ($day) => $day->unresolved_stops);
@endphp
<div class="admin-modal-body">
    <div class="admin-detail-head">
        <span class="admin-tile admin-tone-coral"><x-admin.icon name="mountain" size="20" /></span>
        <div>
            <strong>{{ $package->name }}</strong>
            <span>{{ $package->typeLabel() }} · {{ $package->region ?? 'Region not stated' }}</span>
        </div>
        <x-admin.badge :tone="$package->is_published ? 'green' : 'neutral'">{{ $package->is_published ? 'Published' : 'Not published' }}</x-admin.badge>
        <x-admin.badge :tone="$package->isReviewed() ? 'green' : 'yellow'">{{ $package->isReviewed() ? 'Reviewed' : 'Needs review' }}</x-admin.badge>
    </div>

    <p class="admin-note" data-source-attribution><x-admin.icon name="info" size="14" /><span>{{ $package->attribution }} <a class="admin-link" href="{{ $package->source_url }}" target="_blank" rel="noopener noreferrer nofollow">Open the source page<x-admin.icon name="external" size="12" /></a></span></p>
    @if ($package->import_status === 'source_changed')
        <p class="admin-alert admin-alert-warn" role="status">The source page changed after this package was reviewed. The reviewed version is unchanged; return it to review and run the import again to take the new content.</p>
    @elseif ($package->import_status === 'source_removed')
        <p class="admin-alert admin-alert-warn" role="status">The source no longer lists this package.</p>
    @endif
    @error('review')<p class="admin-alert admin-alert-error" role="alert">{{ $message }}</p>@enderror
    @error('publish')<p class="admin-alert admin-alert-error" role="alert">{{ $message }}</p>@enderror

    @if ($package->description)<p class="admin-card-sub">{{ $package->description }}</p>@endif
    <dl class="admin-details admin-details-4 package-review-facts">
        <div><dt>Listed under</dt><dd>{{ $categories ?: 'Not recorded' }}@if ($package->source_label)<small>Source label: {{ $package->source_label }}</small>@endif</dd></div>
        <div><dt>Duration</dt><dd>{{ $package->duration_days ? $package->duration_days.' '.\Illuminate\Support\Str::plural('day', $package->duration_days) : $text(null) }}@if ($package->duration_nights)<small>{{ $package->duration_nights }} {{ \Illuminate\Support\Str::plural('night', $package->duration_nights) }}</small>@endif</dd></div>
        <div><dt>Difficulty</dt><dd>{{ $text($package->difficultyText()) }}</dd></div>
        <div><dt>Max altitude</dt><dd>{{ $package->max_altitude_m ? number_format($package->max_altitude_m).' m' : $text(null) }}</dd></div>
        <div><dt>Start → end</dt><dd>{{ $package->start_name ? $package->start_name.' → '.$package->end_name : $text(null) }}</dd></div>
        <div><dt>Price</dt><dd>{{ $text($package->priceText()) }}<small>{{ $package->price_basis }}@if ($package->price_valid_until) · offer until {{ $package->price_valid_until->format('M j, Y') }}@endif</small></dd></div>
        <div><dt>Best season</dt><dd>{{ $text($package->best_season) }}</dd></div>
        <div><dt>Group size</dt><dd>{{ $text($package->group_size) }}</dd></div>
        <div><dt>Accommodation</dt><dd>{{ $text($package->accommodation_summary) }}</dd></div>
        <div><dt>Meals</dt><dd>{{ $text($package->meals_summary) }}</dd></div>
        <div><dt>Transport</dt><dd>{{ $text($package->transport_summary) }}</dd></div>
        <div><dt>Permits</dt><dd>{{ $text($package->permit_notes) }}</dd></div>
        <div><dt>Import</dt><dd>{{ \App\Models\TravelPackage::IMPORT_STATUSES[$package->import_status] ?? $package->import_status }}@if ($package->imported_at)<small>{{ $package->imported_at->format('M j, Y H:i') }}</small>@endif</dd></div>
        <div><dt>Source id</dt><dd>{{ $package->external_id }}@if ($package->trip_code)<small>{{ $package->trip_code }}</small>@endif</dd></div>
        <div><dt>Supplements</dt><dd>{{ $package->linkedRoute?->name ?? 'No curated route linked' }}</dd></div>
        <div><dt>Reviewed</dt><dd>{{ $package->reviewed_at?->format('M j, Y') ?? 'Not yet' }}@if ($package->reviewedBy)<small>by {{ $package->reviewedBy->name }}</small>@endif @if ($package->locked_fields)<small>{{ count($package->locked_fields) }} corrected {{ \Illuminate\Support\Str::plural('field', count($package->locked_fields)) }} kept on import</small>@endif</dd></div>
    </dl>

    @php
        $localPrice = $package->localPrice;
        $estimate = $localPrice ? null : \App\Services\TravelPackages\LocalPrice::for($package);
    @endphp
    <h3 class="admin-subheading">Local (Nepali) price per person</h3>
    <p class="admin-field-hint">@if ($localPrice)An entered price is shown to Nepali travellers. Clear the lowest price to remove it.@elseif ($estimate)Nepali travellers see an estimate of {{ \App\Services\TravelPackages\LocalPrice::text($estimate) }}. Enter a confirmed rate to replace it.@else Nepali travellers see “not available” until you enter a rate.@endif</p>
    @foreach (['min_npr', 'max_npr', 'source_name', 'source_url', 'checked_on'] as $field)@error($field)<p class="admin-alert admin-alert-error" role="alert">{{ $message }}</p>@enderror @endforeach
    <form method="POST" action="{{ route('admin.travel-packages.local-price', $package) }}" class="admin-form" data-local-price>
        @csrf
        @method('PUT')
        <div class="admin-form-grid admin-form-grid-3">
            <x-admin.field name="min_npr" label="Lowest (NPR)" type="number" min="1" :value="$localPrice?->min_npr" />
            <x-admin.field name="max_npr" label="Highest (NPR)" type="number" min="1" :value="$localPrice?->max_npr" />
            <x-admin.field name="checked_on" label="Checked on" type="date" :value="$localPrice?->checked_on->toDateString() ?? today()->toDateString()" />
            <x-admin.field name="source_name" label="Source (operator or person)" maxlength="180" :value="$localPrice?->source_name" />
            <x-admin.field name="source_url" label="Source link (optional)" type="url" maxlength="500" :value="$localPrice?->source_url" />
        </div>
        <button class="admin-btn admin-btn-secondary" type="submit">Save local price</button>
    </form>

    <h3 class="admin-subheading">Missing from the source <span class="admin-count">{{ count($missing) }}</span></h3>
    @if ($missing)
        <ul class="admin-checklist" data-missing-fields>@foreach ($missing as $label)<li><x-admin.icon name="alert" size="14" />{{ $label }}</li>@endforeach</ul>
    @else
        <p class="admin-card-sub">Every package field is stated.</p>
    @endif
    @foreach ($package->import_warnings ?? [] as $warning)<p class="admin-field-hint">{{ $warning }}</p>@endforeach
    @if ($unresolved->isNotEmpty())
        <h3 class="admin-subheading">Stops not matched to a catalog place</h3>
        <ul class="admin-list" data-unresolved-stops>@foreach ($unresolved as $day)<li>Day {{ $day->day_number }}: {{ implode(', ', $day->unresolved_stops) }}</li>@endforeach</ul>
        <p class="admin-field-hint">These stops keep the published name and have no coordinates. They do not block publishing.</p>
    @endif

    <div class="admin-form-grid">
        <div><h3 class="admin-subheading">Included</h3><ul class="admin-list">@forelse ($package->inclusions ?? [] as $item)<li>{{ $item }}</li>@empty<li class="admin-muted">Not stated by the source</li>@endforelse</ul></div>
        <div><h3 class="admin-subheading">Not included</h3><ul class="admin-list">@forelse ($package->exclusions ?? [] as $item)<li>{{ $item }}</li>@empty<li class="admin-muted">Not stated by the source</li>@endforelse</ul></div>
    </div>

    <h3 class="admin-subheading">Day-by-day itinerary <span class="admin-count">{{ $package->days->count() }}</span></h3>
    @if ($package->groupedDaysNote())<p class="admin-field-hint">{{ $package->groupedDaysNote() }}</p>@endif
    <div class="admin-table-wrap">
        <table class="admin-table admin-table-compact" data-package-days>
            <thead><tr><th scope="col">Day</th><th scope="col">Itinerary</th><th scope="col">Distance · time</th><th scope="col">Altitude</th><th scope="col">Lodging · meals</th></tr></thead>
            <tbody>
                @forelse ($package->days as $day)
                    <tr>
                        <td class="admin-nowrap">Day {{ $day->day_number }}</td>
                        <td>@if ($day->title)<strong>{{ $day->title }}</strong><br>@endif{{ $day->route_text ?? 'Route not stated' }}<small>{{ $day->activity ?? 'Activity not stated' }}</small>
                            @if ($day->description)<small class="admin-muted">{{ $day->description }}</small>@endif
                            <small><a class="admin-link" href="{{ $day->source_url }}" target="_blank" rel="noopener noreferrer nofollow" aria-label="Source of day {{ $day->day_number }}">Source</a></small></td>
                        <td>{{ $day->distance_text ?? '—' }}<small>{{ $day->duration_text ?? 'Time not stated' }}</small></td>
                        <td class="admin-nowrap">{{ $day->altitude_m ? number_format($day->altitude_m).' m' : '—' }}</td>
                        <td>{{ $day->accommodation ?? '—' }}<small>{{ $day->meals ?? 'Meals not stated' }}</small></td>
                    </tr>
                @empty
                    <tr><td colspan="5"><x-admin.empty-state icon="route">This package has no itinerary.</x-admin.empty-state></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <p class="admin-field-hint">The source does not publish elevation gain or loss per day, so both are empty.</p>

    <h3 class="admin-subheading">Photos on the source site <span class="admin-count">{{ $package->images->count() }}</span></h3>
    <p class="admin-field-hint">Photos are linked, not copied. Each keeps the credit published with it.</p>
    <ul class="package-photo-list" data-package-images>
        @forelse ($package->images as $image)
            <li>
                <img src="{{ $image->thumbnail_url ?? $image->image_url }}" alt="{{ $image->alt_text ?? $image->caption ?? '' }}" loading="lazy" decoding="async" referrerpolicy="no-referrer">
                <div>
                    <span>{{ $image->caption ?? 'No caption' }}@if ($image->is_primary) <strong>(main photo)</strong>@endif</span>
                    <small>@include('packages.partials.credit', ['image' => $image, 'showSource' => true])</small>
                    <small><a href="{{ $image->image_url }}" target="_blank" rel="noopener noreferrer nofollow">Original image</a>@if ($image->day_number) · day {{ $image->day_number }}@endif · {{ $image->local_storage_permitted ? 'licence allows a local copy (none stored)' : 'local copy not permitted' }}</small>
                </div>
            </li>
        @empty
            <li class="admin-muted">No photo links were stored.</li>
        @endforelse
    </ul>
</div>
<x-admin.modal-footer :in-modal="$inModal" :back-url="$backUrl">
    @if ($package->is_published)
        <a class="admin-btn admin-btn-secondary" href="{{ route('packages.show', $package) }}" target="_blank" rel="noopener">View page<x-admin.icon name="external" size="14" /></a>
    @endif
    <form method="POST" action="{{ route('admin.travel-packages.review', $package) }}" data-confirm="{{ $package->isReviewed() ? 'Return '.$package->name.' to review? It is unpublished until reviewed again.' : 'Mark '.$package->name.' as reviewed?' }}" data-confirm-label="{{ $package->isReviewed() ? 'Return to review' : 'Mark as reviewed' }}">
        @csrf
        <input type="hidden" name="decision" value="{{ $package->isReviewed() ? 'pending' : 'reviewed' }}">
        <button class="admin-btn admin-btn-secondary" type="submit"><x-admin.icon name="{{ $package->isReviewed() ? 'refresh' : 'check' }}" size="16" />{{ $package->isReviewed() ? 'Return to review' : 'Mark as reviewed' }}</button>
    </form>
    <form method="POST" action="{{ route('admin.travel-packages.publish', $package) }}" data-confirm="{{ $package->is_published ? 'Unpublish '.$package->name.'?' : 'Publish '.$package->name.' for travellers?' }}" data-confirm-label="{{ $package->is_published ? 'Unpublish' : 'Publish' }}">
        @csrf
        <input type="hidden" name="published" value="{{ $package->is_published ? 0 : 1 }}">
        <button class="admin-btn admin-btn-secondary" type="submit" @disabled(! $package->is_published && $blockers) @if (! $package->is_published && $blockers) title="{{ implode('; ', $blockers) }}" @endif>{{ $package->is_published ? 'Unpublish' : 'Publish' }}</button>
    </form>
    <a class="admin-btn admin-btn-primary" href="{{ route('admin.travel-packages.edit', $package) }}" data-modal-url="{{ route('admin.travel-packages.edit', $package) }}" data-modal-size="lg"><x-admin.icon name="pencil" size="16" />Edit</a>
</x-admin.modal-footer>
