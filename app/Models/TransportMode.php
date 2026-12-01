<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TransportMode extends Model
{
    protected $fillable = ['name', 'mode_code', 'description', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
