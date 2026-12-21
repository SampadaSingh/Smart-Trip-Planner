@extends('layouts.admin')

@section('title', $user->name.' · Users')

@section('content')
    <a class="text-link" href="{{ route('admin.users.index') }}">← All users</a>
    <header class="admin-page-header mt-3">
        <div>
            <p class="eyebrow">User details</p>
            <h1>{{ $user->name }}</h1>
            <p>{{ $user->email }}</p>
        </div>
    </header>

    <div class="admin-grid admin-grid-2">
        <section class="admin-card" aria-labelledby="account-heading">
            <h2 id="account-heading">Account</h2>
            <dl class="admin-defs">
                <dt>Role</dt><dd>{{ $user->role === 'admin' ? 'Administrator' : 'Traveler' }}</dd>
                <dt>Status</dt><dd><span @class(['admin-badge', 'is-good' => $user->is_active, 'is-bad' => ! $user->is_active])>{{ $user->is_active ? 'Active' : 'Inactive' }}</span></dd>
                <dt>Email verified</dt><dd>{{ $user->email_verified_at?->format('M j, Y') ?? 'Not verified' }}</dd>
                <dt>Phone</dt><dd>{{ $user->phone ?: 'Not provided' }}</dd>
                <dt>Preferred currency</dt><dd>{{ $user->preferred_currency }}</dd>
                <dt>Created</dt><dd>{{ $user->created_at?->format('M j, Y H:i') }}</dd>
                <dt>Last updated</dt><dd>{{ $user->updated_at?->format('M j, Y H:i') }}</dd>
            </dl>
            <p class="admin-hint mt-3">Activation changes are not available in the browser. Passwords and tokens are never shown.</p>
        </section>

        <section class="admin-card" aria-labelledby="activity-heading">
            <h2 id="activity-heading">Planning activity</h2>
            <dl class="admin-defs">
                <dt>Trips</dt><dd>{{ number_format($user->trips_count) }}</dd>
                <dt>Saved places</dt><dd>{{ number_format($savedPlaces) }}</dd>
            </dl>
            <h3 class="mt-4 mb-1 text-sm font-semibold text-brand-deep">Latest trips</h3>
            @if ($trips->isEmpty())
                <p class="admin-empty">This account has no trips.</p>
            @else
                <ul class="admin-list">
                    @foreach ($trips as $trip)
                        <li><span>{{ $trip->title }}<br><small>{{ ucfirst($trip->trip_type ?? 'unspecified') }}</small></span><span><span class="admin-badge">{{ ucfirst(str_replace('_', ' ', $trip->status)) }}</span><br><small>{{ $trip->start_date?->format('M j, Y') ?? 'No dates' }}</small></span></li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>
@endsection
