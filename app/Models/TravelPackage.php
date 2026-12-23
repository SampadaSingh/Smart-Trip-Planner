<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** A published package of an external operator. Travellers see it only when reviewed and published. */
class TravelPackage extends Model
{
    public const TYPES = ['trek' => 'Trek', 'expedition' => 'Expedition', 'tour' => 'Tour', 'cultural_tour' => 'Cultural tour'];

    public const IMPORT_STATUSES = ['created' => 'Created', 'updated' => 'Updated', 'unchanged' => 'Unchanged',
        'source_changed' => 'Source changed', 'source_removed' => 'No longer listed'];

    /** Fields an administrator can correct; a later import keeps the corrected value. */
    public const EDITABLE_FIELDS = ['name', 'package_type', 'region', 'description', 'difficulty', 'duration_days', 'max_altitude_m',
        'best_season', 'accommodation_summary', 'meals_summary', 'transport_summary', 'permit_notes', 'linked_route_id'];

    private const EXPECTED = ['description' => 'Description', 'duration_days' => 'Duration', 'region' => 'Region',
        'start_name' => 'Start point', 'end_name' => 'End point', 'difficulty_label' => 'Difficulty', 'max_altitude_m' => 'Maximum altitude',
        'published_price' => 'Price', 'price_currency' => 'Price currency', 'price_basis' => 'Price basis', 'best_season' => 'Best season',
        'accommodation_summary' => 'Accommodation', 'meals_summary' => 'Meals', 'transport_summary' => 'Transport',
        'inclusions' => 'Inclusions', 'exclusions' => 'Exclusions'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'source_categories' => 'array', 'inclusions' => 'array', 'exclusions' => 'array', 'missing_fields' => 'array',
            'import_warnings' => 'array', 'locked_fields' => 'array', 'is_published' => 'boolean', 'published_price' => 'decimal:2',
            'duration_days' => 'integer', 'duration_nights' => 'integer', 'max_altitude_m' => 'integer',
            'price_valid_until' => 'date', 'reviewed_at' => 'datetime', 'imported_at' => 'datetime', 'source_modified_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function days(): HasMany
    {
        return $this->hasMany(TravelPackageDay::class)->orderBy('source_order');
    }

    public function images(): HasMany
    {
        return $this->hasMany(TravelPackageImage::class)->orderBy('source_order');
    }

    public function primaryImage(): HasOne
    {
        return $this->hasOne(TravelPackageImage::class)->where('is_primary', true);
    }

    public function localPrice(): HasOne
    {
        return $this->hasOne(TravelPackageLocalPrice::class);
    }

    public function linkedRoute(): BelongsTo
    {
        return $this->belongsTo(TrekkingRoute::class, 'linked_route_id');
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_user_id');
    }

    /** The only packages a traveller may see. */
    public function scopeVisible(Builder $query): void
    {
        $query->where('is_published', true)->where('review_status', 'reviewed');
    }

    /** Same relation name the trek planner reads from a trekking reference. */
    public function stages(): HasMany
    {
        return $this->days();
    }

    /** Same name the trek planner reads from a verified trekking reference. */
    protected function lastVerifiedAt(): Attribute
    {
        return Attribute::get(fn () => $this->reviewed_at);
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->package_type] ?? ucfirst(str_replace('_', ' ', $this->package_type));
    }

    /** Who published the package and when its page last changed; the import date when the source gave none. */
    public function sourceText(): ?string
    {
        $updated = $this->source_modified_at ?? $this->imported_at;

        return $this->source_name ? 'Source: '.$this->source_name.($updated ? ' · Updated '.$updated->format('j M Y') : '') : null;
    }

    public function isReviewed(): bool
    {
        return $this->review_status === 'reviewed';
    }

    public function difficultyText(): ?string
    {
        return $this->difficulty_label ?? ($this->difficulty ? ucfirst($this->difficulty) : null);
    }

    /** Long expeditions are published as fewer entries than days; null when every day has its own. */
    public function groupedDaysNote(): ?string
    {
        $entries = $this->days->count();

        return $entries > 0 && $this->duration_days > $entries
            ? 'This '.$this->duration_days.'-day package is described in '.$entries.' entries, so one entry can cover several days.' : null;
    }

    public function priceText(): ?string
    {
        if ($this->published_price === null || $this->price_currency === null) {
            return null;
        }
        $amount = (float) $this->published_price;

        return $this->price_currency.' '.number_format($amount, floor($amount) === $amount ? 0 : 2);
    }

    /** @return array<string, string> Field => label for everything the source did not state. */
    public function missingFields(): array
    {
        $missing = array_filter(self::EXPECTED, fn ($label, $field) => blank($this->{$field}), ARRAY_FILTER_USE_BOTH);
        if ($this->difficulty) {
            unset($missing['difficulty_label']);
        }
        if ($this->days()->doesntExist()) {
            $missing['days'] = 'Day-by-day itinerary';
        }

        return $missing;
    }

    /** Reasons the package cannot be published yet; empty when it can. */
    public function publicationBlockers(): array
    {
        return array_filter([
            'review' => $this->isReviewed() ? null : 'An administrator must review imported packages before they are published',
            'days' => $this->days()->exists() ? null : 'The package has no day-by-day itinerary',
        ]);
    }
}
