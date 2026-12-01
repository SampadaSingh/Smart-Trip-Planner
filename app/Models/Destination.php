<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Destination extends Model
{
    protected $fillable = ['parent_id', 'name', 'slug', 'destination_type', 'country_code', 'province', 'district', 'latitude', 'longitude', 'verification_source', 'verified_at', 'is_active', 'description', 'hero_image', 'best_season_notes', 'source_url'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'latitude' => 'decimal:7', 'longitude' => 'decimal:7', 'verified_at' => 'datetime'];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function attractions(): HasMany
    {
        return $this->hasMany(Attraction::class);
    }
}
