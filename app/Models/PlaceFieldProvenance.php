<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlaceFieldProvenance extends Model
{
    protected $fillable = [
        'entity_type',
        'entity_id',
        'field_name',
        'provider',
        'source_url',
        'source_identifier',
        'retrieved_at',
        'source_license',
        'data_version',
        'import_batch_id',
        'confidence_score',
        'precedence_rank',
        'review_status',
        'reviewed_by_user_id',
        'reviewed_at',
        'field_value_snapshot',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'retrieved_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'confidence_score' => 'decimal:2',
            'precedence_rank' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_user_id');
    }
}
