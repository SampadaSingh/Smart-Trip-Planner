<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OsmImportRun extends Model
{
    protected $fillable = [
        'requested_by_user_id',
        'destination_id',
        'operation',
        'scope',
        'fingerprint',
        'status',
        'counters',
        'error',
        'attempts',
        'heartbeat_at',
        'started_at',
        'finished_at',
        'source_provider',
        'source_timestamp',
        'duration_ms',
        'is_dry_run',
        'snapshot_version',
        'error_report',
    ];

    protected function casts(): array
    {
        return [
            'scope' => 'array',
            'counters' => 'array',
            'error_report' => 'array',
            'attempts' => 'integer',
            'duration_ms' => 'integer',
            'is_dry_run' => 'boolean',
            'heartbeat_at' => 'datetime',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'source_timestamp' => 'datetime',
        ];
    }

    public function destination(): BelongsTo
    {
        return $this->belongsTo(Destination::class);
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_user_id');
    }
}
