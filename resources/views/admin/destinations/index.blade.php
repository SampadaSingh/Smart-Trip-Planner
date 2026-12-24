@extends('layouts.admin')

@section('title', 'Destinations')

@php($label = fn ($value) => ucfirst(str_replace('_', ' ', $value ?? 'unknown')))

@section('content')
    <x-admin.page-header title="Destinations" description="Cities, towns, villages and regions travelers can plan around.">
        <a class="admin-btn admin-btn-primary" href="{{ route('admin.destinations.create') }}" data-modal-url="{{ route('admin.destinations.create') }}" data-modal-size="lg" data-modal-title="Add destination"><x-admin.icon name="plus" size="16" />Add destination</a>
    </x-admin.page-header>

    <section class="admin-card admin-card-flush">
        <div class="admin-card-toolbar">
            <x-admin.search-bar :action="route('admin.destinations.index')" :value="$filters['q'] ?? ''" placeholder="Search destinations" label="Search destinations" :clear="(bool) array_filter($filters)">
                <x-admin.select name="type" label="Type" placeholder="All types" :options="collect(\App\Models\Destination::DESTINATION_TYPES)->mapWithKeys(fn ($type) => [$type => $label($type)])" :selected="$filters['type'] ?? ''" />
                <x-admin.select name="province" label="Province" placeholder="All provinces" :options="$provinces->mapWithKeys(fn ($province) => [$province => $province])" :selected="$filters['province'] ?? ''" />
                <x-admin.select name="active" label="Visibility" placeholder="Any visibility" :options="['yes' => 'Visible', 'no' => 'Hidden']" :selected="$filters['active'] ?? ''" />
            </x-admin.search-bar>
            <span class="admin-result-count">{{ number_format($destinations->total()) }} destinations</span>
        </div>
        <div class="admin-table-wrap">
            <table class="admin-table">
                <thead><tr><th scope="col">Destination</th><th scope="col">Type</th><th scope="col">Province / district</th><th scope="col" class="num">Places</th><th scope="col">Status</th><th scope="col" class="admin-actions-col"><span class="sr-only">Actions</span></th></tr></thead>
                <tbody>
                    @forelse ($destinations as $destination)
                        <tr>
                            <td class="admin-strong">{{ $destination->name }}@if ($destination->parent)<small>in {{ $destination->parent->name }}</small>@endif</td>
                            <td>{{ $label($destination->destination_type) }}</td>
                            <td>{{ $destination->province ?? '—' }}@if ($destination->district)<small>{{ $destination->district }}</small>@endif</td>
                            <td class="num">{{ number_format($destination->attractions_count) }}</td>
                            <td>
                                <x-admin.badge :tone="$destination->is_active ? 'green' : 'neutral'">{{ $destination->is_active ? 'Visible' : 'Hidden' }}</x-admin.badge>
                                @if ($destination->status && $destination->status !== 'active')<small>{{ $label($destination->status) }}</small>@endif
                            </td>
                            <td class="admin-row-actions">
                                <x-admin.row-action :href="route('admin.destinations.show', $destination)" icon="eye" :label="'View '.$destination->name" title="Destination details" />
                                <x-admin.row-action :href="route('admin.destinations.edit', $destination)" icon="pencil" :label="'Edit '.$destination->name" :title="'Edit '.$destination->name" size="lg" />
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><x-admin.empty-state icon="map-pin">No destinations match these filters.</x-admin.empty-state></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($destinations->hasPages())<div class="admin-pagination">{{ $destinations->links('admin.partials.pagination') }}</div>@endif
    </section>
@endsection
