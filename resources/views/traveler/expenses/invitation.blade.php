@extends('layouts.traveler')
@section('title', 'Join shared trip expenses')
@section('content')
<section class="expense-card expense-invitation"><span class="trip-status">Trip invitation</span><h1>Share expenses for {{ $trip->title }}</h1><p>{{ $trip->user->name }} invited {{ $member->email }} to collaborate on this trip’s expenses.</p><p>{{ $trip->start_date->format('M j, Y') }} – {{ $trip->end_date->format('M j, Y') }}</p><p class="field-hint">Joining lets you view the trip budget, estimates, expenses and tripmates, and add shared expenses. It does not grant access to edit the owner’s itinerary or account.</p><form method="POST" action="{{ Illuminate\Support\Facades\URL::temporarySignedRoute('traveler.expenses.accept', now()->addMinutes(30), ['member' => $member->id]) }}">@csrf<button type="submit" class="button button-primary">Accept invitation</button></form><a class="text-link" href="{{ route('traveler.expenses.index') }}">Not now</a></section>
@endsection
