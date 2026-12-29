<?php

namespace App\Models;

use App\Services\Geographic\PlaceNameNormalizer;
use App\Support\VisitorText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class Attraction extends Model
{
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

    public const SUITABILITY_VALUES = ['yes', 'limited', 'no', 'unknown'];

    protected $fillable = [
        'destination_id',
        'category_id',
        'name',
        'canonical_name',
        'normalized_name',
        'local_name',
        'slug',
        'place_type',
        'description',
        'short_description',
        'visitor_notes',
        'latitude',
        'longitude',
        'geometry_type',
        'geometry_json',
        'estimated_visit_minutes',
        'entrance_fee',
        'nepali_entrance_fee',
        'fee_currency',
        'fee_verified_at',
        'indoor_outdoor',
        'difficulty_level',
        'child_suitability',
        'elderly_suitability',
        'mobility_suitability',
        'wheelchair_accessible',
        'osm_type',
        'osm_id',
        'source_provider',
        'source_url',
        'osm_tags',
        'last_synced_at',
        'data_source',
        'source_license',
        'import_batch_id',
        'first_seen_at',
        'last_seen_at',
        'verification_status',
        'readiness_status',
        'is_active',
        'is_stale',
        'stale_detected_at',
        'stale_reason',
        'quality_score',
        'confidence_score',
        'completeness_details',
        'popularity_score',
        'accessibility_notes',
        'seasonal_notes',
        'image_path',
        'source_name',
        'last_verified_at',
        'last_human_reviewed_at',
        'reviewed_by_user_id',
        'rejected_reason',
        'merged_into_attraction_id',
        'subcategory',
        'address',
        'opening_hours',
        'website',
        'phone',
        'email',
        'contact_notes',
        'wikidata_id',
        'wikipedia',
        'commons_image_url',
        'geonames_id',
        'official_source_id',
        'ntb_reference',
        'coordinate_source',
        'curated_fields',
        'osm_snapshot',
        'fee_basis',
        'fee_source_notes',
        'duration_source_notes',
        'coordinate_notes',
        'coordinates_verified_at',
        'hours_status',
        'hours_timezone',
        'hours_source_notes',
        'hours_verified_at',
    ];

    protected function casts(): array
    {
        return [
            'coordinates_verified_at' => 'date',
            'hours_verified_at' => 'date',
            'fee_verified_at' => 'date',
            'is_active' => 'boolean',
            'is_stale' => 'boolean',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'entrance_fee' => 'decimal:2',
            'nepali_entrance_fee' => 'decimal:2',
            'quality_score' => 'decimal:2',
            'confidence_score' => 'decimal:2',
            'popularity_score' => 'decimal:2',
            'osm_tags' => 'array',
            'osm_snapshot' => 'array',
            'geometry_json' => 'array',
            'completeness_details' => 'array',
            'curated_fields' => 'array',
            'last_synced_at' => 'datetime',
            'first_seen_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'stale_detected_at' => 'datetime',
            'last_verified_at' => 'date',
            'last_human_reviewed_at' => 'datetime',
            'osm_id' => 'integer',
            'geonames_id' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Attraction $place): void {
            $columns = array_flip($place->getConnection()->getSchemaBuilder()->getColumnListing($place->getTable()));
            $has = static fn (string $column): bool => isset($columns[$column]);

            $normalizer = app(PlaceNameNormalizer::class);
            if ($has('normalized_name') && ($place->isDirty('name') || blank($place->normalized_name))) {
                $place->normalized_name = $normalizer->normalizeForComparison($place->name);
            }
            if ($has('canonical_name') && blank($place->canonical_name)) {
                $place->canonical_name = $normalizer->canonicalName((string) $place->name);
            }

            if (! $has('readiness_status')) {
                return;
            }

            if ($place->isDirty('readiness_status')) {
                match ($place->readiness_status) {
                    'published' => [
                        $place->verification_status = 'verified',
                        $place->is_active = true,
                        $has('is_stale') ? ($place->is_stale = false) : null,
                    ],
                    'verified' => [
                        $place->verification_status = 'verified',
                        $has('is_stale') ? ($place->is_stale = false) : null,
                    ],
                    'needs_review' => [
                        $place->verification_status = $place->isDirty('verification_status')
                            ? $place->verification_status
                            : 'needs_review',
                    ],
                    'stale' => [
                        $has('is_stale') ? ($place->is_stale = true) : null,
                        $has('stale_detected_at') ? ($place->stale_detected_at ??= now()) : null,
                    ],
                    'rejected' => [
                        $place->is_active = false,
                        $place->verification_status = 'unverified',
                    ],
                    'archived' => [
                        $place->is_active = false,
                    ],
                    default => null,
                };
            } elseif ($place->isDirty('verification_status') || $place->isDirty('is_active') || ($has('is_stale') && $place->isDirty('is_stale')) || ! $place->exists) {
                $isActive = $place->is_active ?? true;
                $status = $place->verification_status ?? 'unverified';
                $place->readiness_status = match (true) {
                    ! $isActive && in_array($place->readiness_status, ['rejected', 'archived'], true) => $place->readiness_status,
                    ! $isActive => 'archived',
                    $has('is_stale') && (bool) $place->is_stale => 'stale',
                    $status === 'verified' => $place->readiness_status === 'published' ? 'published' : 'verified',
                    $status === 'needs_review' => 'needs_review',
                    ($place->data_source ?? 'osm') === 'osm' || ($place->source_provider ?? '') === 'osm' => 'imported',
                    default => 'draft',
                };
            }
        });
    }

    protected function description(): Attribute
    {
        return Attribute::get(fn (?string $value, array $attributes) => VisitorText::clean($value, $attributes['name'] ?? null));
    }

    protected function shortDescription(): Attribute
    {
        return Attribute::get(fn (?string $value, array $attributes) => VisitorText::clean($value, $attributes['name'] ?? null));
    }

    protected function visitorNotes(): Attribute
    {
        return Attribute::get(fn (?string $value) => VisitorText::clean($value));
    }

    /** What visitors read. Administrators and the planning checks use the full `accessibility_notes`. */
    public function visitorAccessibility(): ?string
    {
        return VisitorText::clean($this->accessibility_notes);
    }

    public function sourcePlace(): ?Place
    {
        if ($this->osm_type === null || $this->osm_id === null) {
            return null;
        }

        return Place::where('osm_type', $this->osm_type)->where('osm_id', $this->osm_id)->first();
    }

    public function destination(): BelongsTo
    {
        return $this->belongsTo(Destination::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(AttractionCategory::class, 'category_id');
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(InterestTag::class, 'attraction_tags', 'attraction_id', 'tag_id')->withPivot('weight');
    }

    public function weeklyHours(): HasMany
    {
        return $this->hasMany(AttractionOpeningHour::class)->orderBy('day_of_week')->orderBy('interval_order');
    }

    public function dateExceptions(): HasMany
    {
        return $this->hasMany(AttractionDateException::class)->orderBy('exception_date')->orderBy('interval_order');
    }

    public function savedBy(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'saved_places')->withPivot('created_at');
    }

    public function aliases(): HasMany
    {
        return $this->hasMany(PlaceAlias::class, 'entity_id')->where('entity_type', 'attraction');
    }

    public function provenances(): HasMany
    {
        return $this->hasMany(PlaceFieldProvenance::class, 'entity_id')->where('entity_type', 'attraction');
    }

    public function media(): HasMany
    {
        return $this->hasMany(PlaceMedia::class, 'attraction_id')->orderByDesc('is_primary')->orderBy('id');
    }

    public function primaryMedia(): ?PlaceMedia
    {
        $media = $this->relationLoaded('media')
            ? $this->media->where('is_active', true)->first()
            : $this->media()->where('is_active', true)->first();

        return $media;
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_user_id');
    }

    public function mergedInto(): BelongsTo
    {
        return $this->belongsTo(self::class, 'merged_into_attraction_id');
    }

    public function isReadyForItinerary(): bool
    {
        return (bool) $this->is_active
            && ! (bool) $this->is_stale
            && $this->verification_status === 'verified'
            && in_array($this->readiness_status, ['verified', 'published'], true);
    }

    /** The ticket this visitor pays. A Nepali ticket that is not recorded falls back to the standard one. */
    /** The best photo we hold: reviewed media, a local file, then the Wikimedia Commons image. */
    public function photoUrl(): ?string
    {
        $url = $this->primaryMedia()?->displayUrl() ?? ($this->image_path ? asset($this->image_path) : null);
        if ($url !== null || blank($this->commons_image_url)) {
            return $url;
        }
        // Wikimedia serves a resized copy on request; the originals are several megabytes each.
        $resize = str_contains($this->commons_image_url, '/wiki/Special:FilePath/') && ! str_contains($this->commons_image_url, '?');

        return $resize ? $this->commons_image_url.'?width=640' : $this->commons_image_url;
    }

    public function feeFor(?string $nationality): ?string
    {
        return $nationality === 'nepali' ? $this->nepali_entrance_fee ?? $this->entrance_fee : $this->entrance_fee;
    }

    /** The fee to display. Without a nationality, a price that differs by nationality is not shown. */
    public function displayFee(?string $nationality): ?string
    {
        $differs = $this->nepali_entrance_fee !== null && (float) $this->nepali_entrance_fee !== (float) $this->entrance_fee;

        return ! $nationality && $differs ? null : $this->feeFor($nationality);
    }

    /** Known admission no higher than the limit, for this visitor. */
    public function scopeFeeAtMost(Builder $query, float $limit, ?string $nationality): void
    {
        $column = $nationality === 'nepali' ? DB::raw('COALESCE(nepali_entrance_fee, entrance_fee)') : 'entrance_fee';
        $query->whereNotNull('entrance_fee')->where($column, '<=', $limit);
    }
}
