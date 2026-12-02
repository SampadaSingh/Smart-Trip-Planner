<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AttractionDateException extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['exception_date' => 'date', 'verified_at' => 'date', 'interval_order' => 'integer', 'is_closed' => 'boolean', 'is_all_day' => 'boolean', 'closes_next_day' => 'boolean'];
    }
}
