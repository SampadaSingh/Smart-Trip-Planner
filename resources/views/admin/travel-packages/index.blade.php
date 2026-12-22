@extends('layouts.admin')

@section('title', 'Imported packages')

@section('content')
    <x-admin.page-header title="Imported packages" description="Treks, expeditions and tours read from an operator's website. Travellers see a package only after you review and publish it." />
    @include('admin.travel-packages.partials.tabs')
    @error('review')<p class="admin-alert admin-alert-error" role="alert">{{ $message }}</p>@enderror
    @error('publish')<p class="admin-alert admin-alert-error" role="alert">{{ $message }}</p>@enderror

    @if ($pending > 0)
        <p class="admin-note package-review-note" data-pending-review><x-admin.icon name="info" size="14" /><span>{{ number_format($pending) }} {{ \Illuminate\Support\Str::plural('package', $pending) }} {{ $pending === 1 ? 'needs' : 'need' }} review. <a class="admin-link" href="{{ route('admin.travel-packages.index', ['review' => 'pending']) }}">Show them</a>.</span></p>
    @endif
    <section class="admin-card admin-card-flush">
        <div class="admin-card-toolbar">
            <x-admin.search-bar :action="route('admin.travel-packages.index')" :value="$filters['q'] ?? ''" placeholder="Name, region, code or URL" label="Search imported packages" :clear="(bool) array_filter($filters)">
                <x-admin.select name="type" label="Type" placeholder="All types" :options="collect(\App\Models\TravelPackage::TYPES)->map(fn ($label, $type) => $label.' ('.($counts[$type] ?? 0).')')" :selected="$filters['type'] ?? ''" />
                <x-admin.select name="source" label="Source" placeholder="Any source" :options="$sources" :selected="$filters['source'] ?? ''" />
                <x-admin.select name="import" label="Import status" placeholder="Any import status" :options="\App\Models\TravelPackage::IMPORT_STATUSES" :selected="$filters['import'] ?? ''" />
                <x-admin.select name="review" label="Review status" placeholder="Any review status" :options="['pending' => 'Needs review', 'reviewed' => 'Reviewed']" :selected="$filters['review'] ?? ''" />
                <x-admin.select name="status" label="Published" placeholder="Published or not" :options="['published' => 'Published', 'draft' => 'Not published']" :selected="$filters['status'] ?? ''" />
            </x-admin.search-bar>
            <span class="admin-result-count">{{ number_format($packages->total()) }} packages</span>
        </div>
        <div class="admin-table-wrap">
            <table class="admin-table">
                <thead><tr><th scope="col">Package</th><th scope="col">Status</th><th scope="col">Type</th><th scope="col">Region</th><th scope="col">Duration</th><th scope="col">Price</th><th scope="col">Source</th><th scope="col">Gaps</th><th scope="col" class="admin-actions-col"><span class="sr-only">Actions</span></th></tr></thead>
                <tbody>
                    @forelse ($packages as $package)
                        <tr>
                            <td class="admin-strong">{{ $package->name }}<small>{{ $package->days_count }} itinerary {{ \Illuminate\Support\Str::plural('entry', $package->days_count) }} · {{ $package->images_count }} photo {{ \Illuminate\Support\Str::plural('link', $package->images_count) }}</small></td>
                            <td><x-admin.badge :tone="$package->is_published ? 'green' : 'neutral'">{{ $package->is_published ? 'Published' : 'Not published' }}</x-admin.badge><small>{{ $package->isReviewed() ? 'Reviewed' : 'Needs review' }}</small></td>
                            <td class="admin-nowrap">{{ $package->typeLabel() }}</td>
                            <td>{{ $package->region ?? '—' }}</td>
                            <td class="admin-nowrap">{{ $package->duration_days ? $package->duration_days.' '.\Illuminate\Support\Str::plural('day', $package->duration_days) : '—' }}</td>
                            <td class="admin-nowrap">{{ $package->priceText() ?? '—' }}</td>
                            <td><a class="admin-link" href="{{ $package->source_url }}" target="_blank" rel="noopener noreferrer nofollow">{{ $package->source_name }}</a><small>{{ \App\Models\TravelPackage::IMPORT_STATUSES[$package->import_status] ?? $package->import_status }}@if ($package->imported_at) · {{ $package->imported_at->format('M j, Y') }}@endif</small></td>
                            <td>{{ count($package->missing_fields ?? []) }} {{ \Illuminate\Support\Str::plural('field', count($package->missing_fields ?? [])) }}<small>{{ $package->unresolved_stop_count }} unplaced {{ \Illuminate\Support\Str::plural('stop', $package->unresolved_stop_count) }}</small></td>
                            <td class="admin-row-actions">
                                <x-admin.row-action :href="route('admin.travel-packages.show', $package)" icon="eye" :label="'Review '.$package->name" :title="$package->name" size="lg" />
                                <x-admin.row-action :href="route('admin.travel-packages.edit', $package)" icon="pencil" :label="'Edit '.$package->name" :title="'Edit '.$package->name" size="lg" />
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="9"><x-admin.empty-state icon="mountain">No imported packages match these filters.</x-admin.empty-state></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($packages->hasPages())<div class="admin-pagination">{{ $packages->links('admin.partials.pagination') }}</div>@endif
    </section>
@endsection
