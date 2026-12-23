<?php

namespace App\Services\Geographic;

use App\Algorithms\Haversine;
use App\Models\Attraction;
use App\Services\Planning\OpeningHoursService;
use App\Services\TravelPackages\VisitorType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class GeographicCatalogService
{
    public function __construct(
        private ?PlaceNameNormalizer $normalizer = null,
        private ?FactBackedDescriptionService $descriptions = null,
        private ?OpeningHoursService $openingHours = null,
    ) {
        $this->normalizer ??= new PlaceNameNormalizer;
        $this->descriptions ??= new FactBackedDescriptionService;
        $this->openingHours ??= new OpeningHoursService;
    }

    public function query(array $filters): Builder
    {
        $query = Attraction::query()
            ->with(['category', 'destination', 'media', 'aliases'])
            ->where('is_active', true)
            ->whereNull('merged_into_attraction_id')
            ->whereHas('destination', fn (Builder $q) => $q->where('is_active', true));

        if (! empty($filters['q'])) {
            $term = trim((string) $filters['q']);
            $like = '%'.addcslashes($term, '%_\\').'%';
            $normRaw = $this->normalizer->normalize($term);
            $normLike = $normRaw !== '' ? '%'.addcslashes($normRaw, '%_\\').'%' : null;
            $translitRaw = $this->normalizer->transliterationKey($term);
            $translitLike = $translitRaw !== '' ? '%'.addcslashes($translitRaw, '%_\\').'%' : null;

            $query->where(function (Builder $q) use ($like, $normLike, $translitLike): void {
                $q->where('name', 'like', $like)
                    ->orWhere('canonical_name', 'like', $like)
                    ->orWhere('local_name', 'like', $like);
                if ($normLike !== null) {
                    $q->orWhere('normalized_name', 'like', $normLike);
                }
                $q->orWhereHas('aliases', function (Builder $alias) use ($like, $normLike, $translitLike): void {
                    $alias->where('alias', 'like', $like);
                    if ($normLike !== null) {
                        $alias->orWhere('normalized_alias', 'like', $normLike);
                    }
                    if ($translitLike !== null) {
                        $alias->orWhere('transliteration_key', 'like', $translitLike);
                    }
                });
            });
        }

        $query->when($filters['category_id'] ?? null, fn (Builder $q, $id) => $q->where('category_id', $id))
            ->when($filters['destination_id'] ?? null, fn (Builder $q, $id) => $q->where('destination_id', $id))
            ->when($filters['max_duration_minutes'] ?? null, fn (Builder $q, $max) => $q->whereNotNull('estimated_visit_minutes')->where('estimated_visit_minutes', '<=', (int) $max))
            ->when($filters['indoor_outdoor'] ?? null, fn (Builder $q, $val) => $q->where('indoor_outdoor', $val))
            ->when(! empty($filters['family_friendly']), fn (Builder $q) => $q->whereIn('child_suitability', ['yes', 'suitable']))
            ->when(! empty($filters['accessible_only']), fn (Builder $q) => $q->where(fn (Builder $a) => $a->whereIn('mobility_suitability', ['yes', 'suitable'])->orWhere('wheelchair_accessible', 'yes')))
            ->when(! empty($filters['elderly_friendly']), fn (Builder $q) => $q->whereIn('elderly_suitability', ['yes', 'suitable']))
            ->when(! empty($filters['free_only']), fn (Builder $q) => $q->feeAtMost(0, VisitorType::current()))
            ->when(isset($filters['max_fee']) && $filters['max_fee'] !== '' && $filters['max_fee'] !== null, fn (Builder $q) => $q->feeAtMost((float) $filters['max_fee'], VisitorType::current()))
            ->when($filters['readiness_status'] ?? null, fn (Builder $q, $status) => $q->where('readiness_status', $status))
            ->when($filters['min_quality_score'] ?? null, fn (Builder $q, $score) => $q->where('quality_score', '>=', (int) $score));

        if (! empty($filters['verification_status'])) {
            $status = $filters['verification_status'];
            if (in_array($status, Attraction::READINESS_STATES, true)) {
                $query->where(fn (Builder $q) => $q->where('verification_status', $status)->orWhere('readiness_status', $status));
            } else {
                $query->where('verification_status', $status);
            }
        }

        if (isset($filters['latitude'], $filters['longitude'])) {
            $lat = (float) $filters['latitude'];
            $lng = (float) $filters['longitude'];
            $radius = (int) ($filters['radius'] ?? 10000);
            $latDelta = rad2deg($radius / Haversine::EARTH_RADIUS_METERS);
            $south = max(-90, $lat - $latDelta);
            $north = min(90, $lat + $latDelta);
            $lngDelta = $south <= -90 || $north >= 90 ? 180 : rad2deg(asin(min(1, sin($radius / Haversine::EARTH_RADIUS_METERS) / cos(deg2rad($lat)))));
            $query->whereBetween('latitude', [$south, $north])->whereBetween('longitude', [$lng - $lngDelta, $lng + $lngDelta]);
        }

        return $query;
    }

    public function searchPaginated(array $filters, int $perPage = 25): LengthAwarePaginator
    {
        $requiresRuntimeFilter = ! empty($filters['open_now'])
            || ! empty($filters['open_on'])
            || (isset($filters['latitude'], $filters['longitude']));

        if (! $requiresRuntimeFilter) {
            return $this->query($filters)
                ->orderBy('name')
                ->orderBy('id')
                ->paginate($perPage);
        }

        $candidates = $this->query($filters)->orderBy('name')->orderBy('id')->limit(1000)->get();
        $filtered = $this->applyRuntimeFilters($candidates, $filters);
        $page = max(1, (int) ($filters['page'] ?? request('page', 1)));

        return new LengthAwarePaginator(
            $filtered->forPage($page, $perPage)->values(),
            $filtered->count(),
            $perPage,
            $page,
            ['path' => request()->url(), 'query' => request()->query()]
        );
    }

    /**
     * @param  Collection<int, Attraction>  $places
     * @return Collection<int, Attraction>
     */
    public function applyRuntimeFilters(Collection $places, array $filters): Collection
    {
        if (isset($filters['latitude'], $filters['longitude'])) {
            $lat = (float) $filters['latitude'];
            $lng = (float) $filters['longitude'];
            $radius = (int) ($filters['radius'] ?? 10000);
            $places = $places->filter(function (Attraction $place) use ($lat, $lng, $radius): bool {
                if ($place->latitude === null || $place->longitude === null) {
                    return false;
                }
                $d = Haversine::meters($lat, $lng, (float) $place->latitude, (float) $place->longitude);
                if ($d > $radius) {
                    return false;
                }
                $place->setAttribute('distance_meters', round($d, 1));

                return true;
            })->sortBy('distance_meters')->values();
        }

        if (! empty($filters['open_now']) || ! empty($filters['open_on'])) {
            $targetDate = ! empty($filters['open_on']) ? (string) $filters['open_on'] : CarbonImmutable::now('Asia/Kathmandu')->toDateString();
            $checkNow = ! empty($filters['open_now']) && empty($filters['open_on']);
            $places = $places->filter(function (Attraction $place) use ($targetDate, $checkNow): bool {
                $availability = $this->openingHours->forDate($place, $targetDate);
                if (($availability['status'] ?? 'unknown') !== 'open') {
                    return false;
                }
                if (! $checkNow) {
                    return true;
                }
                $now = CarbonImmutable::now($place->hours_timezone ?: 'Asia/Kathmandu');
                foreach ($availability['windows'] ?? [] as $window) {
                    $opens = CarbonImmutable::parse($window['opens_at']);
                    $closes = CarbonImmutable::parse($window['closes_at']);
                    if ($now->betweenIncluded($opens, $closes)) {
                        return true;
                    }
                }

                return false;
            })->values();
        }

        return $places;
    }

    public function bounds(array $filters): array
    {
        $key = 'geographic.bounds.'.Cache::get('geographic.catalog_revision', 'initial').'.'.hash('sha256', json_encode([$filters, VisitorType::current()]));

        return Cache::remember($key, 60, function () use ($filters) {
            $places = $this->query($filters)->whereBetween('latitude', [$filters['south'], $filters['north']])
                ->where(function (Builder $query) use ($filters) {
                    if ($filters['west'] > $filters['east']) {
                        $query->where('longitude', '>=', $filters['west'])->orWhere('longitude', '<=', $filters['east']);
                    } else {
                        $query->whereBetween('longitude', [$filters['west'], $filters['east']]);
                    }
                })->orderBy('id')->limit(config('geographic.marker_limit', 250) + 1)->get();

            return [
                'data' => $places->take(config('geographic.marker_limit', 250))->map(fn (Attraction $place) => $this->serialize($place))->values()->all(),
                'truncated' => $places->count() > config('geographic.marker_limit', 250),
            ];
        });
    }

    public function serialize(Attraction $place): array
    {
        $primaryMedia = $place->primaryMedia();

        $imageUrl = null;
        $imageAttribution = null;
        if ($primaryMedia) {
            $imageUrl = $primaryMedia->displayUrl();
            $imageAttribution = $primaryMedia->formattedAttribution();
        } elseif ($place->image_path) {
            $imageUrl = asset($place->image_path);
        }

        $factSummary = ! filled($place->description) ? $this->descriptions->composeAttractionSummary($place) : null;

        return [
            'record_type' => 'attraction',
            'selection_key' => 'attraction:'.$place->id,
            'id' => $place->id,
            'name' => $place->name,
            'canonical_name' => $place->canonical_name,
            'local_name' => $place->local_name,
            'latitude' => $place->latitude === null ? null : (float) $place->latitude,
            'longitude' => $place->longitude === null ? null : (float) $place->longitude,
            'category' => $place->category?->name,
            'category_slug' => $place->category?->slug,
            'destination' => $place->destination?->name,
            'subcategory' => $place->subcategory,
            'address' => $place->address,
            'opening_hours' => $place->opening_hours,
            'hours_status' => $place->hours_status ?? 'unverified',
            'description' => $place->description,
            'short_description' => $place->short_description,
            'fact_summary' => $factSummary,
            'image_url' => $imageUrl,
            'image_attribution' => $imageAttribution,
            'media_license' => $primaryMedia?->license,
            'media_source_url' => $primaryMedia?->source_url,
            'estimated_visit_minutes' => $place->estimated_visit_minutes,
            'duration_is_estimated' => $place->estimated_visit_minutes !== null && ! in_array('estimated_visit_minutes', $place->curated_fields ?? [], true),
            'entrance_fee' => ($fee = $place->displayFee(VisitorType::current())) === null ? null : (float) $fee,
            'fee_currency' => $place->fee_currency,
            'fee_basis' => $place->fee_basis,
            'indoor_outdoor' => $place->indoor_outdoor ?? 'unknown',
            'child_suitability' => $place->child_suitability ?? 'unknown',
            'elderly_suitability' => $place->elderly_suitability ?? 'unknown',
            'mobility_suitability' => $place->mobility_suitability ?? 'unknown',
            'coordinate_source' => $place->coordinate_source,
            'source_provider' => $place->source_provider,
            'verification_status' => $place->verification_status,
            'readiness_status' => $place->readiness_status ?? 'draft',
            'quality_score' => (int) ($place->quality_score ?? 0),
            'last_verified_at' => $place->last_verified_at?->toIso8601String(),
            'last_synced_at' => $place->last_synced_at?->toIso8601String(),
            'url' => route('geographic.places.show', $place),
            'distance_meters' => isset($place->distance_meters) ? (float) $place->distance_meters : null,
        ];
    }

    public function invalidate(): void
    {
        Cache::forever('geographic.catalog_revision', (string) Str::uuid());
    }
}
