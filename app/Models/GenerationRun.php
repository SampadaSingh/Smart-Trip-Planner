<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GenerationRun extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'input_revision' => 'integer',
            'input_snapshot' => 'array',
            'diagnostics' => 'array',
            'attempts' => 'integer',
            'lease_until' => 'datetime',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }
}
