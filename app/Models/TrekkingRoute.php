<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TrekkingRoute extends Model
{
    protected $fillable = [
        'destination_id', 'name', 'slug', 'route_type', 'region', 'description', 'difficulty', 'typical_days',
        'season_notes', 'permit_notes', 'access_notes', 'start_name', 'end_name', 'max_altitude_m', 'total_distance_km',
        'source_name', 'source_url', 'last_verified_at', 'readiness_status', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'last_verified_at' => 'date',
            'total_distance_km' => 'float',
            'max_altitude_m' => 'integer',
            'typical_days' => 'integer',
        ];
    }

    public function destination(): BelongsTo
    {
        return $this->belongsTo(Destination::class);
    }

    public function stages(): HasMany
    {
        return $this->hasMany(TrekkingStage::class)->orderBy('stage_order');
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function isHike(): bool
    {
        return $this->route_type === 'hike';
    }

    /** Number of distinct route days (a day hike is one day even with several legs). */
    public function dayCount(): int
    {
        return (int) ($this->relationLoaded('stages') ? $this->stages->max('day_number') : $this->stages()->max('day_number'));
    }
}
