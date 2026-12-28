@extends('layouts.traveler')
@section('title', 'Saved places and packages')
@section('content')
<header class="workspace-welcome"><div><p class="eyebrow">Keep ideas close</p><h1>Saved places &amp; packages</h1><p>Places you may want to explore, and treks and packages you have saved.</p></div><a href="{{ route('geographic.explore') }}" class="button button-primary">Explore places</a></header>
@if(session('status'))<p class="notice notice-success" role="status">{{ session('status') }}</p>@endif
<section aria-labelledby="saved-packages-heading" class="mb-8">
    <h2 id="saved-packages-heading" class="mb-3">Packages</h2>
    <ul class="trip-card-grid">
        @forelse($packages as $package)
            @php $available = $package->is_published && $package->isReviewed(); @endphp
            <li>
                <x-trip-card :kind="in_array($package->package_type, ['trek', 'expedition'], true) ? 'trek' : 'sightseeing'" :title="$package->name" :href="$available ? route('packages.show', $package) : null"
                    :place="$package->region" :days="$package->duration_days" :image="$package->primaryImage?->thumbnail_url ?? $package->primaryImage?->image_url"
                    :price-note="$available ? null : 'Currently unavailable'" :action="$available ? ['label' => 'View package', 'method' => 'get', 'url' => route('packages.show', $package)] : null">
                    <form method="POST" action="{{ route('packages.unsave', $package) }}">@csrf @method('DELETE')<button type="submit" class="text-link">Remove saved package</button></form>
                </x-trip-card>
            </li>
        @empty
            <li class="empty-state"><div><h3>No saved packages yet</h3><p>Use “Save package” on a package page to keep it here.</p><a class="text-link" href="{{ route('packages.index') }}">Browse treks &amp; packages →</a></div></li>
        @endforelse
    </ul>
</section>
<h2 class="mb-3">Places</h2>
<ul class="trip-card-grid">
    @forelse($places as $place)
        @php
            $available = $place->is_active && $place->destination?->is_active;
            $commons = $place->commons_image_url;
            $image = $place->primaryMedia()?->displayUrl() ?? ($place->image_path ? asset($place->image_path) : null)
                // Wikimedia serves a resized copy on request; the originals are several megabytes each.
                ?? ($commons && str_contains($commons, '/wiki/Special:FilePath/') && ! str_contains($commons, '?') ? $commons.'?width=640' : $commons);
            $about = $place->description ?: app(\App\Services\Geographic\FactBackedDescriptionService::class)->composeAttractionSummary($place);
            $fee = $place->displayFee(auth()->user()->nationality);
            $minutes = $place->estimated_visit_minutes;
        @endphp
        <li>
            <x-trip-card :title="$place->name" :href="$available ? route('geographic.places.show', $place) : null" :place="$place->destination?->name" :image="$image ?: null"
                :chips="[['label' => $place->category?->name ?? 'Uncategorized', 'tone' => 'kind']]" :excerpt="$about ? \Illuminate\Support\Str::limit($about, 160) : null"
                :price-lead="$fee === null ? null : 'Entry'" :price="$fee === null ? null : ((float) $fee > 0 ? $place->fee_currency.' '.number_format((float) $fee) : 'Free')"
                :price-note="! $available ? 'Currently unavailable' : ($fee === null ? 'Entry fee not recorded' : null)"
                :action="$available ? ['label' => 'View place', 'method' => 'get', 'url' => route('geographic.places.show', $place)] : null">
                @if($minutes)<p class="trip-card__note">About {{ $minutes }} min to visit</p>@endif
                <form method="POST" action="{{ route('traveler.saved-places.destroy', $place) }}">@csrf @method('DELETE')<button type="submit" class="text-link">Remove saved place</button></form>
            </x-trip-card>
        </li>
    @empty
        <li class="empty-state"><div><h3>No saved places yet</h3><p>Use “Save place” on the Explore map or a place page to keep it here.</p><a class="text-link" href="{{ route('geographic.explore') }}">Explore places →</a></div></li>
    @endforelse
</ul>
{{ $places->links() }}
@endsection
