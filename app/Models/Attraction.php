<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Attraction extends Model
{
    protected $fillable = ['destination_id', 'category_id', 'name', 'slug', 'place_type', 'description', 'latitude', 'longitude', 'estimated_visit_minutes', 'entrance_fee', 'fee_currency', 'indoor_outdoor', 'difficulty_level', 'osm_type', 'osm_id', 'source_provider', 'source_url', 'osm_tags', 'last_synced_at', 'data_source', 'verification_status', 'is_active', 'quality_score', 'popularity_score', 'accessibility_notes', 'seasonal_notes', 'image_path', 'source_name', 'last_verified_at', 'subcategory', 'address', 'opening_hours', 'website', 'phone', 'wikidata_id', 'wikipedia', 'coordinate_source', 'curated_fields', 'osm_snapshot'];

    public function sourcePlace(): ?Place
    {
        if ($this->osm_type === null || $this->osm_id === null) {
            return null;
        }

        return Place::where('osm_type', $this->osm_type)->where('osm_id', $this->osm_id)->first();
    }

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'latitude' => 'decimal:7', 'longitude' => 'decimal:7', 'entrance_fee' => 'decimal:2', 'quality_score' => 'decimal:2', 'popularity_score' => 'decimal:2', 'osm_tags' => 'array', 'osm_snapshot' => 'array', 'curated_fields' => 'array', 'last_synced_at' => 'datetime', 'last_verified_at' => 'date', 'osm_id' => 'integer'];
    }

    public function destination(): BelongsTo
    {
        return $this->belongsTo(Destination::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(AttractionCategory::class, 'category_id');
    }

    public function savedBy(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'saved_places')->withPivot('created_at');
    }
}
