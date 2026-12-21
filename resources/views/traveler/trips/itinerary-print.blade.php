@php
    use Carbon\CarbonImmutable;
    $isTrek = ($presentation['kind'] ?? null) === 'trek';
    $route = $presentation['route'] ?? null;
    $package = $presentation['package'] ?? null;
    $currency = $version->currency;
    $destinations = $trip->destinations->isNotEmpty() ? $trip->destinations->pluck('name') : collect([$trip->primaryDestination?->name])->filter();
    $dayCount = $days->count();
    $status = match ($version->status) { 'active' => 'Active itinerary', 'draft' => 'Itinerary proposal', default => 'Previous itinerary' };
    $sources = $attractions->map(fn ($place) => $place->source_name)->filter()->unique()->values();
    $provider = $run?->diagnostics['provider'] ?? null;
    $money = fn ($value) => $currency.' '.number_format((float) $value, 2);
    // Plain letters, digits and simple punctuation only: the title is placed inside a CSS string.
    $footerTitle = preg_replace('/[^\pL\pN .,\-]/u', '', \Illuminate\Support\Str::limit($trip->title, 60, ''));
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $trip->title }} · {{ $status }} · Smart Trip Planner</title>
    <style>
        @page {
            size: A4;
            margin: 16mm 14mm 18mm;
            @bottom-left { content: "Smart Trip Planner · {!! $footerTitle !!}"; font: 8.5pt system-ui, sans-serif; color: #5b6660; }
            @bottom-right { content: "Page " counter(page) " of " counter(pages); font: 8.5pt system-ui, sans-serif; color: #5b6660; }
        }
        * { box-sizing: border-box; }
        body { margin: 0; font: 10.5pt/1.45 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; color: #1f2a26; background: #fff; }
        .sheet { max-width: 190mm; margin: 0 auto; padding: 18px 20px 40px; }
        .toolbar { display: flex; gap: 12px; align-items: center; justify-content: flex-end; margin-bottom: 14px; }
        .toolbar button, .toolbar a { font: inherit; padding: 7px 14px; border-radius: 6px; border: 1px solid #167c68; background: #167c68; color: #fff; cursor: pointer; text-decoration: none; }
        .toolbar a { background: #fff; color: #167c68; }
        header.brand { display: flex; justify-content: space-between; align-items: flex-end; border-bottom: 3px solid #167c68; padding-bottom: 10px; margin-bottom: 14px; }
        .brand-name { display: flex; align-items: center; gap: 8px; font-size: 13pt; color: #167c68; }
        .brand-name svg { width: 26px; height: 26px; }
        .brand-name strong { font-weight: 700; }
        .doc-meta { text-align: right; font-size: 9pt; color: #5b6660; }
        h1 { font-size: 19pt; margin: 0 0 4px; }
        h2 { font-size: 13pt; margin: 18px 0 8px; color: #13493e; }
        h3 { font-size: 11.5pt; margin: 0; }
        .lede { color: #3d4a44; margin: 0 0 12px; }
        .summary { display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px 16px; padding: 10px 12px; background: #f3f7f5; border: 1px solid #d9e4df; border-radius: 6px; }
        .summary div { min-width: 0; }
        .summary dt { font-size: 8.5pt; text-transform: uppercase; letter-spacing: .04em; color: #5b6660; }
        .summary dd { margin: 2px 0 0; font-weight: 600; }
        .costs { width: 100%; border-collapse: collapse; margin-top: 6px; }
        .costs th, .costs td { text-align: left; padding: 5px 6px; border-bottom: 1px solid #e3e8e5; vertical-align: top; }
        .costs td.num, .costs th.num { text-align: right; white-space: nowrap; }
        .day { break-inside: avoid-page; page-break-inside: avoid; border: 1px solid #d9e4df; border-radius: 6px; padding: 10px 12px; margin: 0 0 12px; }
        .day-head { display: flex; justify-content: space-between; gap: 12px; align-items: baseline; border-bottom: 1px solid #e3e8e5; padding-bottom: 6px; margin-bottom: 6px; }
        .day-kicker { font-size: 8.5pt; text-transform: uppercase; letter-spacing: .05em; color: #167c68; font-weight: 700; }
        .day-cost { font-weight: 700; white-space: nowrap; }
        .facts { display: flex; flex-wrap: wrap; gap: 4px 14px; font-size: 9.5pt; color: #3d4a44; margin: 4px 0 6px; padding: 0; list-style: none; }
        table.stops { width: 100%; border-collapse: collapse; font-size: 9.5pt; }
        table.stops th { text-align: left; font-size: 8.5pt; color: #5b6660; font-weight: 600; border-bottom: 1px solid #d9e4df; padding: 4px; }
        table.stops td { padding: 5px 4px; border-bottom: 1px solid #eef2f0; vertical-align: top; }
        table.stops tr { break-inside: avoid; }
        .num { text-align: right; }
        .muted { color: #5b6660; font-size: 9pt; }
        .note { font-size: 9pt; color: #3d4a44; margin: 3px 0 0; }
        .package { border-left: 4px solid #b66b22; background: #fbf6f0; padding: 8px 12px; margin: 10px 0; }
        .package ul { margin: 4px 0 0; padding-left: 18px; }
        .attribution { font-size: 8.5pt; color: #5b6660; border-top: 1px solid #d9e4df; margin-top: 18px; padding-top: 8px; }
        .page-break { break-before: page; page-break-before: always; }
        @media print {
            .toolbar { display: none; }
            .sheet { padding: 0; max-width: none; }
            a { color: inherit; text-decoration: none; }
            h2 { break-after: avoid; }
        }
    </style>
</head>
<body>
<main class="sheet">
    <div class="toolbar">
        <a href="{{ route('traveler.itineraries.show', [$trip, $version->id]) }}">Back to itinerary</a>
        <button type="button" onclick="window.print()">Print or save as PDF</button>
    </div>

    <header class="brand">
        <div class="brand-name">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 6V3h6v3" /><rect x="5" y="6" width="14" height="14" rx="2" fill="currentColor" stroke="none" /><path d="M9 9v8M15 9v8" stroke="#fff" stroke-width="1.5" /><path d="M8 20v1M16 20v1" stroke-width="2.4" /></svg>
            <span>Smart <strong>Trip Planner</strong></span>
        </div>
        <div class="doc-meta">{{ $status }} · version {{ $version->version_number }}<br>Generated {{ now($timezone)->format('M j, Y H:i') }} ({{ $timezone }})</div>
    </header>

    <h1>{{ $trip->title }}</h1>
    <p class="lede">
        {{ $isTrek ? (($route['type'] ?? 'trek') === 'hike' ? 'Hiking' : 'Trekking').' itinerary' : 'Sightseeing itinerary' }}
        · {{ $isTrek ? ($route['name'] ?? $trip->trekkingRoute?->name) : ($destinations->implode(', ') ?: 'Destinations not set') }}
    </p>

    <dl class="summary" aria-label="Trip summary">
        <div><dt>{{ $isTrek ? 'Route' : 'Destination' }}</dt><dd>{{ $isTrek ? ($route['name'] ?? '—') : ($destinations->implode(', ') ?: '—') }}</dd></div>
        <div><dt>Dates</dt><dd>{{ $trip->start_date?->format('M j') }} – {{ $trip->end_date?->format('M j, Y') }}</dd></div>
        <div><dt>Duration</dt><dd>{{ $dayCount }} {{ $dayCount === 1 ? 'day' : 'days' }}</dd></div>
        <div><dt>Travellers</dt><dd>{{ $trip->traveler_count }}{{ $trip->traveler_type ? ' · '.ucfirst($trip->traveler_type) : '' }}</dd></div>
        <div><dt>Trip budget</dt><dd>{{ $trip->budget_amount !== null ? $trip->budget_currency.' '.number_format((float) $trip->budget_amount, 2).' ('.$trip->budget_flexibility.')' : 'Not set' }}</dd></div>
        <div><dt>{{ $isTrek ? 'Walking and transfers' : 'Travel' }}</dt><dd>{{ $isTrek ? round($version->total_travel_minutes / 60, 1).' h' : $version->total_travel_minutes.' min' }}@if((float) $version->total_distance_km > 0) · {{ number_format((float) $version->total_distance_km, 1) }} km @endif</dd></div>
        @if($isTrek)
            <div><dt>Difficulty</dt><dd>{{ ucfirst($route['difficulty'] ?? 'not graded') }}</dd></div>
            <div><dt>Highest point</dt><dd>{{ !empty($route['max_altitude_m']) ? number_format($route['max_altitude_m']).' m' : '—' }}</dd></div>
            <div><dt>Permits</dt><dd>{{ $route['permits'] ?? '—' }}</dd></div>
        @endif
    </dl>

    <h2>Budget summary</h2>
    <table class="costs">
        <tbody>
        @if($isTrek)
            <tr><th scope="row">Estimated independent cost</th><td class="num">Not estimated</td><td class="muted">Permits, lodges, food, guides, porters and transport to the trailhead are extra.</td></tr>
            <tr><th scope="row">Published package price (reference)</th><td class="num">{{ $package && $package['price'] !== null ? $package['currency'].' '.number_format((float) $package['price'], 2).' per person' : 'No verified package' }}</td><td class="muted">@if($package && $package['price'] !== null && (int) ($presentation['travelers'] ?? $trip->traveler_count) > 1){{ $package['currency'] }} {{ number_format((float) $package['price'] * (int) ($presentation['travelers'] ?? $trip->traveler_count), 2) }} for {{ (int) ($presentation['travelers'] ?? $trip->traveler_count) }} travellers. @endif Shown in its published currency; not converted and not added to the estimate.</td></tr>
        @else
            @foreach($totals as $category => $total)
                <tr><th scope="row">{{ ['entrance_fee' => 'Admissions', 'local_transport' => 'Local transport', 'intercity_transport' => 'Intercity transport'][$category] ?? ucfirst(str_replace('_', ' ', $category)) }}</th><td class="num">{{ $money($total) }}</td><td></td></tr>
            @endforeach
            <tr><th scope="row">Estimated total</th><td class="num"><strong>{{ $money($version->total_estimated_cost) }}</strong></td><td class="muted">Admissions and transport only. Lodging and meals are not included.</td></tr>
        @endif
            <tr><th scope="row">Actual expenses</th><td class="num">Recorded separately</td><td class="muted">See the trip's expenses page for what was actually spent.</td></tr>
        </tbody>
    </table>

    @if($isTrek && $package)
        <div class="package">
            <h3>Published package: {{ $package['name'] }}</h3>
            <p class="note">{{ $package['source_name'] }}@if($package['basis']) · {{ $package['basis'] }}@endif. If you book this package, its included items are already paid for; do not record them again as expenses.</p>
            @if(!empty($package['inclusions']))<p class="note"><strong>Included:</strong></p><ul>@foreach($package['inclusions'] as $item)<li>{{ $item }}</li>@endforeach</ul>@endif
            @if(!empty($package['exclusions']))<p class="note"><strong>Not included:</strong></p><ul>@foreach($package['exclusions'] as $item)<li>{{ $item }}</li>@endforeach</ul>@endif
        </div>
    @endif

    <h2 class="page-break">Day-by-day plan</h2>
    @foreach($days as $day)
        @php
            $dayStops = collect($stops->get($day->id, []));
            $dayRoutes = collect($routes->get($day->id, []));
            $plan = $presentation['days'][$day->itinerary_date] ?? [];
        @endphp
        <section class="day" data-print-day="{{ $day->day_number }}">
            <div class="day-head">
                <div>
                    <span class="day-kicker">Day {{ $day->day_number }} · {{ CarbonImmutable::parse($day->itinerary_date)->format('l, M j, Y') }}</span>
                    <h3>{{ $day->title }}</h3>
                </div>
                <span class="day-cost">{{ $isTrek ? 'Cost not estimated' : $money($day->estimated_cost) }}</span>
            </div>
            @if($isTrek)
                <ul class="facts">
                    <li>{{ $day->day_type === 'trek_stage' ? 'Trek day' : 'Rest day' }}</li>
                    @if($dayRoutes->isNotEmpty())<li>About {{ round($dayRoutes->sum('duration_minutes') / 60, 1) }} h walking and transfers</li>@endif
                    @if($dayRoutes->sum('distance_km') > 0)<li>{{ round($dayRoutes->sum('distance_km'), 1) }} km mapped</li>@endif
                    @if(!empty($plan['max_altitude_m']))<li>Highest about {{ number_format($plan['max_altitude_m']) }} m</li>@endif
                    @if(!empty($plan['overnight']))<li>Overnight {{ $plan['overnight'] }}@if(!empty($plan['overnight_altitude_m'])) ({{ number_format($plan['overnight_altitude_m']) }} m)@endif</li>@endif
                    <li>Lodging: {{ $plan['accommodation'] ?? null ?: 'not recorded' }}</li>
                    <li>Meals: {{ $plan['meals'] ?? null ?: 'not recorded' }}</li>
                </ul>
                <table class="stops">
                    <thead><tr><th>#</th><th>Start → end</th><th>Mode</th><th class="num">Time</th><th class="num">Distance</th><th>Notes</th></tr></thead>
                    <tbody>
                    @foreach($dayStops as $stop)
                        @php($incoming = $dayRoutes->firstWhere('to_stop_id', $stop->id))
                        @if($stop->stop_type === 'rest')
                            <tr><td>{{ $stop->stop_order }}</td><td colspan="5">{{ $stop->title_override }}@if($stop->notes)<p class="note">{{ $stop->notes }}</p>@endif</td></tr>
                        @elseif($incoming)
                            <tr>
                                <td>{{ $stop->stop_order }}</td>
                                <td>{{ $incoming->origin }} → {{ $incoming->target }}</td>
                                <td>{{ $incoming->segment_type === 'trek_stage' ? 'Walk' : ucfirst($incoming->routing_profile === 'driving' ? 'jeep/bus' : (string) $incoming->routing_profile) }}</td>
                                <td class="num">{{ $time($stop->planned_departure, $day->itinerary_date) }} · {{ intdiv((int) $incoming->duration_minutes, 60) }}h{{ sprintf('%02d', (int) $incoming->duration_minutes % 60) }}</td>
                                <td class="num">{{ $incoming->distance_km ? round($incoming->distance_km, 1).' km' : 'not mapped' }}</td>
                                <td>{{ $stop->notes }}</td>
                            </tr>
                        @endif
                    @endforeach
                    </tbody>
                </table>
            @else
                <ul class="facts">
                    <li>Available {{ substr($day->start_time ?? '', 0, 5) }}–{{ substr($day->end_time ?? '', 0, 5) }}</li>
                    <li>{{ round($dayRoutes->sum('distance_km'), 1) }} km · {{ round($dayRoutes->sum('duration_minutes')) }} min travel by {{ $run?->input_snapshot['mode']['label'] ?? 'saved transport mode' }}</li>
                    <li>{{ $dayStops->where('stop_type', 'attraction')->sum('visit_duration_minutes') }} min visiting</li>
                    @if($day->day_type !== 'rest')<li>Overnight base: {{ $day->title }} (lodging and meals arranged by you)</li>@endif
                </ul>
                <table class="stops">
                    <thead><tr><th>#</th><th>Stop</th><th>Arrive</th><th>Leave</th><th class="num">Visit</th><th>Travel from previous</th><th class="num">Entry fee</th></tr></thead>
                    <tbody>
                    @foreach($dayStops as $stop)
                        @php($incoming = $dayRoutes->firstWhere('to_stop_id', $stop->id))
                        @php($place = $attractions->get($stop->attraction_id))
                        <tr>
                            <td>{{ $stop->stop_order }}</td>
                            <td><strong>{{ $stop->title_override ?? ucfirst($stop->stop_type) }}</strong>
                                @if($place?->description)<p class="note">{{ \Illuminate\Support\Str::limit($place->description, 160) }}</p>@endif
                                @if($stop->stop_type === 'attraction' && filled($stop->notes))<p class="note">Unverified details: {{ $stop->notes }}</p>@endif
                            </td>
                            <td>{{ $time($stop->planned_arrival, $day->itinerary_date) }}</td>
                            <td>{{ $time($stop->planned_departure, $day->itinerary_date) }}</td>
                            <td class="num">{{ $stop->stop_type === 'attraction' ? $stop->visit_duration_minutes.' min' : '' }}</td>
                            <td>@if($incoming){{ $incoming->distance_km }} km · {{ round((float) $incoming->duration_minutes) }} min · {{ $run?->input_snapshot['mode']['label'] ?? 'Transport' }} · {{ $money($incoming->estimated_cost) }}@endif</td>
                            <td class="num">{{ $stop->stop_type === 'attraction' ? ($stop->estimated_cost === null ? 'Unknown' : $money($stop->estimated_cost)) : '' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @endif
        </section>
    @endforeach

    <table class="costs" aria-label="Daily costs">
        <thead><tr><th>Day</th><th>Date</th><th class="num">{{ $isTrek ? 'Estimated cost' : 'Estimated cost ('.$currency.')' }}</th></tr></thead>
        <tbody>
        @foreach($days as $day)
            <tr><td>Day {{ $day->day_number }}</td><td>{{ CarbonImmutable::parse($day->itinerary_date)->format('M j') }}</td><td class="num">{{ $isTrek ? 'Not estimated' : $money($day->estimated_cost) }}</td></tr>
        @endforeach
            <tr><th>Total</th><td></td><th class="num">{{ $isTrek ? 'Not estimated' : $money($version->total_estimated_cost) }}</th></tr>
        </tbody>
    </table>

    @if($assumptions = ($run?->diagnostics['assumptions'] ?? []))
        <h2>Planning notes</h2>
        <ul>@foreach($assumptions as $assumption)<li class="note">{{ $assumption }}</li>@endforeach</ul>
    @endif

    <footer class="attribution">
        <p><strong>Sources.</strong>
            @if($isTrek)
                Route stages: {{ $route['source_name'] ?? 'typical published itinerary (unverified)' }}@if(!empty($route['source_url'])) ({{ $route['source_url'] }})@endif.
                @if($package) Package details: {{ $package['source_name'] }}@if($package['source_url']) ({{ $package['source_url'] }})@endif, checked by an administrator{{ $package['verified_at'] ? ' on '.$package['verified_at'] : '' }}. @endif
            @else
                Attractions: Smart Trip Planner catalog{{ $sources->isNotEmpty() ? ' ('.$sources->take(5)->implode('; ').')' : '' }}.
                @if($provider) Travel times: {{ strtoupper($provider['provider'] ?? '') }} {{ $provider['profile'] ?? '' }}, calculated {{ isset($provider['retrieved_at']) ? CarbonImmutable::parse($provider['retrieved_at'])->setTimezone($timezone)->format('M j, Y') : '' }}. @endif
            @endif
            Map data © OpenStreetMap contributors. Times, prices and conditions change; confirm them locally before you travel.
        </p>
    </footer>
</main>
</body>
</html>
