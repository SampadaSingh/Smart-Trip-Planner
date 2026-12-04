<?php

namespace App\Services\Geographic;

use App\Algorithms\Haversine;
use App\Models\Attraction;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;

class NearbyPlacesService
{
    public function __construct(private ?PlaceNameNormalizer $normalizer = null)
    {
        $this->normalizer ??= new PlaceNameNormalizer;
    }

    public function search(float $latitude, float $longitude, int $radius, array $filters = []): array
    {
        Haversine::validate($latitude, $longitude);
        if ($radius < 1 || $radius > config('geographic.max_radius_meters', 25000)) {
            throw new InvalidArgumentException('Choose a nearby radius between 1 and 25000 meters.');
        }
        $latitudeDelta = rad2deg($radius / Haversine::EARTH_RADIUS_METERS);
        $south = max(-90, $latitude - $latitudeDelta);
        $north = min(90, $latitude + $latitudeDelta);
        $query = Attraction::query()
            ->where('is_active', true)
            ->whereNull('merged_into_attraction_id')
            ->whereHas('destination', fn ($destination) => $destination->where('is_active', true))
            ->whereBetween('latitude', [$south, $north])
            ->whereNotNull('longitude')
            ->with(['category', 'destination', 'media', 'aliases']);

        if ($south > -90 && $north < 90) {
            $longitudeDelta = rad2deg(asin(min(1, sin($radius / Haversine::EARTH_RADIUS_METERS) / cos(deg2rad($latitude)))));
            $west = $longitude - $longitudeDelta;
            $east = $longitude + $longitudeDelta;
            if ($west < -180) {
                $query->where(fn ($part) => $part->where('longitude', '>=', $west + 360)->orWhere('longitude', '<=', $east));
            } elseif ($east > 180) {
                $query->where(fn ($part) => $part->where('longitude', '>=', $west)->orWhere('longitude', '<=', $east - 360));
            } else {
                $query->whereBetween('longitude', [$west, $east]);
            }
        }
        if (isset($filters['destination_id'])) {
            $query->where('destination_id', $filters['destination_id']);
        }
        if (is_string($filters['q'] ?? null) && trim($filters['q']) !== '') {
            $term = mb_substr(trim($filters['q']), 0, 120);
            $like = '%'.addcslashes($term, '%_\\').'%';
            $normRaw = $this->normalizer->normalize($term);
            $norm = $normRaw !== '' ? '%'.addcslashes($normRaw, '%_\\').'%' : null;
            $translitRaw = $this->normalizer->transliterationKey($term);
            $translit = $translitRaw !== '' ? '%'.addcslashes($translitRaw, '%_\\').'%' : null;
            $query->where(function (Builder $q) use ($like, $norm, $translit): void {
                $q->where('name', 'like', $like)
                    ->orWhere('canonical_name', 'like', $like)
                    ->orWhere('local_name', 'like', $like);
                if ($norm !== null) {
                    $q->orWhere('normalized_name', 'like', $norm);
                }
                $q->orWhereHas('aliases', function (Builder $a) use ($like, $norm, $translit): void {
                    $a->where('alias', 'like', $like);
                    if ($norm !== null) {
                        $a->orWhere('normalized_alias', 'like', $norm);
                    }
                    if ($translit !== null) {
                        $a->orWhere('transliteration_key', 'like', $translit);
                    }
                });
            });
        }
        if (isset($filters['category_id'])) {
            $query->where('category_id', $filters['category_id'])
                ->whereHas('category', fn ($category) => $category->where('is_active', true));
        }
        if (! empty($filters['category'])) {
            $query->whereHas('category', fn ($category) => $category->where('slug', $filters['category'])->where('is_active', true));
        }
        if (! empty($filters['max_duration_minutes'])) {
            $query->whereNotNull('estimated_visit_minutes')->where('estimated_visit_minutes', '<=', (int) $filters['max_duration_minutes']);
        }
        if (! empty($filters['indoor_outdoor'])) {
            $query->where('indoor_outdoor', $filters['indoor_outdoor']);
        }
        if (! empty($filters['family_friendly'])) {
            $query->whereIn('child_suitability', ['yes', 'suitable']);
        }
        if (! empty($filters['accessible_only'])) {
            $query->where(fn (Builder $a) => $a->whereIn('mobility_suitability', ['yes', 'suitable'])->orWhere('wheelchair_accessible', 'yes'));
        }
        if (! empty($filters['elderly_friendly'])) {
            $query->whereIn('elderly_suitability', ['yes', 'suitable']);
        }
        if (! empty($filters['free_only'])) {
            $query->whereNotNull('entrance_fee')->where('entrance_fee', '=', 0);
        }
        if (isset($filters['max_fee']) && $filters['max_fee'] !== '' && $filters['max_fee'] !== null) {
            $query->whereNotNull('entrance_fee')->where('entrance_fee', '<=', (float) $filters['max_fee']);
        }
        if (! empty($filters['verification_status'])) {
            $status = $filters['verification_status'];
            $query->where(fn (Builder $q) => $q->where('verification_status', $status)->orWhere('readiness_status', $status));
        }
        if (! empty($filters['min_quality_score'])) {
            $query->where('quality_score', '>=', (int) $filters['min_quality_score']);
        }

        $limit = min((int) config('geographic.marker_limit', 250), max(1, (int) ($filters['limit'] ?? config('geographic.page_size', 25))));
        $candidateLimit = max($limit, (int) config('geographic.max_nearby_candidates', 2000));
        $candidates = $query->orderBy('id')->limit($candidateLimit + 1)->get();
        $truncated = $candidates->count() > $candidateLimit;
        $places = $candidates->take($candidateLimit)->filter(function (Attraction $place) use ($latitude, $longitude, $radius): bool {
            try {
                $distance = Haversine::meters($latitude, $longitude, (float) $place->latitude, (float) $place->longitude);
            } catch (InvalidArgumentException) {
                return false;
            }
            $place->setAttribute('distance_meters', round($distance, 1));
            $place->setAttribute('distance_type', 'great_circle');

            return $distance <= $radius;
        })->sortBy('distance_meters')->values();

        return ['data' => $places->take($limit)->all(), 'truncated' => $truncated || $places->count() > $limit];
    }
}
