<?php

namespace App\Policies;

use App\Models\Trip;
use App\Models\User;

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
        return $this->viewAny($user) && $user->id === $trip->user_id;
    }

    public function update(User $user, Trip $trip): bool
    {
        return $this->view($user, $trip) && $trip->status === 'draft' && ! $trip->trashed();
    }

    public function restore(User $user, Trip $trip): bool
    {
        return $this->view($user, $trip) && $trip->status === 'draft' && $trip->trashed();
    }

    public function delete(User $user, Trip $trip): bool
    {
        return $this->view($user, $trip) && $trip->status === 'draft' && ! $trip->trashed();
    }

    public function expenses(User $user, Trip $trip): bool
    {
        return $this->viewAny($user) && ! $trip->trashed()
            && ($user->id === $trip->user_id || $trip->expenseMembers()->where('user_id', $user->id)->where('status', 'accepted')->exists());
    }

    public function manageExpenses(User $user, Trip $trip): bool
    {
        return $this->view($user, $trip) && ! $trip->trashed();
    }
}
