@extends('layouts.traveler')
@section('title', 'My trips')
@section('content')
<section class="workspace-welcome"><div><p class="eyebrow">Your plans</p><h1>My trips</h1><p>Build a draft, choose stops and keep your travel preferences together.</p></div><a class="button button-primary" href="{{ route('traveler.trips.create') }}">Create trip draft</a></section>
@if(session('status'))<p class="notice notice-success" role="status">{{ session('status') }}</p>@endif
<div class="trip-list">
@forelse($trips as $trip)
<article class="trip-row"><div><span class="trip-status">{{ $trip->trashed() ? 'Archived' : ucfirst($trip->status) }}</span><h2><a class="text-link" href="{{ route('traveler.trips.show', $trip) }}">{{ $trip->title }}</a></h2><p>{{ $trip->start_date->format('M j, Y') }} – {{ $trip->end_date->format('M j, Y') }} · {{ $trip->timezone }} · {{ $trip->traveler_count }} travelers</p></div><a class="button button-outline button-small" href="{{ route('traveler.trips.show', $trip) }}">View trip</a></article>
@empty<div class="empty-state"><p>No trip drafts yet. Create a draft to save stops from Explore.</p></div>@endforelse
</div>
{{ $trips->links() }}
@endsection
