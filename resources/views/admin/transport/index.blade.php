@extends('layouts.admin')

@section('title', 'Transport & Pricing')

@php($label = fn ($value) => ucfirst(str_replace('_', ' ', $value ?? '')))

@section('content')
    <x-admin.page-header title="Transport & Pricing" description="Travel modes, pricing rules and published fares used by routing and cost estimates.">
        <a class="admin-btn admin-btn-primary" href="{{ route('admin.geographic.references.create', 'transport-rates') }}" data-modal-url="{{ route('admin.geographic.references.create', 'transport-rates') }}" data-modal-size="lg" data-modal-title="Add transport rate"><x-admin.icon name="plus" size="16" />Add pricing rule</a>
    </x-admin.page-header>

    <section class="admin-card admin-card-flush" aria-labelledby="modes-heading">
        <div class="admin-card-heading admin-card-heading-pad">
            <div><h2 id="modes-heading">Transport modes</h2><p class="admin-card-sub">Road routing profiles available: {{ implode(', ', $routingProfiles) ?: 'none' }}. Other modes use speed estimates.</p></div>
        </div>
        <div class="admin-table-wrap">
            <table class="admin-table">
                <thead><tr><th scope="col">Mode</th><th scope="col">Routing</th><th scope="col" class="num">Avg speed</th><th scope="col" class="num">Distance factor</th><th scope="col">Status</th><th scope="col" class="num">Rules / fares</th><th scope="col" class="admin-actions-col"><span class="sr-only">Actions</span></th></tr></thead>
                <tbody>
                    @forelse ($modes as $mode)
                        <tr>
                            <td class="admin-strong">{{ $mode->name }}<small>{{ $mode->mode_code }}</small></td>
                            <td>{{ $mode->routing_profile ?? 'Estimate only' }}</td>
                            <td class="num">{{ $mode->estimated_speed_kph ? $mode->estimated_speed_kph.' km/h' : '—' }}</td>
                            <td class="num">{{ $mode->distance_factor ?? '—' }}</td>
                            <td><x-admin.badge :tone="$mode->isSupported() ? 'green' : ($mode->is_active ? 'yellow' : 'neutral')">{{ $mode->isSupported() ? 'Routable' : ($mode->is_active ? 'Estimate only' : 'Inactive') }}</x-admin.badge></td>
                            <td class="num">{{ $mode->rates_count }} / {{ $mode->route_fares_count }}</td>
                            <td class="admin-row-actions"><x-admin.row-action :href="route('admin.geographic.references.edit', ['transport-modes', $mode->id])" icon="pencil" :label="'Edit '.$mode->name" :title="'Edit '.$mode->name" /></td>
                        </tr>
                    @empty
                        <tr><td colspan="7"><x-admin.empty-state icon="bus">No transport modes are configured.</x-admin.empty-state></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="admin-card admin-card-flush" aria-labelledby="rates-heading">
        <div class="admin-card-heading admin-card-heading-pad"><h2 id="rates-heading">Pricing rules</h2></div>
        <div class="admin-table-wrap">
            <table class="admin-table">
                <thead><tr><th scope="col">Mode / scope</th><th scope="col">Method</th><th scope="col" class="num">Base</th><th scope="col" class="num">Per km</th><th scope="col">Effective</th><th scope="col">Evidence</th><th scope="col" class="admin-actions-col"><span class="sr-only">Actions</span></th></tr></thead>
                <tbody>
                    @forelse ($rates as $rate)
                        <tr>
                            <td class="admin-strong">{{ $rate->mode?->name ?? 'Unknown mode' }}<small>{{ $rate->destination?->name ?? 'All destinations' }}</small></td>
                            <td>{{ $label($rate->rate_method ?? '—') }}@if ($rate->fare_basis)<small>{{ $label($rate->fare_basis) }}</small>@endif</td>
                            <td class="num">{{ $rate->base_fare !== null ? $rate->currency.' '.$rate->base_fare : '—' }}@if ($rate->minimum_fare !== null)<small>Minimum {{ $rate->currency }} {{ $rate->minimum_fare }}</small>@endif</td>
                            <td class="num">{{ $rate->rate_per_km ?? '—' }}</td>
                            <td class="admin-nowrap">{{ $rate->effective_from?->format('M j, Y') ?? 'Open' }}<small>until {{ $rate->effective_to?->format('M j, Y') ?? 'open' }}@unless ($rate->is_active) · inactive @endunless</small></td>
                            <td><x-admin.badge :tone="$rate->is_estimate ? 'yellow' : ($rate->verified_at ? 'green' : 'neutral')">{{ $rate->is_estimate ? 'Estimate' : ($rate->verified_at ? 'Verified' : 'Unverified') }}</x-admin.badge></td>
                            <td class="admin-row-actions"><x-admin.row-action :href="route('admin.geographic.references.edit', ['transport-rates', $rate->id])" icon="pencil" :label="'Edit rate #'.$rate->id" title="Edit transport rate" size="lg" /></td>
                        </tr>
                    @empty
                        <tr><td colspan="7"><x-admin.empty-state icon="tag">No pricing rules are recorded.</x-admin.empty-state></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="admin-card admin-card-flush" aria-labelledby="fares-heading" id="route-fares">
        <div class="admin-card-heading admin-card-heading-pad">
            <div><h2 id="fares-heading">Published route fares</h2><p class="admin-card-sub">DoTM fares (<code>php artisan transport:import-dotm</code>) and a few researched bus and jeep fares; read-only.</p></div>
        </div>
        <div class="admin-card-toolbar">
            <x-admin.search-bar :action="route('admin.transport-pricing.index').'#route-fares'" :value="$filters['q'] ?? ''" placeholder="Origin or destination" label="Search route fares" :clear="(bool) array_filter($filters)" :clear-url="route('admin.transport-pricing.index').'#route-fares'">
                <x-admin.select name="mode" label="Mode" placeholder="All modes" :options="$modes->pluck('name', 'id')" :selected="$filters['mode'] ?? ''" />
                <x-admin.select name="validity" label="Validity" placeholder="Any validity" :options="$validityStates->mapWithKeys(fn ($state) => [$state => $label($state)])" :selected="$filters['validity'] ?? ''" />
            </x-admin.search-bar>
        </div>
        <div class="admin-table-wrap">
            <table class="admin-table">
                <thead><tr><th scope="col">Route</th><th scope="col">Mode</th><th scope="col" class="num">Distance</th><th scope="col" class="num">Per person<small>Normal / deluxe</small></th><th scope="col">Validity</th><th scope="col">Source</th></tr></thead>
                <tbody>
                    @forelse ($fares as $fare)
                        <tr>
                            <td class="admin-strong">{{ $fare->origin }} → {{ $fare->destination }}</td>
                            <td>{{ $fare->mode?->name ?? '—' }}</td>
                            <td class="num">{{ $fare->distance_km !== null ? $fare->distance_km.' km' : '—' }}</td>
                            <td class="num">{{ $fare->currency }} {{ $fare->normal_fare ?? '—' }}<small>{{ $fare->deluxe_fare ?? '—' }}</small></td>
                            <td><x-admin.badge :tone="$fare->validity_status === 'current' ? 'green' : ($fare->validity_status ? 'yellow' : 'neutral')">{{ $label($fare->validity_status ?? 'unknown') }}</x-admin.badge></td>
                            <td class="admin-muted">@if ($fare->source_url)<a class="admin-link" href="{{ $fare->source_url }}" rel="noopener noreferrer" target="_blank">{{ $fare->source_name ?? 'Source' }}</a>@else{{ $fare->source_name ?? 'Unrecorded' }}@endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><x-admin.empty-state icon="route">No route fares match these filters.</x-admin.empty-state></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($fares->hasPages())<div class="admin-pagination">{{ $fares->fragment('route-fares')->links('admin.partials.pagination') }}</div>@endif
    </section>
@endsection
