<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AttractionOpeningHour extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['day_of_week' => 'integer', 'interval_order' => 'integer', 'is_closed' => 'boolean', 'is_all_day' => 'boolean', 'closes_next_day' => 'boolean'];
    }
}
