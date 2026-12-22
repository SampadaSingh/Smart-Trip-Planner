@extends(auth()->check() ? (auth()->user()->hasRole('admin') ? 'layouts.admin' : 'layouts.traveler') : 'layouts.marketing')
@section('title', $route->name.' | Smart Trip Planner')
@section('content')
<article @class(['treks-page trek-detail-page', 'site-container geographic-page' => !auth()->check()])>
    <a class="text-link" href="{{ route('treks.index') }}">← All treks &amp; hikes</a>
    <header class="workspace-welcome mt-6">
        <div>
            <p class="eyebrow">{{ $route->isHike() ? 'Day hike' : 'Trek' }} · {{ $route->region }}</p>
            <h1>{{ $route->name }}</h1>
            <p>{{ $route->description }}</p>
            <div class="mt-3 flex flex-wrap gap-2 text-xs">
                <span class="rounded bg-slate-100 px-2 py-1">{{ $route->dayCount() }} {{ Str::plural('day', $route->dayCount()) }}</span>
                <span class="rounded bg-slate-100 px-2 py-1">Difficulty: {{ ucfirst($route->difficulty ?? 'moderate') }}</span>
                @if($route->max_altitude_m)<span class="rounded bg-slate-100 px-2 py-1">Max altitude {{ number_format($route->max_altitude_m) }} m</span>@endif
                @if($route->total_distance_km)<span class="rounded bg-slate-100 px-2 py-1">~{{ round($route->total_distance_km) }} km of mapped walking path</span>@endif
                <span class="rounded bg-amber-100 px-2 py-1 text-amber-900">Unverified route facts</span>
            </div>
        </div>
        @auth
            @if(auth()->user()->hasRole('traveler'))
                <form method="POST" action="{{ route('treks.plan', $route) }}">@csrf<button class="button button-primary" type="submit">Plan this {{ $route->isHike() ? 'hike' : 'trek' }}</button></form>
            @endif
        @else
            <a class="button button-primary" href="{{ route('register') }}">Sign up to plan this {{ $route->isHike() ? 'hike' : 'trek' }}</a>
        @endauth
    </header>
    <div class="discovery-layout">
        <div>
            <dl class="place-facts">
                <div><dt>Start → finish</dt><dd>{{ $route->start_name }} → {{ $route->end_name }}</dd></div>
                <div><dt>Permits</dt><dd>{{ $route->permit_notes ?? 'Unknown' }}</dd></div>
                <div><dt>Best season</dt><dd>{{ $route->season_notes ?? 'Unknown' }}</dd></div>
                <div><dt>Getting there</dt><dd>{{ $route->access_notes ?? 'Unknown' }}</dd></div>
            </dl>
            @if($packages->isNotEmpty())
                <p class="mb-3 text-sm">Published packages on this route: @foreach($packages as $package)<a class="text-link" href="{{ route('packages.show', $package) }}">{{ $package->name }}</a>@if(! $loop->last), @endif @endforeach</p>
            @endif
            <h2 class="mb-3 text-lg font-semibold">Day by day</h2>
            <ol class="m-0 grid list-none gap-3 p-0">
                @foreach($days as $day => $stages)
                    <li class="rounded border border-slate-200 p-3">
                        <strong>Day {{ $day }}</strong>
                        @foreach($stages as $stage)
                            <p class="mt-1 text-sm">
                                @if($stage->travel_mode === 'rest')
                                    Rest / acclimatisation at {{ $stage->to_name }}
                                @else
                                    {{ $stage->from_name }} → {{ $stage->to_name }}
                                    @php
                                        $bits = [match($stage->travel_mode) { 'jeep' => 'by jeep/bus', 'flight' => 'by flight', default => 'walk' }];
                                        if ($stage->walking_duration_minutes) { $bits[] = '~'.intdiv($stage->walking_duration_minutes, 60).'h'.($stage->walking_duration_minutes % 60 ? sprintf('%02d', $stage->walking_duration_minutes % 60) : ''); }
                                        if ($stage->distance_km) { $bits[] = round($stage->distance_km, 1).' km mapped'; } elseif ($stage->travel_mode === 'walk') { $bits[] = 'path not mapped, straight line shown'; }
                                    @endphp
                                    <span class="field-hint">({{ implode(', ', $bits) }})</span>
                                @endif
                            </p>
                            @if($stage->stage_notes)<p class="field-hint text-xs">{{ $stage->stage_notes }}</p>@endif
                            @php($mapStage = collect($mapConfig['trek']['stages'])->firstWhere('id', $stage->id))
                            @if(!empty($mapStage['via']))<p class="trek-via-stops">Via {{ implode(' → ', $mapStage['via']) }}</p>@endif
                            <button type="button" class="text-link trek-stage-focus" data-trek-stage="{{ $stage->id }}">Show on map · Stop {{ $mapStage['from_stop'] }} → {{ $mapStage['to_stop'] }}</button>
                        @endforeach
                        @php($last = $stages->last())
                        @if($last->overnight_altitude_m)<p class="field-hint text-xs">Overnight {{ $last->to_name }} · {{ number_format($last->overnight_altitude_m) }} m</p>@endif
                    </li>
                @endforeach
            </ol>
        </div>
        <aside class="trek-map-panel" aria-label="Itinerary stops map">
            <div class="trek-map-heading"><h2>Walking trail &amp; itinerary stops</h2><p>Numbered markers are itinerary stops. Small dots follow the mapped walking trail; hover for distance along the path.</p></div>
            <x-maps.interactive-map :config="$mapConfig" />
            <ol class="trek-map-stop-list" aria-label="All itinerary stops">
                @foreach($mapConfig['trek']['stops'] as $stop)
                    <li><strong>{{ $stop['number'] }}. {{ $stop['name'] }}</strong><span>Day {{ $stop['day'] }} · {{ $stop['kind'] }}</span></li>
                @endforeach
            </ol>
        </aside>
    </div>
    <p class="source-note">{{ $route->source_name }}. Paths © OpenStreetMap contributors (ODbL). Dashed lines are straight-line estimates, not walkable paths.</p>
</article>
@endsection
