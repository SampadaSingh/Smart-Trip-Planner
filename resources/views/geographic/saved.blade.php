@extends('layouts.traveler')
@section('title', 'Saved places')
@section('content')
<header class="workspace-welcome"><div><p class="eyebrow">Keep ideas close</p><h1>Saved places</h1><p>A personal list of places you may want to explore.</p></div><a href="{{ route('geographic.explore') }}" class="button button-primary">Explore places</a></header>
@if(session('status'))<p class="notice notice-success" role="status">{{ session('status') }}</p>@endif
<div class="place-list">@forelse($places as $place)<article class="place-list-item"><h2>@if($place->is_active && $place->destination?->is_active)<a href="{{ route('geographic.places.show',$place) }}">{{ $place->name }}</a>@else{{ $place->name }} <small>Currently unavailable</small>@endif</h2><p>{{ $place->destination?->name }} · {{ $place->category?->name ?? 'Uncategorized' }}</p><form method="POST" action="{{ route('traveler.saved-places.destroy',$place) }}">@csrf @method('DELETE')<button type="submit" class="text-link">Remove saved place</button></form></article>@empty<div class="empty-state"><div><h2>No saved places yet</h2><p>Save a place from its details page to keep it here.</p></div></div>@endforelse</div>
{{ $places->links() }}
@endsection
