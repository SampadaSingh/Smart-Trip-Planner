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
        'source_type', 'external_id', 'linked_route_id', 'published_price', 'price_currency', 'price_basis',
        'accommodation_summary', 'meals_summary', 'transport_summary', 'inclusions', 'exclusions',
        'import_status', 'imported_at', 'source_hash', 'verified_fields', 'verified_by_user_id',
    ];

    public const SOURCE_TYPES = ['curated', 'web_reference', 'manual'];

    /** Package fields an administrator can confirm; a later import never overwrites a confirmed field. */
    public const REVIEWABLE_FIELDS = [
        'name', 'region', 'description', 'difficulty', 'typical_days', 'start_name', 'end_name', 'max_altitude_m',
        'total_distance_km', 'season_notes', 'permit_notes', 'published_price', 'price_currency', 'price_basis',
        'accommodation_summary', 'meals_summary', 'transport_summary', 'inclusions', 'exclusions',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'last_verified_at' => 'date',
            'total_distance_km' => 'float',
            'max_altitude_m' => 'integer',
            'typical_days' => 'integer',
            'published_price' => 'decimal:2',
            'inclusions' => 'array',
            'exclusions' => 'array',
            'verified_fields' => 'array',
            'imported_at' => 'datetime',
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

    /** For an imported reference package: the curated route it supplements. */
    public function linkedRoute(): BelongsTo
    {
        return $this->belongsTo(self::class, 'linked_route_id');
    }

    /** Imported reference packages that supplement this curated route. */
    public function referencePackages(): HasMany
    {
        return $this->hasMany(self::class, 'linked_route_id');
    }

    public function verifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by_user_id');
    }

    public function isWebReference(): bool
    {
        return $this->source_type === 'web_reference';
    }

    public function isVerified(): bool
    {
        return $this->readiness_status === 'verified';
    }

    /**
     * What an administrator still has to supply or confirm. Stage coordinates are required before a
     * package can be published, because trek plans and maps place every stop.
     *
     * @return array<string, string>
     */
    public function missingFields(): array
    {
        $stages = $this->relationLoaded('stages') ? $this->stages : $this->stages()->get();
        $missing = [];
        foreach (['region' => 'Region', 'difficulty' => 'Difficulty', 'typical_days' => 'Duration', 'start_name' => 'Start point',
            'end_name' => 'End point', 'max_altitude_m' => 'Maximum altitude', 'description' => 'Description'] as $field => $label) {
            $value = $this->{$field};
            if ($value === null || $value === '' || ($field === 'difficulty' && $value === 'unknown')) {
                $missing[$field] = $label;
            }
        }
        if ($this->isWebReference()) {
            if ($this->published_price === null || ! $this->price_currency) {
                $missing['published_price'] = 'Published price';
            }
            if (! $this->accommodation_summary && $stages->whereNotNull('accommodation')->isEmpty()) {
                $missing['accommodation'] = 'Accommodation';
            }
            if (! $this->meals_summary && $stages->whereNotNull('meals')->isEmpty()) {
                $missing['meals'] = 'Meals';
            }
        }
        if ($stages->isEmpty()) {
            $missing['stages'] = 'Day-wise stages';
        } else {
            $unplaced = $stages->filter(fn ($stage) => $stage->from_latitude === null || $stage->from_longitude === null
                || $stage->to_latitude === null || $stage->to_longitude === null);
            if ($unplaced->isNotEmpty()) {
                $missing['coordinates'] = 'Stop coordinates for day '.$unplaced->pluck('day_number')->unique()->implode(', ');
            }
            $untimed = $stages->filter(fn ($stage) => $stage->travel_mode === 'walk' && ! $stage->walking_duration_minutes && ! $stage->distance_km);
            if ($untimed->isNotEmpty()) {
                $missing['walking_time'] = 'Walking time or distance for day '.$untimed->pluck('day_number')->unique()->implode(', ');
            }
        }

        return $missing;
    }

    /**
     * Reasons an imported reference package cannot be published yet; empty when it can. Curated and
     * manually added packages keep their existing publishing rules.
     */
    public function publicationBlockers(): array
    {
        if (! $this->isWebReference()) {
            return [];
        }
        $blockers = array_intersect_key($this->missingFields(), array_flip(['stages', 'coordinates']));
        if (! $this->isVerified()) {
            $blockers['verification'] = 'An administrator must verify imported packages before they are published';
        }

        return $blockers;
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
