<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TransportMode extends Model
{
    protected $fillable = ['name', 'mode_code', 'description', 'is_active', 'routing_profile', 'speed_min_kph', 'speed_max_kph', 'estimated_speed_kph', 'distance_factor'];

    public function scopeSupported(Builder $query): Builder
    {
        return $query->where('is_active', true)->where(fn ($query) => $query
            ->whereIn('routing_profile', config('geographic.osrm.profiles', []))
            ->orWhere(fn ($query) => $query->whereNull('routing_profile')->whereBetween('estimated_speed_kph', [1, 120])->whereBetween('distance_factor', [1, 3])));
    }

    public function rates(): HasMany
    {
        return $this->hasMany(TransportRate::class);
    }

    public function routeFares(): HasMany
    {
        return $this->hasMany(TransportRouteFare::class);
    }

    public function isSupported(): bool
    {
        return $this->is_active && (in_array($this->routing_profile, config('geographic.osrm.profiles', []), true)
            || ($this->routing_profile === null && (float) $this->estimated_speed_kph >= 1 && (float) $this->estimated_speed_kph <= 120
                && (float) $this->distance_factor >= 1 && (float) $this->distance_factor <= 3));
    }

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'speed_min_kph' => 'decimal:2', 'speed_max_kph' => 'decimal:2',
            'estimated_speed_kph' => 'decimal:2', 'distance_factor' => 'decimal:2'];
    }
}
