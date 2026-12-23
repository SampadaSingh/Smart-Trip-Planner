<?php

namespace App\Policies;

use App\Models\Trip;
use App\Models\User;
use App\Services\TripLifecycle;

class TripPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->hasRole('traveler');
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function view(User $user, Trip $trip): bool
    {
        return $this->viewAny($user) && $user->id === $trip->user_id && ! $trip->trashed();
    }

    public function update(User $user, Trip $trip): bool
    {
        return $this->view($user, $trip) && in_array($trip->state(), TripLifecycle::EDITABLE, true);
    }

    public function delete(User $user, Trip $trip): bool
    {
        return $this->view($user, $trip);
    }

    public function archive(User $user, Trip $trip): bool
    {
        return $this->view($user, $trip) && $trip->state() === TripLifecycle::UPCOMING;
    }

    public function restore(User $user, Trip $trip): bool
    {
        return $this->view($user, $trip) && $trip->state() === TripLifecycle::ARCHIVED;
    }

    public function complete(User $user, Trip $trip): bool
    {
        return $this->view($user, $trip) && $trip->state() === TripLifecycle::CURRENT;
    }

    public function duplicate(User $user, Trip $trip): bool
    {
        return $this->view($user, $trip) && in_array($trip->state(), [TripLifecycle::UPCOMING, TripLifecycle::COMPLETED], true);
    }

    /** Marking visits stays possible after the trip, so late entries reach travel history. */
    public function recordVisits(User $user, Trip $trip): bool
    {
        return $this->view($user, $trip) && $trip->state() !== TripLifecycle::ARCHIVED;
    }

    public function expenses(User $user, Trip $trip): bool
    {
        return $this->viewAny($user) && ! $trip->trashed() && $trip->state() !== TripLifecycle::ARCHIVED
            && ($user->id === $trip->user_id || $trip->expenseMembers()->where('user_id', $user->id)->where('status', 'accepted')->exists());
    }

    public function manageExpenses(User $user, Trip $trip): bool
    {
        return $this->view($user, $trip) && $trip->state() !== TripLifecycle::ARCHIVED;
    }
}
