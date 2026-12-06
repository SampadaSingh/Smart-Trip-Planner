<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlaceReviewTask extends Model
{
    public const TASK_TYPES = [
        'field_conflict',
        'stale_record',
        'duplicate_conflict',
        'ambiguous_geocode',
        'boundary_check',
        'initial_review',
    ];

    protected $fillable = [
        'entity_type',
        'entity_id',
        'task_type',
        'field_name',
        'current_value',
        'proposed_value',
        'proposed_provider',
        'proposed_source_url',
        'proposed_source_license',
        'proposed_confidence',
        'import_batch_id',
        'reason',
        'status',
        'created_by_user_id',
        'resolved_by_user_id',
        'resolved_at',
        'resolution_notes',
    ];

    protected function casts(): array
    {
        return [
            'proposed_confidence' => 'decimal:2',
            'resolved_at' => 'datetime',
        ];
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function resolvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by_user_id');
    }
}
