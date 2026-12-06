<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlaceDuplicateCandidate extends Model
{
    public const CONFIDENCE_LEVELS = [
        'exact_match',
        'strong_match',
        'possible_match',
        'conflict_requires_review',
    ];

    protected $fillable = [
        'left_type',
        'left_id',
        'right_type',
        'right_id',
        'confidence_level',
        'match_score',
        'distance_meters',
        'match_signals',
        'blocking_reasons',
        'status',
        'reviewed_by_user_id',
        'reviewed_at',
        'resolution_notes',
    ];

    protected function casts(): array
    {
        return [
            'match_score' => 'decimal:2',
            'distance_meters' => 'decimal:2',
            'match_signals' => 'array',
            'blocking_reasons' => 'array',
            'reviewed_at' => 'datetime',
        ];
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_user_id');
    }
}
