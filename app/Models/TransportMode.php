<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TransportMode extends Model
{
    protected $fillable = ['name', 'mode_code', 'description', 'is_active', 'routing_profile'];

    public function scopeSupported(Builder $query): Builder
    {
        return $query->where('is_active', true)->whereIn('routing_profile', config('geographic.osrm.profiles', []));
    }

    public function rates(): HasMany
    {
        return $this->hasMany(TransportRate::class);
    }

    public function isSupported(): bool
    {
        return $this->is_active && in_array($this->routing_profile, config('geographic.osrm.profiles', []), true);
    }

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
