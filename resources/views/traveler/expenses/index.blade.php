@extends('layouts.traveler')
@section('title', 'Expenses')
@section('content')
@php
    $money = fn ($amount, $currency) => \App\Services\Expenses\ExpenseMoney::display($amount, $currency);
@endphp
<header class="xp-header">
    <div><h1>Expenses</h1></div>
    <a class="button button-outline" href="{{ route('traveler.trips.create') }}">Plan a trip</a>
</header>
@if(session('status'))<p class="notice notice-success" role="status">{{ session('status') }}</p>@endif
@include('traveler.partials.trip-invitations')

<dl class="xp-summary">
    <div><dt>Active trips</dt><dd>{{ $activeTrips }}</dd></div>
    <div><dt>Total shared expenses</dt><dd>@forelse($spent as $currency => $amount)<span>{{ $money($amount, $currency) }}</span>@empty<span>—</span>@endforelse</dd></div>
    <div><dt>Outstanding balances</dt><dd>@forelse($outstanding as $currency => $amount)<span class="xp-owes">{{ $money($amount, $currency) }}</span>@empty<span>All settled</span>@endforelse</dd></div>
</dl>

@if($trips->isEmpty())
    <div class="empty-state"><div><h2>No trips to track yet</h2><p>Create a trip, or wait for a tripmate to invite you.</p></div></div>
@else
    <section class="xp-panel">
        <table class="xp-table xp-trips">
            <thead><tr><th>Trip</th><th>Dates</th><th class="num">Tripmates</th><th class="num">Total spent</th><th class="num">Outstanding</th><th>Status</th><th><span class="sr-only">Actions</span></th></tr></thead>
            <tbody>
            @foreach($trips as $trip)
                @php($row = $rows[$trip->id])
                <tr>
                    <td class="xp-primary"><strong>{{ $trip->title }}</strong>@if($trip->user_id !== auth()->id())<small>Shared by {{ $trip->user->name }}</small>@endif</td>
                    <td data-label="Dates">{{ $trip->start_date->format('M j') }} – {{ $trip->end_date->format('M j, Y') }}</td>
                    <td class="num" data-label="Tripmates">{{ $row['tripmates'] }}</td>
                    <td class="num" data-label="Total spent">@forelse($row['totals'] as $currency => $amount)<span>{{ $money($amount, $currency) }}</span>@empty<span class="xp-muted">—</span>@endforelse</td>
                    <td class="num" data-label="Outstanding">
                        @forelse($row['outstanding'] as $currency => $amount)<span>{{ $money($amount, $currency) }}</span>@empty<span class="xp-muted">{{ $row['totals'] ? 'Settled' : '—' }}</span>@endforelse
                        @foreach($row['own'] as $currency => $amount)<small @class(['xp-owes' => $amount < 0, 'xp-gets' => $amount > 0])>{{ $amount < 0 ? 'You owe' : 'You get' }} {{ $money(abs($amount), $currency) }}</small>@endforeach
                    </td>
                    <td data-label="Status"><span class="xp-badge xp-badge-{{ $row['state'] }}">{{ ucfirst($row['state']) }}</span></td>
                    <td class="xp-action"><a class="button button-outline button-small" href="{{ route('traveler.expenses.show', $trip) }}" aria-label="Open expenses for {{ $trip->title }}">Open expenses</a></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </section>
@endif
{{ $trips->links() }}
@endsection
