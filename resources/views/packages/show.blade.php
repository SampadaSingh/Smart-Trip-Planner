@extends(auth()->check() ? (auth()->user()->hasRole('admin') ? 'layouts.admin' : 'layouts.traveler') : 'layouts.marketing')
@section('title', $package->name.' | Smart Trip Planner')
@section('content')
@php
    $duration = $package->duration_days ? $package->duration_days.' '.Str::plural('day', $package->duration_days).($package->duration_nights ? ', '.$package->duration_nights.' '.Str::plural('night', $package->duration_nights) : '') : null;
    $walked = $package->days->sum('distance_km');
    $complete = $package->days->isNotEmpty() && $package->days->every(fn ($day) => $day->distance_km !== null);
    $places = $package->days->pluck('to_name')->filter()->unique()->values();
    $activities = $package->days->pluck('activity')->filter()->unique()->values();
    $tabs = ['overview' => 'Overview'] + ($route ? ['map' => 'Map'] : []) + ['inclusions' => 'Inclusions', 'information' => 'Details'];
@endphp
<article @class(['packages-page detail-page', 'treks-page' => $route, 'site-container geographic-page' => !auth()->check()])>
    <div class="detail-media">
        <header class="detail-head">
            <a class="detail-back" href="{{ route('packages.index') }}" aria-label="Back to treks and packages" title="Treks and packages"><x-planner-icon name="back" /></a>
            <div>
                <h1>{{ $package->name }}</h1>
                <p>{{ $package->typeLabel() }}@if($package->region) · {{ $package->region }}@endif</p>
            </div>
        </header>
        <x-detail.gallery :photos="$photos" :label="'Photos of '.$package->name" />
    </div>

    <aside class="detail-side" id="pricing" aria-label="Price and key facts">
        <div class="booking">
            @if($price)
                <p class="booking-lead">{{ $price['lead'] }}</p>
                <p class="booking-price">{{ $price['text'] }}</p>
                <p class="booking-lead">{{ $package->price_basis ?? 'per person' }}</p>
                @if($price['note'])<p class="field-hint">{{ $price['note'] }}</p>@endif
                @if($visitor === 'foreigner' && $package->price_valid_until)<p class="field-hint">Offer until {{ $package->price_valid_until->format('j M Y') }}</p>@endif
            @elseif($visitor)
                <p class="booking-lead">{{ $visitor === 'nepali' ? 'Local rate not available. Ask the operator.' : 'Price not listed' }}</p>
            @endif
            @include('packages.partials.visitor')
            @if($price && $visitor === 'foreigner')@include('packages.partials.currency')@endif
            <div class="booking-actions">
                @if($route)
                    @if($traveler)
                        <form method="POST" action="{{ route('treks.plan', $route) }}">@csrf<button class="button button-primary" type="submit">Plan this {{ $route->isHike() ? 'hike' : 'trek' }}</button></form>
                    @elseif(! auth()->check())
                        <a class="button button-primary" href="{{ route('register') }}">Sign up to plan this {{ $route->isHike() ? 'hike' : 'trek' }}</a>
                    @endif
                @endif
                @if($traveler)
                    <form method="POST" action="{{ $saved ? route('packages.unsave', $package) : route('packages.save', $package) }}">
                        @csrf @if($saved) @method('DELETE') @endif
                        <button class="button button-secondary" type="submit"><x-planner-icon name="bookmark" />{{ $saved ? 'Remove from saved' : 'Save package' }}</button>
                    </form>
                @endif
            </div>
            <p class="field-hint">No booking or payment here.</p>
        </div>
        <x-detail.facts :facts="[
            ['pin', 'Destination', $package->region ?? $route?->region],
            ['clock', 'Duration', $duration],
            ['route', 'Start and end', $package->start_name ? $package->start_name.' → '.$package->end_name : null],
            ['mountain', 'Difficulty', $package->difficultyText()],
            ['altitude', 'Highest point', $package->max_altitude_m ? number_format($package->max_altitude_m).' m' : null],
            ['map', 'Distance', $complete ? '~'.round($walked).' km' : ($route?->total_distance_km ? '~'.round($route->total_distance_km).' km mapped walking' : null)],
            ['sun', 'Best season', $package->best_season ?? $route?->season_notes],
            ['users', 'Group size', $package->group_size],
        ]" />
    </aside>

    <div class="detail-body">
        <x-detail.tabs :tabs="$tabs" :label="'About '.$package->name" />
        <div role="tabpanel" id="overview" aria-labelledby="overview-tab" tabindex="0">
            @if($package->description)<p class="detail-text">{{ $package->description }}</p>@endif
            <div class="split">
                @if($places->isNotEmpty())
                    <div><h2><x-planner-icon name="pin" />Places covered</h2><ul class="chips">@foreach($places as $place)<li>{{ $place }}</li>@endforeach</ul></div>
                @endif
                @if($activities->isNotEmpty())
                    <div><h2><x-planner-icon name="compass" />Activities</h2><ul class="chips">@foreach($activities as $activity)<li>{{ $activity }}</li>@endforeach</ul></div>
                @endif
            </div>
        </div>
        @if($route)
            <div role="tabpanel" id="map" aria-labelledby="map-tab" hidden="until-found">
                <h2>The route we plan with</h2>
                <p class="field-hint">{{ $route->name }}: {{ $route->dayCount() }} {{ Str::plural('day', $route->dayCount()) }}, {{ $route->start_name }} → {{ $route->end_name }}. Its days can differ from the operator's itinerary.</p>
                @include('treks.partials.map')
                <details class="more">
                    <summary>Route stages</summary>
                    @include('treks.partials.stages', ['days' => $routeDays])
                </details>
            </div>
        @endif
        <div role="tabpanel" id="inclusions" aria-labelledby="inclusions-tab" tabindex="0" hidden="until-found">
            @if($visitor === 'nepali')<p class="field-hint">These are the operator's foreign visitor terms. A local booking may differ, for example on airport pick-up and Kathmandu hotel nights.</p>@endif
            <div class="inclusion-columns">
                @foreach([['Included', 'check', $package->inclusions], ['Not included', 'minus', $package->exclusions]] as [$title, $icon, $items])
                    <div>
                        <h2>{{ $title }}</h2>
                        <ul class="check-list check-list-{{ $icon }}">@forelse($items ?? [] as $item)<li><x-planner-icon :name="$icon" /><span>{{ $item }}</span></li>@empty<li><span>Not listed</span></li>@endforelse</ul>
                    </div>
                @endforeach
            </div>
        </div>
        <div role="tabpanel" id="information" aria-labelledby="information-tab" tabindex="0" hidden="until-found">
            <x-detail.facts class="facts-text" :facts="[
                ['bed', 'Accommodation', $package->accommodation_summary],
                ['utensils', 'Meals', $package->meals_summary],
                ['bus', 'Transport', $package->transport_summary ?? $route?->access_notes],
                ['shield', 'Permits', $package->permit_notes ?? $route?->permit_notes],
            ]" />
            @if($package->sourceText())<p class="package-source">{{ $package->sourceText() }}</p>@endif
        </div>
    </div>

    <x-detail.plan :count="$package->days->count()">
        @if($package->groupedDaysNote())<p class="field-hint" data-grouped-days>{{ $package->groupedDaysNote() }}</p>@endif
        <ol class="day-list">
            @foreach($package->days as $day)
                @php
                    $absent = array_diff($day->missingLabels(), ['elevation gain', 'elevation loss']);
                    // A repeated day number shows its photo once, with the first of those days.
                    $photo = $package->days->firstWhere('day_number', $day->day_number)->is($day) ? ($dayImages[$day->day_number] ?? collect())->first() : null;
                @endphp
                <li>
                    <details @if($loop->count === 1) open @endif>
                        <summary>
                            @if($photo)<img src="{{ $photo->thumbnail_url ?? $photo->image_url }}" alt="" width="60" height="60" loading="lazy" decoding="async" referrerpolicy="no-referrer">@endif
                            <span class="day-text">
                                <span class="day-number">Day {{ $day->day_number }}</span>
                                <span class="day-title">{{ $day->title ?? $day->route_text ?? 'Itinerary' }}</span>
                                <span class="day-meta">
                                    @if($day->duration_text)<span><x-planner-icon name="clock" />{{ $day->duration_text }}</span>@endif
                                    @if($day->distance_text)<span><x-planner-icon name="map" />{{ $day->distance_text }}</span>@endif
                                    @if($day->altitude_m)<span><x-planner-icon name="altitude" />{{ number_format($day->altitude_m) }} m</span>@endif
                                </span>
                            </span>
                        </summary>
                        <div class="day-body">
                            @if($day->route_text)<p class="day-line"><x-planner-icon name="route" /><span><span class="sr-only">Route: </span>{{ $day->route_text }}</span></p>@endif
                            @if($day->activity)<p class="day-line"><x-planner-icon name="compass" /><span><span class="sr-only">Activity: </span>{{ $day->activity }}</span></p>@endif
                            @if($day->description)<p>{{ $day->description }}</p>@endif
                            @if($day->accommodation)<p class="day-line"><x-planner-icon name="bed" /><span>Stay: {{ $day->accommodation }}</span></p>@endif
                            @if($day->meals)<p class="day-line"><x-planner-icon name="utensils" /><span>Meals: {{ $day->meals }}</span></p>@endif
                            @if($absent)<p class="field-hint" data-missing-day>Not listed: {{ implode(', ', $absent) }}.</p>@endif
                            @if($photo)<p class="day-credit">@include('packages.partials.credit', ['image' => $photo])</p>@endif
                        </div>
                    </details>
                </li>
            @endforeach
        </ol>
    </x-detail.plan>
</article>
@endsection
