{{-- User details. Passwords, hashes and tokens are never selected or rendered. --}}
<div class="admin-modal-body">
    <div class="admin-detail-head">
        <span class="admin-avatar" aria-hidden="true">{{ \Illuminate\Support\Str::of($user->name)->explode(' ')->filter()->take(2)->map(fn ($part) => mb_substr($part, 0, 1))->implode('') }}</span>
        <div>
            <strong>{{ $user->name }}</strong>
            <span>{{ $user->email }}</span>
        </div>
        <x-admin.badge :tone="$user->is_active ? 'green' : 'red'">{{ $user->is_active ? 'Active' : 'Inactive' }}</x-admin.badge>
    </div>

    <dl class="admin-details">
        <div><dt>Role</dt><dd>{{ $user->role === 'admin' ? 'Administrator' : 'Traveler' }}</dd></div>
        <div><dt>Email verified</dt><dd>{{ $user->email_verified_at?->format('M j, Y') ?? 'Not verified' }}</dd></div>
        <div><dt>Phone</dt><dd>{{ $user->phone ?: 'Not provided' }}</dd></div>
        <div><dt>Preferred currency</dt><dd>{{ $user->preferred_currency ?: 'Not set' }}</dd></div>
        <div><dt>Registered</dt><dd>{{ $user->created_at?->format('M j, Y H:i') }}</dd></div>
        <div><dt>Last updated</dt><dd>{{ $user->updated_at?->format('M j, Y H:i') }}</dd></div>
        <div><dt>Trips</dt><dd>{{ number_format($user->trips_count) }}</dd></div>
        <div><dt>Saved places</dt><dd>{{ number_format($savedPlaces) }}</dd></div>
    </dl>

    <h3 class="admin-subheading">Latest trips</h3>
    @if ($trips->isEmpty())
        <x-admin.empty-state icon="route">This account has no trips.</x-admin.empty-state>
    @else
        <ul class="admin-mini-list">
            @foreach ($trips as $trip)
                <li>
                    <span><strong>{{ $trip->title }}</strong><small>{{ $trip->start_date?->format('M j, Y') ?? 'No dates' }}</small></span>
                    @include('admin.partials.trip-status', ['status' => $trip->status])
                </li>
            @endforeach
        </ul>
    @endif
    <p class="admin-note"><x-admin.icon name="info" size="14" /><span>Account roles and activation are managed outside the browser (<code>php artisan app:promote-admin</code>). Passwords and tokens are never shown.</span></p>
</div>
<x-admin.modal-footer :in-modal="$inModal" :back-url="$backUrl" />
