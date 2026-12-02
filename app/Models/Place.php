<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Place extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['names' => 'array', 'osm_tags' => 'array', 'geometry' => 'array', 'latitude' => 'float', 'longitude' => 'float', 'imported_at' => 'datetime', 'last_synced_at' => 'datetime', 'osm_updated_at' => 'datetime'];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(PlaceCategory::class, 'place_category_id');
    }
}
