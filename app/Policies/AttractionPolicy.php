<?php

namespace App\Policies;

use App\Models\Attraction;
use App\Models\User;

class AttractionPolicy
{
    public function update(User $user, Attraction $attraction): bool
    {
        return $user->is_active && $user->hasRole('admin');
    }

    public function save(User $user, Attraction $attraction): bool
    {
        return $user->is_active && $user->hasRole('traveler') && $attraction->is_active && (bool) $attraction->destination?->is_active;
    }
}
