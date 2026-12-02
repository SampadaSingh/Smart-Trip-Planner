<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OsmImportLog extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['statistics' => 'array', 'samples' => 'array', 'started_at' => 'datetime', 'heartbeat_at' => 'datetime', 'finished_at' => 'datetime'];
    }
}
