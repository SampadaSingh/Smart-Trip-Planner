@extends('layouts.traveler')

@section('title', $version ? 'Itinerary · '.$trip->title : 'Itinerary generation · '.$trip->title)
@section('main_class', $version ? 'itinerary-main' : '')

@section('content')
    @php
        $stale = $run && $run->input_revision !== $trip->input_revision;
        $categories = ['entrance_fee' => 'Admission', 'local_transport' => 'Local transport', 'intercity_transport' => 'Intercity transport'];
    @endphp
    <section class="itinerary-page-header" data-fresh-on-return>
        <div>
            <p class="eyebrow">{{ $trip->title }}</p>
            <h1>{{ match($version?->status) {
                'active' => 'Active itinerary',
                'draft' => 'Itinerary proposal',
                'superseded' => 'Previous itinerary',
                default => 'Itinerary generation',
            } }}</h1>
            @if($version)
                <p>{{ $trip->start_date?->format('M j') }} – {{ $trip->end_date?->format('M j, Y') }} · Version {{ $version->version_number }} · {{ $timezone }}</p>
            @endif
        </div>
        <div class="trip-overview-actions">
            @can('update', $trip)
                @if($version?->status === 'draft' && $run?->status === App\Models\GenerationRun::COMPLETED && ! $stale)
                    <form method="POST" action="{{ route('traveler.itineraries.activate', [$trip, $version->id]) }}">
                        @csrf
                        <input type="hidden" name="input_revision" value="{{ $trip->input_revision }}">
                        <input type="hidden" name="expected_active" value="{{ $active }}">
                        <button class="button button-primary is-main-action" type="submit">Activate itinerary</button>
                    </form>
                @endif
            @endcan
            @if($version)
                <a class="button button-outline button-small" href="{{ route('traveler.itineraries.calendar', [$trip, $version->id]) }}">Calendar</a>
                <a class="button button-outline button-small" href="{{ route('traveler.itineraries.print', [$trip, $version->id]) }}" target="_blank" rel="noopener">Export PDF</a>
            @endif
            <a class="text-link" href="{{ route('traveler.trips.show', $trip) }}">Back to trip</a>
            @if($active && (int) $version?->id !== (int) $active)
                <a class="text-link" href="{{ route('traveler.itineraries.show', [$trip, $active]) }}">Open active itinerary</a>
            @endif
            @if($latest && (int) $run?->id !== (int) $latest)
                <a class="text-link" href="{{ route('traveler.itineraries.run', [$trip, $latest]) }}">View latest generation</a>
            @endif
        </div>
    </section>
    @if($version)
        <dl class="itinerary-overview-stats" aria-label="Itinerary summary">
            <div><dt>Estimated total</dt><dd>{{ $version->currency }} {{ number_format((float) $version->total_estimated_cost, 2) }}</dd></div>
            <div><dt>Planning days</dt><dd>{{ $days->count() }}</dd></div>
            <div><dt>Scheduled visits</dt><dd>{{ $days->sum(fn ($day) => collect($stops->get($day->id, []))->where('stop_type', 'attraction')->count()) }}</dd></div>
            <div><dt>Travel time</dt><dd>{{ \App\Support\Duration::text($version->total_travel_minutes) }}</dd></div>
            @if(($presentation['kind'] ?? null) !== 'trek' && $routes->isNotEmpty())<div><dt>Distance</dt><dd>{{ $distance($routes->flatten(1)) }}</dd></div>@endif
        </dl>
    @endif
    @if(session('status'))
        <p class="notice notice-success" role="status">{{ session('status') }}</p>
    @endif
    @if($errors->any())
        <p class="notice notice-error" role="alert">{{ $errors->first() }}</p>
    @endif
    @if($sync)
        <form class="notice" method="POST" action="{{ route('traveler.itineraries.sync', $trip) }}" data-itinerary-sync @unless($errors->any()) data-auto @endunless>
            @csrf
            <input type="hidden" name="input_revision" value="{{ $trip->input_revision }}">
            <input type="hidden" name="generation_head" value="{{ $latest }}">
            <p role="status">{{ $errors->any() ? 'Your saved choices are not in this itinerary yet.' : 'Adding your saved choices to this itinerary…' }}</p>
            <button class="button button-outline button-small mt-2" type="submit">{{ $errors->any() ? 'Try again' : 'Update now' }}</button>
        </form>
    @elseif($stale)
        <p class="notice" role="status">{{ $version ? 'This itinerary is outdated: the trip changed after it was made.' : 'The trip changed after this request was made.' }} <a class="text-link" href="{{ route('traveler.trips.show', $trip) }}#trip-itinerary">Generate an updated itinerary</a></p>
    @endif
    @if($missing)
        <div class="notice" role="status">
            <p>Saved choices not in this itinerary:</p>
            <ul class="mt-2 list-disc pl-5">@foreach($missing as $name => $reason)<li><strong>{{ $name }}</strong> — {{ $reason }}</li>@endforeach</ul>
        </div>
    @endif
    @if($run && ! $version)
        <section class="dashboard-section">
            <h2>{{ match (true) { $run->status === 'cancelled' => 'Generation cancelled', $run->isInfeasible() => 'No feasible itinerary found', default => 'Generation failed' } }}</h2>
            <ul class="mt-3 list-disc space-y-2 pl-5">
                @foreach($run->diagnostics['reasons'] ?? [] as $issue)
                    <li>{{ $describe($issue) }}</li>
                @endforeach
            </ul>
            @can('update', $trip)
                <div class="mt-4 flex flex-wrap items-center gap-4">
                    @if(! $stale && (int) $latest === $run->id)
                        @include('traveler.trips.generate-form', ['head' => $latest, 'label' => 'Try generation again'])
                    @endif
    @if($run && ! $version)
        @can('update', $trip)
            @include('traveler.trips.generation-modal')
        @endcan
    @endif
                    <a class="text-link" href="{{ route('traveler.trips.edit', $trip) }}">Edit trip settings</a>
                </div>
            @endcan
        </section>
    @endif
    @include('partials.festival-notice')
    @if($version && ($coverageNotes = array_values(array_diff($presentation['coverage']['notes'] ?? [], [App\Services\Planning\ItineraryGenerator::SUGGESTION_NOTE]))))
        <section class="notice" id="plan-coverage" role="note">
            @foreach($coverageNotes as $note)<p @class(['mt-1' => ! $loop->first])>{{ $note }}</p>@endforeach
        </section>
    @endif
    @if($comparison)
        @include('traveler.trips.replan-comparison')
    @endif
    @if($version)
        @php($canReplan = $version->status === 'active' && ($presentation['kind'] ?? null) !== 'trek' && ! $stale && ! $sync && auth()->user()?->can('update', $trip))
        @if($canReplan)
            @include('traveler.trips.replan-form')
        @endif
        @include('traveler.trips.itinerary-workspace')
    @endif
    <div class="itinerary-lower">
    @if($version)
        <section class="dashboard-section itinerary-estimate" id="itinerary-estimate">
            @if(($presentation['kind'] ?? null) === 'trek')
            <h2>Trek summary</h2>
            <p class="mt-2">{{ $presentation['route']['name'] ?? 'Route' }} · {{ \App\Support\Duration::text($version->total_travel_minutes) }} of walking and transfers · {{ $version->total_distance_km > 0 ? $version->total_distance_km.' km along mapped paths' : 'no mapped path distance' }}@if(!empty($presentation['route']['max_altitude_m'])) · max {{ number_format($presentation['route']['max_altitude_m']) }} m @endif</p>
            @if(!empty($presentation['route']['permits']))<p class="mt-2"><strong>Permits:</strong> {{ $presentation['route']['permits'] }}</p>@endif
            @include('traveler.trips.trek-package', ['package' => $trip->user?->nationality === 'foreigner' ? ($presentation['package'] ?? null) : null, 'travelers' => $presentation['travelers'] ?? $trip->traveler_count])
            <dl class="itinerary-cost-split mt-3">
                <div><dt>Estimated independent cost</dt><dd>Not estimated for treks: permits, lodges, food, guides, porters and transport to the trailhead are extra.</dd></div>
                <div><dt>Your actual expenses</dt><dd><a class="text-link" href="{{ route('traveler.expenses.show', $trip) }}">Record and review expenses</a></dd></div>
            </dl>
            <p class="field-hint mt-2"><a class="text-link" href="{{ route('treks.show', $presentation['route']['slug'] ?? '') }}">Route details</a></p>
            @else
            <h2>Trip estimate</h2>
            <p class="mt-2 text-lg font-semibold">{{ $version->currency }} {{ number_format((float) $version->total_estimated_cost, 2) }}</p>
            @if($unpriced = $routes->flatten(1)->whereNull('estimated_cost')->count())<p class="field-hint mt-1">{{ $unpriced }} {{ $unpriced === 1 ? 'journey is' : 'journeys are' }} not priced and not in this total.</p>@endif
            <p class="mt-2">{{ $distance($routes->flatten(1)) }} · {{ \App\Support\Duration::text($version->total_travel_minutes) }} travel</p>
            <p class="field-hint mt-2">Estimated admissions and transport only; lodging and meals are not included. Your actual spending is kept separately: <a class="text-link" href="{{ route('traveler.expenses.show', $trip) }}">record and review expenses</a>.</p>
            @if($totals->isNotEmpty())
                <details><summary class="text-link">Estimate breakdown</summary>
                <dl class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach($totals as $category => $total)
                        <div class="rounded-lg border border-slate-200 p-3"><dt>{{ $categories[$category] ?? ucfirst(str_replace('_', ' ', $category)) }}</dt><dd class="font-semibold">{{ $version->currency }} {{ number_format($total, 2) }}</dd></div>
                    @endforeach
                </dl>
                </details>
            @endif
            @endif
        </section>
        @if($estimates->isNotEmpty())
            <details class="dashboard-section">
                <summary class="cursor-pointer font-semibold">Itemized costs and sources</summary>
                <ul class="mt-4 divide-y divide-slate-200">
                    @foreach($estimates as $line)
                        <li class="flex flex-wrap justify-between gap-2 py-3">
                            <span>{{ $short($line->description) }} <span class="field-hint block">{{ $line->estimate_source }}</span></span>
                            <span>{{ $line->currency }} {{ number_format((float) $line->total_cost, 2) }}</span>
                        </li>
                    @endforeach
                </ul>
            </details>
        @endif
    @endif
    @if($disruptions->isNotEmpty())
        <details class="dashboard-section">
            <summary class="cursor-pointer font-semibold">Disruption history ({{ $disruptions->count() }})</summary>
            <ul class="mt-3 divide-y divide-slate-200">
                @foreach($disruptions as $report)
                    <li class="py-2">
                        <strong>{{ App\Services\Planning\ItineraryReplanning::TYPES[$report->disruption_type] ?? $report->disruption_type }}</strong>
                        · {{ Carbon\CarbonImmutable::parse($report->reported_at, 'UTC')->setTimezone($timezone ?? $trip->timezone)->format('M j, H:i') }}
                        @if($report->place) · {{ $report->place }}@endif
                        @if($report->delay_minutes) · {{ \App\Support\Duration::text($report->delay_minutes, false) }} @endif
                        @if($report->reported_location_text) · from {{ $report->reported_location_text }}@endif
                        @if($report->description)<span class="field-hint block">{{ $report->description }}</span>@endif
                    </li>
                @endforeach
            </ul>
        </details>
    @endif
    @if($stays = ($presentation['stays'] ?? []))
        <section class="dashboard-section">
            <h2>Where to stay</h2>
            <p class="field-hint mt-2">Areas that similar published itineraries often use. Nothing is booked, and lodging is not in the estimate.</p>
            <ul class="mt-3 list-disc space-y-2 pl-5">
                @foreach($stays as $stay)
                    <li>{{ $stay['area'] }}: most often a {{ mb_strtolower($stay['kind']) }}</li>
                @endforeach
            </ul>
        </section>
    @endif
    @if($omissions = collect($run?->diagnostics['omissions'] ?? []))
        @php([$missedMust, $missedOther] = $omissions->partition(fn ($issue) => $issue['must_visit'] ?? false))
        @if($missedMust->isNotEmpty())
            <section class="notice notice-error" id="missed-must-visits">
                <h2 class="font-semibold">Must-visit places that did not fit</h2>
                <ul class="mt-3 list-disc space-y-2 pl-5">
                    @foreach($missedMust as $issue)
                        <li>{{ $describe($issue) }}</li>
                    @endforeach
                </ul>
            </section>
        @endif
        @if($missedOther->isNotEmpty())
            <details class="dashboard-section" @if($missedOther->count() <= 5) open @endif>
                <summary class="cursor-pointer font-semibold">Omitted places ({{ $missedOther->count() }})</summary>
                <ul class="mt-3 list-disc space-y-2 pl-5">
                    @foreach($missedOther as $issue)
                        <li>{{ $describe($issue) }}</li>
                    @endforeach
                </ul>
            </details>
        @endif
    @endif
    @if($assumptions = ($run?->diagnostics['assumptions'] ?? []))
        <section class="dashboard-section">
            <h2>Planning assumptions</h2>
            <ul class="mt-3 list-disc space-y-2 pl-5">
                @foreach($assumptions as $assumption)
                    <li>{{ $short($assumption) }}</li>
                @endforeach
            </ul>
            @if($provider = ($run->diagnostics['provider'] ?? []))
                <p class="field-hint mt-3">{{ ['road' => 'Road data', 'path' => 'Walking path data'][$provider['distance_type']] ?? 'Travel estimate' }} from {{ strtoupper($provider['provider']) }} ({{ $provider['profile'] }}), calculated {{ Carbon\CarbonImmutable::parse($provider['retrieved_at'])->setTimezone($timezone)->format('M j, Y H:i') }}.</p>
            @endif
        </section>
    @endif
    </div>
@endsection
