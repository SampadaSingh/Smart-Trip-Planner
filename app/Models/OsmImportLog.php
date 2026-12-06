<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OsmImportLog extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'statistics' => 'array',
            'samples' => 'array',
            'error_report' => 'array',
            'duration_ms' => 'integer',
            'is_dry_run' => 'boolean',
            'started_at' => 'datetime',
            'heartbeat_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }
}
