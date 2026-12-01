<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InterestTag extends Model
{
    protected $fillable = ['name', 'slug', 'description', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
