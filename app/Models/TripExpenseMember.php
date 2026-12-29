<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TripExpenseMember extends Model
{
    protected $fillable = ['trip_id', 'user_id', 'name', 'email', 'status'];

    /** People who turned an invitation down or were removed are no longer part of the trip. */
    public const GONE = ['declined', 'revoked'];

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    /**
     * Invitations waiting for this person: those addressed to their account, and those sent to their
     * email address before they had one.
     */
    public function scopeInvitationsFor(Builder $query, User $user): void
    {
        $query->where('status', 'pending')
            ->where(fn (Builder $mine) => $mine->where('user_id', $user->id)
                ->orWhere(fn (Builder $byEmail) => $byEmail->whereNull('user_id')->where('email', mb_strtolower($user->email))))
            ->whereHas('trip', fn (Builder $trip) => $trip->whereNull('archived_at'));
    }
}
