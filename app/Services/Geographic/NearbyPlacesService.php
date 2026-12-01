<?php

namespace App\Services\Geographic;

use App\Algorithms\Haversine;
use App\Models\Attraction;
use InvalidArgumentException;

class NearbyPlacesService
{
    public function search(float $latitude, float $longitude, int $radius, array $filters = []): array
    {
        Haversine::validate($latitude, $longitude);
        if ($radius < 1 || $radius > config('geographic.max_radius_meters', 25000)) {
            throw new InvalidArgumentException('Choose a nearby radius between 1 and 25000 meters.');
        }
        $latitudeDelta = rad2deg($radius / Haversine::EARTH_RADIUS_METERS);
        $south = max(-90, $latitude - $latitudeDelta);
        $north = min(90, $latitude + $latitudeDelta);
        $query = Attraction::query()->where('is_active', true)
            ->whereHas('destination', fn ($destination) => $destination->where('is_active', true))
            ->whereBetween('latitude', [$south, $north])->whereNotNull('longitude')
            ->with(['category', 'destination']);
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
            $query->where('name', 'like', '%'.addcslashes(mb_substr(trim($filters['q']), 0, 120), '%_\\').'%');
        }
        if (isset($filters['category_id'])) {
            $query->where('category_id', $filters['category_id'])
                ->whereHas('category', fn ($category) => $category->where('is_active', true));
        }
        if (! empty($filters['category'])) {
            $query->whereHas('category', fn ($category) => $category->where('slug', $filters['category'])->where('is_active', true));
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
