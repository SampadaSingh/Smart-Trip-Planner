@extends(auth()->check() ? (auth()->user()->hasRole('admin') ? 'layouts.admin' : 'layouts.traveler') : 'layouts.marketing')
@section('title', 'Travel packages in Nepal | Smart Trip Planner')
@section('content')
<article @class(['packages-page packages-list', 'site-container geographic-page' => !auth()->check()])>
    <header class="package-intro">
        <h1>Travel packages</h1>
        <p>Treks, expeditions and tours across Nepal. Prices and conditions can change.</p>
    </header>
    @php
        $with = fn (array $changes) => route('packages.index', array_filter(array_replace($filters, $changes)));
        $filtering = \Illuminate\Support\Arr::except($filters, ['view', 'type']) !== [];
    @endphp
    <nav class="trek-filter-tabs" aria-label="Package type">
        <a href="{{ $with(['type' => null]) }}" @if(empty($filters['type'])) aria-current="page" @endif>All types</a>
        @foreach(\App\Models\TravelPackage::TYPES as $type => $label)
            <a href="{{ $with(['type' => $type]) }}" @if(($filters['type'] ?? null) === $type) aria-current="page" @endif>{{ Str::plural($label) }}</a>
        @endforeach
        <span>{{ $total }} {{ Str::plural('package', $total) }}</span>
    </nav>
    <div class="package-toolbar">
    <form method="GET" action="{{ route('packages.index') }}" class="package-search" role="search">
        @foreach(['type', 'view'] as $kept)@if(!empty($filters[$kept]))<input type="hidden" name="{{ $kept }}" value="{{ $filters[$kept] }}">@endif @endforeach
        <label class="package-search-term"><span class="sr-only">Search</span><input type="search" name="q" value="{{ $filters['q'] ?? '' }}" maxlength="120" placeholder="Search package or place"></label>
        <button class="button button-primary button-small" type="submit">Apply</button>
        @php $active = count(\Illuminate\Support\Arr::except($filters, ['view', 'type', 'q', 'saved'])); @endphp
        <details class="package-filters">
            <summary>Filters{{ $active ? ' ('.$active.')' : '' }}</summary>
            <div class="package-filter-fields">
                <label>Destination<select name="region"><option value="">Anywhere</option>@foreach($regions as $region)<option value="{{ $region }}" @selected(($filters['region'] ?? '') === $region)>{{ $region }}</option>@endforeach</select></label>
            <label>Duration<select name="duration"><option value="">Any length</option>@foreach(config('package_recommendations.durations') as $key => [$low, $high])<option value="{{ $key }}" @selected(($filters['duration'] ?? '') === $key)>{{ $high ? $low.'–'.$high.' days' : $low.' days or more' }}</option>@endforeach</select></label>
            <label>Budget per person ({{ $currency }})<input type="number" name="budget" value="{{ $filters['budget'] ?? '' }}" min="1" max="1000000" step="1" inputmode="numeric" placeholder="Any"></label>
            <label>Pace<select name="pace"><option value="">Any pace</option>@foreach(config('package_recommendations.pace') as $difficulty => $pace)<option value="{{ $pace }}" @selected(($filters['pace'] ?? '') === $pace)>{{ ucfirst($pace) }} ({{ $difficulty }})</option>@endforeach</select></label>
            @if($interests->isNotEmpty())
                <details class="package-interests" @if(!empty($filters['interests'])) open @endif>
                    <summary>Interests{{ !empty($filters['interests']) ? ' ('.count($filters['interests']).')' : '' }}</summary>
                    <fieldset><legend class="sr-only">Interests</legend>
                        @foreach($interests as $interest)<label><input type="checkbox" name="interests[]" value="{{ $interest->id }}" @checked(in_array($interest->id, $filters['interests'] ?? [], true))> {{ $interest->name }}</label>@endforeach
                    </fieldset>
                </details>
            @endif
            </div>
        </details>
        @if($filtering)<a class="text-link" href="{{ route('packages.index', \Illuminate\Support\Arr::only($filters, ['view', 'type'])) }}">Clear filters</a>@endif
    </form>
    @include('packages.partials.currency')
    </div>
    <div class="package-heading">
        <div>
            <h2>{{ !empty($filters['saved']) ? 'Saved packages' : ($all ? ($filtering ? 'Matching packages' : 'All packages') : ($personalized ? 'Recommended for you' : 'Good places to start')) }}</h2>
            @unless($all)
                <p>@if($personalized)Ranked by your interests, trips and saved packages.@elseif(auth()->check())No close match to your preferences yet, so these are popular and easy to start with. <a class="text-link" href="{{ auth()->user()->hasRole('traveler') ? route('traveler.profile') : route('dashboard') }}">Update your interests</a>@else Popular and easy to start with. <a class="text-link" href="{{ route('login') }}">Sign in</a> for suggestions based on your interests.@endif</p>
            @endunless
        </div>
        <div class="package-heading-links">
            @if($hasSaved && empty($filters['saved']))<a class="text-link" href="{{ route('packages.index', ['saved' => 1]) }}">Saved packages</a>@endif
            @if($all)<a class="text-link" href="{{ $with(['view' => null, 'saved' => null]) }}">See recommended</a>
            @elseif($total > 0)<a class="button button-outline button-small" href="{{ $with(['view' => 'all']) }}">View all {{ $total }} {{ Str::plural('package', $total) }}</a>@endif
        </div>
    </div>
    <div class="package-grid-wrap">
    <ul class="trip-card-grid package-grid">
        @forelse($packages as $package)
            @php
                $image = $package->primaryImage;
                $shown = $price($package);
            @endphp
            <li>
                <x-trip-card class="package-card" :kind="in_array($package->package_type, ['trek', 'expedition'], true) ? 'trek' : 'sightseeing'" :title="$package->name" :href="route('packages.show', $package)" heading-level="3"
                    :days="$package->duration_days" :chips="[['label' => $package->typeLabel(), 'tone' => 'kind']]" :excerpt="Str::limit((string) $package->description, 160)"
                    :image="$image?->thumbnail_url ?? $image?->image_url" :image-alt="$image?->alt_text ?? $image?->caption ?? $package->name"
                    :price-lead="$shown ? ($shown['note'] ? 'From about' : 'From') : null" :price="$shown['text'] ?? null" :price-note="$shown ? $package->price_basis : 'Price not listed'"
                    :action="['label' => 'View package', 'context' => $package->name, 'method' => 'get', 'url' => route('packages.show', $package)]" />
            </li>
        @empty
            <li class="empty-state"><div>
                @if($filtering || !empty($filters['type']))<h2>No packages match these filters</h2><p>Try a longer duration, a higher budget or fewer interests.</p><a class="text-link" href="{{ route('packages.index', ['view' => 'all']) }}">View all packages →</a>
                @else<h2>No packages to show</h2><p>Packages appear here after they have been reviewed. You can already explore the mapped routes.</p><a class="text-link" href="{{ route('treks.index') }}">See treks &amp; hikes →</a>@endif
            </div></li>
        @endforelse
    </ul>
    </div>
    @if($all)<div class="mt-6">{{ $packages->links() }}</div>@endif
</article>
@endsection
