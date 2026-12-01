<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserPreference extends Model
{
    protected $fillable = [
        'user_id',
        'default_travel_pace',
        'default_currency',
        'indoor_outdoor_preference',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
