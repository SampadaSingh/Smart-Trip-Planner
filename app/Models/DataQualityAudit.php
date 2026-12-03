<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DataQualityAudit extends Model
{
    protected $fillable = [
        'generated_by_user_id',
        'scope',
        'totals_json',
        'summary_json',
        'issues_json',
        'duration_ms',
    ];

    protected function casts(): array
    {
        return [
            'totals_json' => 'array',
            'summary_json' => 'array',
            'issues_json' => 'array',
            'duration_ms' => 'integer',
        ];
    }

    public function generatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'generated_by_user_id');
    }
}
