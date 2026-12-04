<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Place extends Model
{
    protected $guarded = ['id'];

    public function displayName(?string $locale = 'en'): string
    {
        return ($locale === 'en' ? $this->name_en : null) ?: ($this->names[$locale] ?? null) ?: $this->name;
    }

    public function attraction(): ?Attraction
    {
        return Attraction::where('osm_type', $this->osm_type)->where('osm_id', $this->osm_id)->first();
    }

    protected function casts(): array
    {
        return [
            'names' => 'array',
            'osm_tags' => 'array',
            'geometry' => 'array',
            'latitude' => 'float',
            'longitude' => 'float',
            'imported_at' => 'datetime',
            'last_synced_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'stale_detected_at' => 'datetime',
            'osm_updated_at' => 'datetime',
            'is_stale' => 'boolean',
            'geonames_id' => 'integer',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(PlaceCategory::class, 'place_category_id');
    }
}
