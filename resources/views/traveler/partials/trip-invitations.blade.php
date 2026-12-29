@php($invitations = \App\Models\TripExpenseMember::invitationsFor(auth()->user())->with('trip.user:id,name')->latest()->get())
@if($invitations->isNotEmpty())
    <section class="trip-invitations" id="invitations" aria-labelledby="invitations-title">
        <h2 id="invitations-title">Trip invitations <span class="nav-count">{{ $invitations->count() }}</span></h2>
        <ul>
            @foreach($invitations as $invitation)
                <li>
                    <div>
                        <strong>{{ $invitation->trip->user->name }} invited you to share expenses for {{ $invitation->trip->title }}</strong>
                        <p>{{ $invitation->trip->start_date->format('M j') }} – {{ $invitation->trip->end_date->format('M j, Y') }}. You can see the budget and add expenses, not change the itinerary.</p>
                    </div>
                    <div class="trip-invitation-actions">
                        <form method="POST" action="{{ route('traveler.expenses.accept', $invitation) }}">@csrf<button type="submit" class="button button-primary button-small">Accept</button></form>
                        <form method="POST" action="{{ route('traveler.expenses.decline', $invitation) }}">@csrf<button type="submit" class="button button-outline button-small">Decline</button></form>
                    </div>
                </li>
            @endforeach
        </ul>
    </section>
@endif
