@extends(auth()->check() ? (auth()->user()->hasRole('admin') ? 'layouts.admin' : 'layouts.traveler') : 'layouts.marketing')
@section('title', 'Travel packages in Nepal | Smart Trip Planner')
@section('content')
<article @class(['packages-page', 'site-container geographic-page' => !auth()->check()])>
    <header class="workspace-welcome">
        <div>
            <p class="eyebrow">Published by local operators</p>
            <h1>Travel packages</h1>
            <p>Treks, expeditions and tours as their operators publish them, with every day of the itinerary. Use them as a reference; bookings are made with the operator.</p>
        </div>
    </header>
    <nav class="trek-filter-tabs" aria-label="Package type">
        <a href="{{ route('packages.index', \Illuminate\Support\Arr::except($filters, 'type')) }}" @if(empty($filters['type'])) aria-current="page" @endif>All packages</a>
        @foreach(\App\Models\TravelPackage::TYPES as $type => $label)
            <a href="{{ route('packages.index', ['type' => $type] + $filters) }}" @if(($filters['type'] ?? null) === $type) aria-current="page" @endif>{{ Str::plural($label) }}</a>
        @endforeach
        <span>{{ $packages->total() }} {{ Str::plural('package', $packages->total()) }}</span>
    </nav>
    <form method="GET" action="{{ route('packages.index') }}" class="package-search" role="search">
        @if(!empty($filters['type']))<input type="hidden" name="type" value="{{ $filters['type'] }}">@endif
        <label>Name<input type="search" name="q" value="{{ $filters['q'] ?? '' }}" maxlength="120"></label>
        <label>Region<select name="region"><option value="">All regions</option>@foreach($regions as $region)<option value="{{ $region }}" @selected(($filters['region'] ?? '') === $region)>{{ $region }}</option>@endforeach</select></label>
        <button class="button button-secondary" type="submit">Search</button>
    </form>
    <ul class="trip-card-grid">
        @forelse($packages as $package)
            @php
                $chips = [['label' => $package->typeLabel(), 'tone' => 'kind']];
                if ($package->difficultyText()) { $chips[] = ['label' => $package->difficultyText(), 'tone' => $package->difficulty ?? 'plain']; }
                if ($package->max_altitude_m) { $chips[] = ['label' => number_format($package->max_altitude_m).' m', 'tone' => 'alt']; }
                $image = $package->primaryImage;
            @endphp
            <li>
                <x-trip-card :kind="in_array($package->package_type, ['trek', 'expedition'], true) ? 'trek' : 'sightseeing'" :title="$package->name" :href="route('packages.show', $package)" heading-level="2"
                    :place="$package->region" :days="$package->duration_days" :chips="$chips" :excerpt="$package->description"
                    :image="$image?->thumbnail_url ?? $image?->image_url" :image-alt="$image?->alt_text ?? $image?->caption" :image-credit="$image?->creditText()"
                    :price-lead="$package->priceText() ? 'From' : 'Price'" :price="$package->priceText()" :price-note="$package->priceText() ? $package->price_basis : 'not stated'"
                    :action="['label' => 'View package', 'method' => 'get', 'url' => route('packages.show', $package)]">
                    <p class="trip-card__note">Source: {{ $package->source_name }}</p>
                </x-trip-card>
            </li>
        @empty
            <li class="empty-state"><div><h2>No packages to show</h2><p>Packages appear here after they have been reviewed. You can already explore the mapped routes.</p><a class="text-link" href="{{ route('treks.index') }}">See treks &amp; hikes →</a></div></li>
        @endforelse
    </ul>
    <div class="mt-6">{{ $packages->links() }}</div>
</article>
@endsection
