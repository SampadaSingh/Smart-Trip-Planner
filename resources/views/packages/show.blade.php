@extends(auth()->check() ? (auth()->user()->hasRole('admin') ? 'layouts.admin' : 'layouts.traveler') : 'layouts.marketing')
@section('title', $package->name.' | Smart Trip Planner')
@section('content')
@php
    $stated = fn ($value) => filled($value) ? $value : 'Not listed';
    $main = $gallery->first();
@endphp
<article @class(['packages-page package-detail', 'site-container geographic-page' => !auth()->check()])>
    <a class="text-link" href="{{ route('packages.index') }}">← Treks &amp; packages</a>
    <header class="package-head">
        <div>
            <p class="eyebrow">{{ $package->typeLabel() }}@if($package->region) · {{ $package->region }}@endif</p>
            <h1>{{ $package->name }}</h1>
            @if($package->description)<p>{{ $package->description }}</p>@endif
        </div>
        <div class="package-price">
            @if($price)
                <span>{{ $price['lead'] }}</span><strong>{{ $price['text'] }}</strong><span>{{ $package->price_basis ?? 'per person' }}</span>
                @if($price['note'])<small>{{ $price['note'] }}</small>@endif
                @if($visitor === 'foreigner' && $package->price_valid_until)<small>Offer until {{ $package->price_valid_until->format('j M Y') }}</small>@endif
            @else
                @if($visitor)<span>{{ $visitor === 'nepali' ? 'Local rate not available. Ask the operator.' : 'Price not listed' }}</span>@endif
            @endif
            @include('packages.partials.visitor')
            @if($price && $visitor === 'foreigner')@include('packages.partials.currency')@endif
            @if($route)
                @if($traveler)
                    <form method="POST" action="{{ route('treks.plan', $route) }}">@csrf<button class="button button-primary button-small" type="submit">Plan this {{ $route->isHike() ? 'hike' : 'trek' }}</button></form>
                @elseif(! auth()->check())
                    <a class="button button-primary button-small" href="{{ route('register') }}">Sign up to plan this {{ $route->isHike() ? 'hike' : 'trek' }}</a>
                @endif
            @endif
            @if($traveler)
                <form method="POST" action="{{ $saved ? route('packages.unsave', $package) : route('packages.save', $package) }}">
                    @csrf @if($saved) @method('DELETE') @endif
                    <button class="button button-secondary button-small" type="submit">{{ $saved ? 'Remove from saved' : 'Save package' }}</button>
                </form>
            @endif
        </div>
    </header>

    @if($main)
        <section class="package-gallery" aria-label="Photos">
            @foreach($gallery as $image)
                <figure>
                    <a href="{{ $image->image_url }}" target="_blank" rel="noopener noreferrer nofollow"><img src="{{ $loop->first ? $image->image_url : ($image->thumbnail_url ?? $image->image_url) }}" alt="{{ $image->alt_text ?? $image->caption ?? $package->name }}" loading="{{ $loop->first ? 'eager' : 'lazy' }}" decoding="async" referrerpolicy="no-referrer"></a>
                    <figcaption>@if($image->caption)<span>{{ $image->caption }}</span>@endif<small>@include('packages.partials.credit', ['image' => $image])</small></figcaption>
                </figure>
            @endforeach
        </section>
    @endif

    @php
        $distance = $package->days->sum('distance_km');
        $complete = $package->days->isNotEmpty() && $package->days->every(fn ($day) => $day->distance_km !== null);
    @endphp
    @include('packages.partials.facts', ['facts' => [
        'Duration' => $package->duration_days ? $package->duration_days.' '.Str::plural('day', $package->duration_days).($package->duration_nights ? ', '.$package->duration_nights.' '.Str::plural('night', $package->duration_nights) : '') : null,
        'Region' => $package->region ?? $route?->region,
        'Route' => $package->start_name ? $package->start_name.' → '.$package->end_name : null,
        'Difficulty' => $package->difficultyText(),
        'Highest point' => $package->max_altitude_m ? number_format($package->max_altitude_m).' m' : null,
        'Distance' => $complete ? '~'.round($distance).' km' : ($route?->total_distance_km ? '~'.round($route->total_distance_km).' km mapped walking' : null),
        'Best season' => $package->best_season ?? $route?->season_notes,
        'Accommodation' => $package->accommodation_summary,
        'Meals' => $package->meals_summary,
        'Transport' => $package->transport_summary ?? $route?->access_notes,
        'Permits' => $package->permit_notes ?? $route?->permit_notes,
    ]])

    @if($route)
        <section class="treks-page trek-detail-page" aria-label="Route map">
            <h2>The route we plan with</h2>
            <p class="field-hint">{{ $route->name }}: {{ $route->dayCount() }} {{ Str::plural('day', $route->dayCount()) }}, {{ $route->start_name }} → {{ $route->end_name }}. Its days can differ from the operator's itinerary below.</p>
            <div class="discovery-layout">
                <div>@include('treks.partials.stages', ['heading' => 'Route stages', 'days' => $routeDays])</div>
                @include('treks.partials.map')
            </div>
        </section>
    @endif

    <section>
        <h2>Day by day</h2>
        @if($package->groupedDaysNote())<p class="field-hint" data-grouped-days>{{ $package->groupedDaysNote() }}</p>@endif
        <ol class="package-days">
            @foreach($package->days as $day)
                @php
                    $facts = array_filter([$day->activity, $day->distance_text, $day->duration_text, $day->altitude_m ? number_format($day->altitude_m).' m' : null]);
                    $absent = array_diff($day->missingLabels(), ['elevation gain', 'elevation loss']);
                    // A repeated day number shows its photo once, with the first of those days.
                    $photo = $package->days->firstWhere('day_number', $day->day_number)->is($day) ? ($dayImages[$day->day_number] ?? collect())->first() : null;
                @endphp
                <li>
                    <div>
                        <span class="package-day-number">Day {{ $day->day_number }}</span>
                        @if($day->title)<h3>{{ $day->title }}</h3>@endif
                        @if($day->route_text)<p class="package-day-route">{{ $day->route_text }}</p>@endif
                        @if($facts)<p class="package-day-facts">{{ implode(' · ', $facts) }}</p>@endif
                        @if($day->description)<p>{{ $day->description }}</p>@endif
                        @if($day->accommodation || $day->meals)<p class="field-hint">@if($day->accommodation)Stay: {{ $day->accommodation }}@endif @if($day->accommodation && $day->meals) · @endif @if($day->meals)Meals: {{ $day->meals }}@endif</p>@endif
                        @if($absent)<p class="field-hint" data-missing-day>Not listed: {{ implode(', ', $absent) }}.</p>@endif
                    </div>
                    @if($photo)
                        <figure>
                            <img src="{{ $photo->thumbnail_url ?? $photo->image_url }}" alt="{{ $photo->alt_text ?? $photo->caption ?? '' }}" loading="lazy" decoding="async" referrerpolicy="no-referrer">
                            <figcaption><small>@include('packages.partials.credit', ['image' => $photo])</small></figcaption>
                        </figure>
                    @endif
                </li>
            @endforeach
        </ol>
    </section>

    @if($visitor === 'nepali')<p class="field-hint">The inclusions below are the operator's foreign visitor package. A local booking may differ, for example on airport pick-up and Kathmandu hotel nights.</p>@endif
    <section class="package-lists">
        <div><h2>Included</h2><ul>@forelse($package->inclusions ?? [] as $item)<li>{{ $item }}</li>@empty<li>Not listed</li>@endforelse</ul></div>
        <div><h2>Not included</h2><ul>@forelse($package->exclusions ?? [] as $item)<li>{{ $item }}</li>@empty<li>Not listed</li>@endforelse</ul></div>
    </section>
    @if($package->sourceText())<p class="package-source">{{ $package->sourceText() }}</p>@endif
</article>
@endsection
