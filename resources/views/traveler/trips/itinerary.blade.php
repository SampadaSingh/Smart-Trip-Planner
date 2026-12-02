@extends('layouts.traveler')

@section('title', $version ? 'Itinerary · '.$trip->title : 'Itinerary generation · '.$trip->title)

@section('content')
    @php
        $pending = $run && in_array($run->status, ['queued', 'running']);
        $stale = $run && $run->input_revision !== $trip->input_revision;
        $categories = ['entrance_fee' => 'Admission', 'local_transport' => 'Local road travel', 'intercity_transport' => 'Intercity road travel'];
    @endphp
    <section class="workspace-welcome">
        <div>
            <p class="eyebrow">{{ $trip->title }}</p>
            <h1>{{ match($version?->status) {
                'active' => 'Active itinerary',
                'draft' => 'Itinerary proposal',
                'superseded' => 'Previous itinerary',
                default => 'Itinerary generation',
            } }}</h1>
            @if($version)
                <p>Version {{ $version->version_number }} · {{ $timezone }}</p>
            @endif
        </div>
        <div class="flex flex-wrap items-center gap-4">
            <a class="text-link" href="{{ route('traveler.trips.show', $trip) }}">Back to trip</a>
            @if($active && (int) $version?->id !== (int) $active)
                <a class="text-link" href="{{ route('traveler.itineraries.show', [$trip, $active]) }}">Open active itinerary</a>
            @endif
            @if($latest && (int) $run?->id !== (int) $latest)
                <a class="text-link" href="{{ route('traveler.itineraries.run', [$trip, $latest]) }}">View latest generation</a>
            @endif
        </div>
    </section>
    @if(session('status'))
        <p class="notice notice-success" role="status">{{ session('status') }}</p>
    @endif
    @if($errors->any())
        <p class="notice notice-error" role="alert">{{ $errors->first() }}</p>
    @endif
    @if($stale)
        <p class="notice">This itinerary uses trip revision {{ $run->input_revision }}. The current trip is revision {{ $trip->input_revision }}.</p>
    @endif
    @if($pending)
        <section class="dashboard-section" data-itinerary-progress="{{ route('traveler.itineraries.run', [$trip, $run]) }}">
            <h2 aria-live="polite" data-itinerary-label>{{ $run->status === 'queued' ? 'Generation queued' : 'Generating itinerary' }}</h2>
            <p class="mt-2" data-itinerary-note>{{ $run->status === 'queued' ? 'Waiting for the itinerary worker.' : 'Checking road routes, opening hours, and costs.' }}</p>
            <a class="text-link mt-3 inline-block" href="{{ route('traveler.itineraries.run', [$trip, $run]) }}">Refresh status</a>
        </section>
    @elseif($run && ! $version)
        <section class="dashboard-section">
            <h2>{{ $run->status === 'infeasible' ? 'No feasible itinerary found' : 'Generation failed' }}</h2>
            <ul class="mt-3 list-disc space-y-2 pl-5">
                @foreach($run->diagnostics['reasons'] ?? [] as $issue)
                    <li>{{ $describe($issue) }}</li>
                @endforeach
            </ul>
            @can('update', $trip)
                <div class="mt-4 flex flex-wrap items-center gap-4">
                    @if($run->status === 'failed' && ! $stale && (int) $latest === $run->id)
                        @include('traveler.trips.generate-form', ['head' => $latest, 'label' => 'Try generation again'])
                    @endif
                    <a class="text-link" href="{{ route('traveler.trips.edit', $trip) }}">Edit trip settings</a>
                </div>
            @endcan
        </section>
    @endif
    @if($version)
        <section class="dashboard-section">
            <h2>Trip estimate</h2>
            <p class="mt-2 text-lg font-semibold">{{ $version->currency }} {{ number_format((float) $version->total_estimated_cost, 2) }}</p>
            <p class="mt-2">{{ $version->total_distance_km }} km by road · {{ $version->total_travel_minutes }} min travel</p>
            @if($totals->isNotEmpty())
                <dl class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach($totals as $category => $total)
                        <div class="rounded-lg border border-slate-200 p-3"><dt>{{ $categories[$category] ?? ucfirst(str_replace('_', ' ', $category)) }}</dt><dd class="font-semibold">{{ $version->currency }} {{ number_format($total, 2) }}</dd></div>
                    @endforeach
                </dl>
            @endif
            @can('update', $trip)
                @if($version->status === 'draft' && $run?->status === 'succeeded' && ! $stale)
                    <form class="mt-4" method="POST" action="{{ route('traveler.itineraries.activate', [$trip, $version->id]) }}">
                        @csrf
                        <input type="hidden" name="input_revision" value="{{ $trip->input_revision }}">
                        <input type="hidden" name="expected_active" value="{{ $active }}">
                        <button class="button button-primary" type="submit">Activate itinerary</button>
                    </form>
                @endif
            @endcan
        </section>
        <div class="mt-6 space-y-6">
            @foreach($days as $day)
                <section class="dashboard-section">
                    <h2>Day {{ $day->day_number }} · {{ Carbon\CarbonImmutable::parse($day->itinerary_date)->format('D, M j') }}</h2>
                    <p class="mt-2 font-semibold">{{ $day->title }}</p>
                    <p class="field-hint">{{ substr($day->start_time ?? '', 0, 5) }}–{{ substr($day->end_time ?? '', 0, 5) }} · {{ $version->currency }} {{ number_format((float) $day->estimated_cost, 2) }}</p>
                    <ol class="mt-4 divide-y divide-slate-200">
                        @foreach($stops->get($day->id, []) as $stop)
                            <li class="grid gap-1 py-3 sm:grid-cols-[9rem_1fr]">
                                <span class="field-hint">{{ $time($stop->planned_arrival, $day->itinerary_date) }}@if($stop->planned_departure !== $stop->planned_arrival)–{{ $time($stop->planned_departure, $day->itinerary_date) }}@endif</span>
                                <span>{{ $stop->title_override ?? ucfirst($stop->stop_type) }}@if($stop->stop_type === 'attraction' && ! $stop->is_optional) <span class="field-hint">· Mandatory</span>@endif</span>
                            </li>
                        @endforeach
                    </ol>
                    @if($routes->has($day->id))
                        <h3 class="mt-4 font-semibold">Road route</h3>
                        <ul class="mt-2 space-y-2">
                            @foreach($routes[$day->id] as $leg)
                                <li>{{ $leg->origin }} → {{ $leg->target }} <span class="field-hint">· {{ $leg->distance_km }} km · {{ $leg->duration_minutes }} min · {{ $version->currency }} {{ number_format((float) $leg->estimated_cost, 2) }}</span></li>
                            @endforeach
                        </ul>
                    @endif
                </section>
            @endforeach
        </div>
        @if($estimates->isNotEmpty())
            <details class="dashboard-section mt-6">
                <summary class="cursor-pointer font-semibold">Itemized costs and sources</summary>
                <ul class="mt-4 divide-y divide-slate-200">
                    @foreach($estimates as $line)
                        <li class="flex flex-wrap justify-between gap-2 py-3">
                            <span>{{ $line->description }} <span class="field-hint block">{{ $line->estimate_source }}</span></span>
                            <span>{{ $line->currency }} {{ number_format((float) $line->total_cost, 2) }}</span>
                        </li>
                    @endforeach
                </ul>
            </details>
        @endif
    @endif
    @if($omissions = ($run?->diagnostics['omissions'] ?? []))
        <section class="dashboard-section mt-6">
            <h2>Omitted places</h2>
            <ul class="mt-3 list-disc space-y-2 pl-5">
                @foreach($omissions as $issue)
                    <li>{{ $describe($issue) }}</li>
                @endforeach
            </ul>
        </section>
    @endif
    @if($assumptions = ($run?->diagnostics['assumptions'] ?? []))
        <section class="dashboard-section mt-6">
            <h2>Planning assumptions</h2>
            <ul class="mt-3 list-disc space-y-2 pl-5">
                @foreach($assumptions as $assumption)
                    <li>{{ $assumption }}</li>
                @endforeach
            </ul>
            @if($provider = ($run->diagnostics['provider'] ?? []))
                <p class="field-hint mt-3">Road data from {{ strtoupper($provider['provider']) }} ({{ $provider['profile'] }}), retrieved {{ Carbon\CarbonImmutable::parse($provider['retrieved_at'])->setTimezone($timezone)->format('M j, Y H:i') }}.</p>
            @endif
        </section>
    @endif
@endsection
