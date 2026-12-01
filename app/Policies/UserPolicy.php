<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function view(User $actor, User $user): bool
    {
        return $this->update($actor, $user);
    }

    public function update(User $actor, User $user): bool
    {
        return $this->ownsActiveAccount($actor, $user)
            && $actor->hasRole('traveler') && $user->hasRole('traveler');
    }

    public function updatePassword(User $actor, User $user): bool
    {
        return $this->ownsActiveAccount($actor, $user)
            && in_array($actor->role, ['traveler', 'admin'], true)
            && in_array($user->role, ['traveler', 'admin'], true);
    }

    private function ownsActiveAccount(User $actor, User $user): bool
    {
        return $actor->is_active && $user->is_active && $actor->is($user);
    }
}
