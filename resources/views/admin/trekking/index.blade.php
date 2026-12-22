@extends('layouts.admin')

@section('title', 'Trekking Packages')

@section('content')
    <x-admin.page-header title="Trekking Packages" description="Trekking and hiking routes with their day-by-day stages. Published packages appear on the public trek pages.">
        <a class="admin-btn admin-btn-primary" href="{{ route('admin.trekking-packages.create') }}" data-modal-url="{{ route('admin.trekking-packages.create') }}" data-modal-size="lg" data-modal-title="Add trekking package"><x-admin.icon name="plus" size="16" />Add package</a>
    </x-admin.page-header>

    @include('admin.travel-packages.partials.tabs')

    @if ($pendingReview > 0)
        <p class="admin-note" data-pending-review><x-admin.icon name="info" size="14" /><span>{{ $pendingReview }} imported {{ \Illuminate\Support\Str::plural('package', $pendingReview) }} {{ $pendingReview === 1 ? 'needs' : 'need' }} review. <a class="admin-link" href="{{ route('admin.trekking-packages.index', ['source' => 'web_reference', 'review' => 'unverified']) }}">Show them</a>.</span></p>
    @endif
    <section class="admin-card admin-card-flush">
        <div class="admin-card-toolbar">
            <x-admin.search-bar :action="route('admin.trekking-packages.index')" :value="$filters['q'] ?? ''" placeholder="Search treks" label="Search trekking packages" :clear="(bool) array_filter($filters)">
                <x-admin.select name="region" label="Region" placeholder="All regions" :options="$regions->mapWithKeys(fn ($region) => [$region => $region])" :selected="$filters['region'] ?? ''" />
                <x-admin.select name="difficulty" label="Difficulty" placeholder="Any difficulty" :options="$difficulties->mapWithKeys(fn ($difficulty) => [$difficulty => ucfirst($difficulty)])" :selected="$filters['difficulty'] ?? ''" />
                <x-admin.select name="status" label="Status" placeholder="Any status" :options="['published' => 'Published', 'draft' => 'Draft']" :selected="$filters['status'] ?? ''" />
                <x-admin.select name="source" label="Source" placeholder="Any source" :options="['curated' => 'Curated route', 'web_reference' => 'Imported reference', 'manual' => 'Added by admin']" :selected="$filters['source'] ?? ''" />
                <x-admin.select name="review" label="Review" placeholder="Any review state" :options="['unverified' => 'Unverified', 'verified' => 'Verified', 'source_changed' => 'Source changed']" :selected="$filters['review'] ?? ''" />
            </x-admin.search-bar>
            <span class="admin-result-count">{{ number_format($treks->total()) }} packages</span>
        </div>
        <div class="admin-table-wrap">
            <table class="admin-table">
                <thead><tr><th scope="col">Trek</th><th scope="col">Region</th><th scope="col">Difficulty</th><th scope="col">Duration</th><th scope="col">Start → end</th><th scope="col">Source</th><th scope="col">Status</th><th scope="col" class="admin-actions-col"><span class="sr-only">Actions</span></th></tr></thead>
                <tbody>
                    @forelse ($treks as $trek)
                        <tr>
                            <td class="admin-strong">{{ $trek->name }}<small>{{ $trek->stages_count }} {{ \Illuminate\Support\Str::plural('stage', $trek->stages_count) }}</small></td>
                            <td>{{ $trek->region ?? '—' }}</td>
                            <td>@if ($trek->difficulty && $trek->difficulty !== 'unknown')<x-admin.badge :tone="['easy' => 'green', 'moderate' => 'yellow', 'hard' => 'red'][$trek->difficulty] ?? 'neutral'">{{ ucfirst($trek->difficulty) }}</x-admin.badge>@else<span class="admin-muted">Unknown</span>@endif</td>
                            <td class="admin-nowrap">{{ $trek->typical_days ?? $trek->stages_max_day_number ?? '—' }} days @if ($trek->total_distance_km)<small>{{ number_format($trek->total_distance_km, 1) }} km</small>@endif</td>
                            <td>{{ $trek->start_name ?? '—' }} → {{ $trek->end_name ?? '—' }}</td>
                            <td>{{ ['curated' => 'Curated', 'web_reference' => 'Imported', 'manual' => 'Admin'][$trek->source_type] ?? ucfirst((string) $trek->source_type) }}@if ($trek->source_type === 'web_reference')<small>{{ $trek->isVerified() ? 'Verified' : 'Unverified' }}{{ $trek->import_status === 'source_changed' ? ' · source changed' : '' }}{{ $trek->published_price !== null ? ' · '.$trek->price_currency.' '.number_format((float) $trek->published_price, 0) : '' }}</small>@endif</td>
                            <td><x-admin.badge :tone="$trek->is_active ? 'green' : 'neutral'">{{ $trek->is_active ? 'Published' : 'Draft' }}</x-admin.badge></td>
                            <td class="admin-row-actions">
                                <x-admin.row-action :href="route('admin.trekking-packages.show', $trek)" icon="eye" :label="'View stages of '.$trek->name" :title="$trek->name" size="lg" />
                                <x-admin.row-action :href="route('admin.trekking-packages.edit', $trek)" icon="pencil" :label="'Edit '.$trek->name" :title="'Edit '.$trek->name" size="lg" />
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8"><x-admin.empty-state icon="mountain">No trekking packages match these filters.</x-admin.empty-state></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($treks->hasPages())<div class="admin-pagination">{{ $treks->links('admin.partials.pagination') }}</div>@endif
    </section>
@endsection
