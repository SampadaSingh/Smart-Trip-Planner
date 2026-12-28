@extends('layouts.traveler')
@section('title', 'Saved places and packages')
@section('content')
<header class="workspace-welcome"><div><p class="eyebrow">Keep ideas close</p><h1>Saved places &amp; packages</h1><p>Places you may want to explore, and treks and packages you have saved.</p></div><a href="{{ route('geographic.explore') }}" class="button button-primary">Explore places</a></header>
@if(session('status'))<p class="notice notice-success" role="status">{{ session('status') }}</p>@endif
<section aria-labelledby="saved-packages-heading" class="mb-8">
    <h2 id="saved-packages-heading" class="mb-3">Packages</h2>
    <ul class="trip-card-grid">
        @forelse($packages as $package)
            @php($available = $package->is_published && $package->isReviewed())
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
<div class="place-list">@forelse($places as $place)<article class="place-list-item"><h2>@if($place->is_active && $place->destination?->is_active)<a href="{{ route('geographic.places.show',$place) }}">{{ $place->name }}</a>@else{{ $place->name }} <small>Currently unavailable</small>@endif</h2><p>{{ $place->destination?->name }} · {{ $place->category?->name ?? 'Uncategorized' }}</p><form method="POST" action="{{ route('traveler.saved-places.destroy',$place) }}">@csrf @method('DELETE')<button type="submit" class="text-link">Remove saved place</button></form></article>@empty<div class="empty-state"><div><h2>No saved places yet</h2><p>Save a place from its details page to keep it here.</p></div></div>@endforelse</div>
{{ $places->links() }}
@endsection
