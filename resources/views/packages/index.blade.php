@extends(auth()->check() ? (auth()->user()->hasRole('admin') ? 'layouts.admin' : 'layouts.traveler') : 'layouts.marketing')
@section('title', 'Treks and packages in Nepal | Smart Trip Planner')
@section('content')
<article @class(['packages-page', 'site-container geographic-page' => !auth()->check()])>
    <header class="workspace-welcome">
        <div>
            <p class="eyebrow">Trip ideas across Nepal</p>
            <h1>Treks &amp; packages</h1>
            <p>Treks, day hikes, expeditions and tours with day-by-day itineraries. Prices and conditions can change.</p>
        </div>
    </header>
    @php
        $with = fn (array $changes) => route('packages.index', array_filter(array_replace($filters, $changes)));
        $filtering = \Illuminate\Support\Arr::except($filters, ['view', 'type']) !== [];
    @endphp
    <nav class="trek-filter-tabs" aria-label="Package type">
        <a href="{{ $with(['type' => null]) }}" @if(empty($filters['type'])) aria-current="page" @endif>All types</a>
        @foreach(['trek' => 'Trek', 'hike' => 'Day hike'] + \App\Models\TravelPackage::TYPES as $type => $label)
            <a href="{{ $with(['type' => $type]) }}" @if(($filters['type'] ?? null) === $type) aria-current="page" @endif>{{ Str::plural($label) }}</a>
        @endforeach
        <span>{{ $total }} {{ Str::plural('entry', $total) }}</span>
    </nav>
    <form method="GET" action="{{ route('packages.index') }}" class="package-search" role="search">
        @foreach(['type', 'view'] as $kept)@if(!empty($filters[$kept]))<input type="hidden" name="{{ $kept }}" value="{{ $filters[$kept] }}">@endif @endforeach
        <label>Search<input type="search" name="q" value="{{ $filters['q'] ?? '' }}" maxlength="120" placeholder="Package or place"></label>
        <label>Destination<select name="region"><option value="">Anywhere</option>@foreach($regions as $region)<option value="{{ $region }}" @selected(($filters['region'] ?? '') === $region)>{{ $region }}</option>@endforeach</select></label>
        <label>Duration<select name="duration"><option value="">Any length</option>@foreach(config('package_recommendations.durations') as $key => [$low, $high])<option value="{{ $key }}" @selected(($filters['duration'] ?? '') === $key)>{{ $high ? $low.'–'.$high.' days' : $low.' days or more' }}</option>@endforeach</select></label>
        @if($visitor)<label>Budget per person ({{ $currency }})<input type="number" name="budget" value="{{ $filters['budget'] ?? '' }}" min="1" max="1000000" step="1" inputmode="numeric" placeholder="Any"></label>@endif
        <label>Pace<select name="pace"><option value="">Any pace</option>@foreach(config('package_recommendations.pace') as $difficulty => $pace)<option value="{{ $pace }}" @selected(($filters['pace'] ?? '') === $pace)>{{ ucfirst($pace) }} ({{ $difficulty }})</option>@endforeach</select></label>
        @if($interests->isNotEmpty())
            <details class="package-interests" @if(!empty($filters['interests'])) open @endif>
                <summary>Interests{{ !empty($filters['interests']) ? ' ('.count($filters['interests']).')' : '' }}</summary>
                <fieldset><legend class="sr-only">Interests</legend>
                    @foreach($interests as $interest)<label><input type="checkbox" name="interests[]" value="{{ $interest->id }}" @checked(in_array($interest->id, $filters['interests'] ?? [], true))> {{ $interest->name }}</label>@endforeach
                </fieldset>
            </details>
        @endif
        <div class="package-search-actions">
            <button class="button button-primary button-small" type="submit">Apply</button>
            @if($filtering)<a class="text-link" href="{{ route('packages.index', \Illuminate\Support\Arr::only($filters, ['view', 'type'])) }}">Clear filters</a>@endif
        </div>
    </form>
    <div class="package-heading">
        <div>
            <h2>{{ !empty($filters['saved']) ? 'Saved packages' : ($all ? ($filtering ? 'Matching packages' : 'All packages') : ($personalized ? 'Recommended for you' : 'Good places to start')) }}</h2>
            @unless($all)
                <p>@if($personalized)Ranked by your interests, trips and saved packages.@elseif(auth()->check())No close match to your preferences yet, so these are popular and easy to start with. <a class="text-link" href="{{ auth()->user()->hasRole('traveler') ? route('traveler.profile') : route('dashboard') }}">Update your interests</a>@else Popular and easy to start with. <a class="text-link" href="{{ route('login') }}">Sign in</a> for suggestions based on your interests.@endif</p>
            @endunless
        </div>
        <div class="package-heading-links">
            @include('packages.partials.visitor')
            @if($visitor === 'foreigner')@include('packages.partials.currency')@endif
            @if($hasSaved && empty($filters['saved']))<a class="text-link" href="{{ route('packages.index', ['saved' => 1]) }}">Saved packages</a>@endif
            @if($all)<a class="text-link" href="{{ $with(['view' => null, 'saved' => null]) }}">See recommended</a>
            @elseif($total > 0)<a class="button button-outline button-small" href="{{ $with(['view' => 'all']) }}">View all {{ $total }}</a>@endif
        </div>
    </div>
    <ul class="trip-card-grid">
        @forelse($packages as $package)
            @if($package instanceof \App\Models\TrekkingRoute)
                @include('packages.partials.route-card', ['route' => $package])
                @continue
            @endif
            @php
                $chips = [['label' => $package->typeLabel(), 'tone' => 'kind']];
                if ($package->difficultyText()) { $chips[] = ['label' => $package->difficultyText(), 'tone' => $package->difficulty ?? 'plain']; }
                if ($package->max_altitude_m) { $chips[] = ['label' => number_format($package->max_altitude_m).' m', 'tone' => 'alt']; }
                $image = $package->primaryImage;
                $shown = $price($package);
            @endphp
            <li>
                <x-trip-card :kind="in_array($package->package_type, ['trek', 'expedition'], true) ? 'trek' : 'sightseeing'" :title="$package->name" :href="route('packages.show', $package)" heading-level="2"
                    :place="$package->region" :days="$package->duration_days" :chips="$chips" :excerpt="$package->description"
                    :image="$image?->thumbnail_url ?? $image?->image_url" :image-alt="$image?->alt_text ?? $image?->caption" :image-credit="$image?->creditText()"
                    :price-lead="$shown['lead'] ?? 'Price'" :price="$shown['text'] ?? null" :price-note="$shown ? ($package->price_basis ?? 'per person') : ($visitor === 'nepali' ? 'local rate not available' : ($visitor ? 'not listed' : 'depends on your nationality'))"
                    :action="['label' => 'View package', 'method' => 'get', 'url' => route('packages.show', $package)]">
                    @isset($reasons[$package->id])<p class="package-reason">{{ $reasons[$package->id] }}</p>@endisset
                    @if($package->sourceText())<p class="package-source">{{ $package->sourceText() }}</p>@endif
                </x-trip-card>
            </li>
        @empty
            <li class="empty-state"><div>
                @if($filtering || !empty($filters['type']))<h2>No packages match these filters</h2><p>Try a longer duration, a higher budget or fewer interests.</p><a class="text-link" href="{{ route('packages.index', ['view' => 'all']) }}">View all packages →</a>
                @else<h2>No packages to show</h2><p>Packages appear here after they have been reviewed. You can already explore the mapped routes.</p><a class="text-link" href="{{ route('packages.index', ['view' => 'all']) }}">See treks &amp; hikes →</a>@endif
            </div></li>
        @endforelse
    </ul>
    @if($all)<div class="mt-6">{{ $packages->links() }}</div>@endif
    @if($mapConfig && $mapConfig['trek']['routes'])
        <section class="treks-page trek-map-panel mt-6" aria-label="Route overview">
            <div class="trek-map-heading"><h2>Explore the mapped routes</h2><p>Select a route on the map to see its stages. Solid lines show mapped paths; dashed lines connect stage locations.</p></div>
            <x-maps.interactive-map :config="$mapConfig" />
            <p class="source-note">Route paths © OpenStreetMap contributors (ODbL).</p>
        </section>
    @endif
</article>
@endsection
