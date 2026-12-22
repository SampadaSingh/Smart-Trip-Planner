@extends(auth()->check() ? (auth()->user()->hasRole('admin') ? 'layouts.admin' : 'layouts.traveler') : 'layouts.marketing')
@section('title', $package->name.' | Smart Trip Planner')
@section('content')
@php
    $stated = fn ($value) => filled($value) ? $value : 'Not stated by the source';
    $main = $gallery->first();
@endphp
<article @class(['packages-page package-detail', 'site-container geographic-page' => !auth()->check()])>
    <a class="text-link" href="{{ route('packages.index') }}">← All packages</a>
    <header class="package-head">
        <div>
            <p class="eyebrow">{{ $package->typeLabel() }}@if($package->region) · {{ $package->region }}@endif</p>
            <h1>{{ $package->name }}</h1>
            @if($package->description)<p>{{ $package->description }}</p>@endif
        </div>
        <div class="package-price">
            @if($package->priceText())
                <span>From</span><strong>{{ $package->priceText() }}</strong><span>{{ $package->price_basis ?? 'price basis not stated' }}</span>
                @if($package->price_valid_until)<small>Offer until {{ $package->price_valid_until->format('j M Y') }}</small>@endif
            @else
                <span>Price not stated by the source</span>
            @endif
            <a class="button button-primary" href="{{ $package->source_url }}" target="_blank" rel="noopener noreferrer nofollow">See it at {{ $package->source_name }}</a>
        </div>
    </header>

    <p class="package-notice" data-unverified-notice>This package was imported from {{ $package->source_name }}@if($package->imported_at) on {{ $package->imported_at->format('j M Y') }}@endif. Prices, times and altitudes have not been verified. Confirm them with the operator before you book.</p>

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

    <dl class="package-facts">
        <div><dt>Duration</dt><dd>{{ $package->duration_days ? $package->duration_days.' '.Str::plural('day', $package->duration_days).($package->duration_nights ? ', '.$package->duration_nights.' '.Str::plural('night', $package->duration_nights) : '') : $stated(null) }}</dd></div>
        <div><dt>Region</dt><dd>{{ $stated($package->region) }}</dd></div>
        <div><dt>Route</dt><dd>{{ $package->start_name ? $package->start_name.' → '.$package->end_name : $stated(null) }}</dd></div>
        <div><dt>Difficulty</dt><dd>{{ $stated($package->difficultyText()) }}</dd></div>
        <div><dt>Highest point</dt><dd>{{ $package->max_altitude_m ? number_format($package->max_altitude_m).' m' : $stated(null) }}</dd></div>
        <div><dt>Best season</dt><dd>{{ $stated($package->best_season) }}</dd></div>
        <div><dt>Accommodation</dt><dd>{{ $stated($package->accommodation_summary) }}</dd></div>
        <div><dt>Meals</dt><dd>{{ $stated($package->meals_summary) }}</dd></div>
        <div><dt>Transport</dt><dd>{{ $stated($package->transport_summary) }}</dd></div>
        <div><dt>Permits</dt><dd>{{ $stated($package->permit_notes) }}</dd></div>
    </dl>
    @if($package->linkedRoute?->is_active)
        <p class="mb-5 text-sm">This trek follows a route we have mapped. <a class="text-link" href="{{ route('treks.show', $package->linkedRoute) }}">See {{ $package->linkedRoute->name }} on the map and plan it →</a></p>
    @endif

    <section>
        <h2>Day by day</h2>
        @if($package->groupedDaysNote())<p class="package-notice" data-grouped-days>{{ $package->groupedDaysNote() }}</p>@endif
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
                        @if($absent)<p class="field-hint" data-missing-day>Not stated by the source: {{ implode(', ', $absent) }}.</p>@endif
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

    <section class="package-lists">
        <div><h2>Included</h2><ul>@forelse($package->inclusions ?? [] as $item)<li>{{ $item }}</li>@empty<li>Not stated by the source</li>@endforelse</ul></div>
        <div><h2>Not included</h2><ul>@forelse($package->exclusions ?? [] as $item)<li>{{ $item }}</li>@empty<li>Not stated by the source</li>@endforelse</ul></div>
    </section>

    <section class="package-source" data-source-attribution>
        <h2>Source and missing details</h2>
        <p>{{ $package->attribution }} <a class="text-link" href="{{ $package->source_url }}" target="_blank" rel="noopener noreferrer nofollow">Original page</a></p>
        @if($missing)<p data-missing-fields>Not stated by the source: {{ implode(', ', array_map('mb_strtolower', $missing)) }}.</p>@endif
        <p>The source does not publish elevation gain or loss for each day.</p>
        @if($package->images->isNotEmpty())<p>Photos load from the source site and belong to the people credited beside them.</p>@endif
    </section>
</article>
@endsection
