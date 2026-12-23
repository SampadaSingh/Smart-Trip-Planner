@extends('layouts.traveler')
@section('title', 'Expenses & budgets')
@section('content')
<header class="workspace-welcome"><div><p class="eyebrow">Travel together</p><h1>Expenses &amp; budgets</h1><p>Track spending, review estimates, and share costs with your tripmates.</p></div><a class="button button-primary" href="{{ route('traveler.trips.create') }}">Plan a trip</a></header>
@if(session('status'))<p class="notice notice-success" role="status">{{ session('status') }}</p>@endif
<div class="expense-trip-grid">
    @forelse($trips as $trip)
        <article class="expense-card"><div class="expense-card-heading"><span class="trip-status">{{ $trip->user_id === auth()->id() ? 'Your trip' : 'Shared with you' }}</span><span class="field-hint">{{ ucfirst($trip->state()) }}</span></div><h2>{{ $trip->title }}</h2><p>{{ $trip->start_date->format('M j') }} – {{ $trip->end_date->format('M j, Y') }}</p><p class="field-hint">{{ $trip->user_id === auth()->id() ? 'Manage your budget and invite tripmates.' : 'Trip owner: '.$trip->user->name }}</p><a class="button button-outline" href="{{ route('traveler.expenses.show', $trip) }}">Open expenses →</a></article>
    @empty
        <div class="empty-state"><div><h2>No trips to track yet</h2><p>Create a trip to set a budget, record expenses, and add tripmates. Shared trips appear here after you accept an invitation link.</p></div></div>
    @endforelse
</div>
{{ $trips->links() }}
@endsection
