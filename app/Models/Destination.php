<?php

namespace App\Models;

use App\Services\Geographic\PlaceNameNormalizer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Destination extends Model
{
    public const DESTINATION_TYPES = [
        'country',
        'province',
        'district',
        'city',
        'town',
        'village',
        'region',
        'national_park',
        'heritage_area',
        'trekking_region',
        'pilgrimage_area',
        'locality',
        'area',
        'other',
    ];

    public const STATUSES = ['active', 'pending_review', 'verified', 'published', 'rejected', 'archived'];

    public const READINESS_STATES = [
        'draft',
        'imported',
        'needs_review',
        'verified',
        'published',
        'stale',
        'rejected',
        'archived',
    ];

    protected $fillable = [
        'parent_id',
        'name',
        'canonical_name',
        'normalized_name',
        'slug',
        'destination_type',
        'country_code',
        'province',
        'district',
        'municipality',
        'latitude',
        'longitude',
        'bbox_south',
        'bbox_west',
        'bbox_north',
        'bbox_east',
        'service_area_geojson',
        'official_website',
        'authority_reference',
        'wikidata_id',
        'geonames_id',
        'osm_type',
        'osm_id',
        'data_source',
        'source_license',
        'import_batch_id',
        'first_seen_at',
        'last_seen_at',
        'verification_source',
        'verified_at',
        'is_active',
        'status',
        'readiness_status',
        'quality_score',
        'completeness_details',
        'last_human_reviewed_at',
        'reviewed_by_user_id',
        'rejection_reason',
        'stale_reason',
        'stale_detected_at',
        'description',
        'hero_image',
        'best_season_notes',
        'source_url',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'bbox_south' => 'decimal:7',
            'bbox_west' => 'decimal:7',
            'bbox_north' => 'decimal:7',
            'bbox_east' => 'decimal:7',
            'service_area_geojson' => 'array',
            'completeness_details' => 'array',
            'quality_score' => 'decimal:2',
            'geonames_id' => 'integer',
            'osm_id' => 'integer',
            'verified_at' => 'datetime',
            'first_seen_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'last_human_reviewed_at' => 'datetime',
            'stale_detected_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Destination $destination): void {
            $columns = array_flip($destination->getConnection()->getSchemaBuilder()->getColumnListing($destination->getTable()));
            $has = static fn (string $column): bool => isset($columns[$column]);

            $normalizer = app(PlaceNameNormalizer::class);
            if ($has('normalized_name') && ($destination->isDirty('name') || blank($destination->normalized_name))) {
                $destination->normalized_name = $normalizer->normalizeForComparison($destination->name);
            }
            if ($has('canonical_name') && blank($destination->canonical_name)) {
                $destination->canonical_name = $normalizer->canonicalName((string) $destination->name);
            }
            if ($has('osm_id') && $destination->osm_id === null && is_string($destination->source_url)
                && preg_match('#^https?://(?:www\.)?openstreetmap\.org/(node|way|relation)/(\d+)#i', $destination->source_url, $match)) {
                if ($has('osm_type')) {
                    $destination->osm_type = strtolower($match[1]);
                }
                $destination->osm_id = (int) $match[2];
                if ($has('data_source')) {
                    $destination->data_source ??= 'osm';
                }
                if ($has('source_license')) {
                    $destination->source_license ??= 'ODbL-1.0';
                }
            }

            if ($has('status')) {
                if ($destination->isDirty('status') && ! $destination->isDirty('is_active')) {
                    $destination->is_active = in_array($destination->status, ['active', 'verified', 'published'], true);
                } elseif ($destination->isDirty('is_active') && ! $destination->isDirty('status')) {
                    $destination->status = $destination->is_active
                        ? 'active'
                        : ($destination->status === 'rejected' ? 'rejected' : 'archived');
                } elseif (! $destination->exists && ! $destination->isDirty('status')) {
                    $destination->status = ($destination->is_active ?? true) ? 'active' : 'archived';
                }
            }

            if ($has('readiness_status')) {
                if ($has('status') && $destination->isDirty('status') && ! $destination->isDirty('readiness_status')) {
                    $destination->readiness_status = match ($destination->status) {
                        'rejected' => 'rejected',
                        'archived' => 'archived',
                        'pending_review' => 'needs_review',
                        'verified' => 'verified',
                        'published' => 'published',
                        default => $destination->verified_at !== null
                            ? 'verified'
                            : (($destination->data_source ?? '') === 'osm' ? 'imported' : 'draft'),
                    };
                } elseif (! $destination->exists && ! $destination->isDirty('readiness_status')) {
                    $destination->readiness_status = $destination->verified_at !== null
                        ? 'verified'
                        : (($destination->is_active ?? true) === false
                            ? 'archived'
                            : (($destination->data_source ?? '') === 'osm' ? 'imported' : 'draft'));
                }
            }
        });
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function attractions(): HasMany
    {
        return $this->hasMany(Attraction::class);
    }

    public function aliases(): HasMany
    {
        return $this->hasMany(PlaceAlias::class, 'entity_id')->where('entity_type', 'destination');
    }

    public function provenances(): HasMany
    {
        return $this->hasMany(PlaceFieldProvenance::class, 'entity_id')->where('entity_type', 'destination');
    }

    public function media(): HasMany
    {
        return $this->hasMany(PlaceMedia::class, 'destination_id');
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_user_id');
    }
}
