<?php

namespace App\Services\Geographic;

use App\Algorithms\Haversine;
use App\Models\Place;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class PlaceSearchService
{
    private const SUMMARY = ['id', 'osm_type', 'osm_id', 'name', 'name_en', 'names', 'place_category_id', 'subcategory', 'latitude', 'longitude', 'coordinate_source', 'city', 'country_code', 'last_synced_at'];

    public function __construct(private ?PlaceNameNormalizer $normalizer = null)
    {
        $this->normalizer ??= new PlaceNameNormalizer;
    }

    public function query(array $filters, bool $prefix = false): Builder
    {
        $query = Place::query()
            ->select(self::SUMMARY)
            ->with('category:id,slug,name');

        $placeColumns = array_flip($query->getConnection()->getSchemaBuilder()->getColumnListing('places'));
        if (isset($placeColumns['merged_into_place_id'])) {
            $query->whereNull('merged_into_place_id');
        }

        if ($term = $filters['q'] ?? null) {
            $pattern = ($prefix ? '' : '%').addcslashes($term, '%_\\').'%';
            $normRaw = $this->normalizer->normalize($term);
            $norm = $normRaw !== '' ? ($prefix ? '' : '%').addcslashes($normRaw, '%_\\').'%' : null;
            $hasNormalized = isset($placeColumns['normalized_name']);
            $query->where(function (Builder $query) use ($pattern, $norm, $hasNormalized): void {
                $query->where('name', 'like', $pattern)
                    ->orWhere('name_en', 'like', $pattern)
                    ->orWhere('name_ne', 'like', $pattern);
                if ($norm !== null && $hasNormalized) {
                    $query->orWhere('normalized_name', 'like', $norm);
                }
            });
        }
        $query->when($filters['category'] ?? null, fn (Builder $q, $slug) => $q->whereHas('category', fn ($category) => $category->where('slug', $slug)))
            ->when($filters['city'] ?? null, fn (Builder $q, $city) => $q->where('city', $city))
            ->when($filters['country'] ?? null, fn (Builder $q, $country) => $q->where('country_code', strtoupper($country)));
        if (isset($filters['south'])) {
            $this->bounds($query, $filters['south'], $filters['west'], $filters['north'], $filters['east']);
        }

        return $query;
    }

    public function search(array $filters, bool $autocomplete = false): array
    {
        $query = $this->query($filters, $autocomplete)->orderBy('name')->orderBy('id');
        $places = $query->simplePaginate($autocomplete ? min(20, $filters['per_page'] ?? 10) : ($filters['per_page'] ?? 25));

        return ['data' => $places->getCollection()->map(fn ($place) => $this->serialize($place, $filters['locale'] ?? null)), 'meta' => ['current_page' => $places->currentPage(), 'has_more' => $places->hasMorePages(), 'per_page' => $places->perPage()], 'attribution' => '© OpenStreetMap contributors, ODbL'];
    }

    public function markers(array $filters): array
    {
        $limit = max(1, min(100, (int) config('geographic.marker_limit', 250), (int) ($filters['per_page'] ?? 100)));
        $rows = $this->query($filters)->orderBy('id')->simplePaginate($limit);

        return ['data' => $rows->getCollection()->map(fn ($place) => $this->serialize($place))->values(), 'meta' => ['current_page' => $rows->currentPage(), 'has_more' => $rows->hasMorePages()], 'truncated' => $rows->hasMorePages(), 'attribution' => '© OpenStreetMap contributors, ODbL'];
    }

    public function nearby(array $filters): array
    {
        $lat = (float) $filters['latitude'];
        $lng = (float) $filters['longitude'];
        $radius = (int) ($filters['radius'] ?? 5000);
        $delta = rad2deg($radius / Haversine::EARTH_RADIUS_METERS);
        $south = max(-90, $lat - $delta);
        $north = min(90, $lat + $delta);
        $longitudeDelta = $south <= -90 || $north >= 90 ? 180 : rad2deg(asin(min(1, sin(deg2rad($delta)) / cos(deg2rad($lat)))));
        $west = $longitudeDelta === 180 ? -180 : fmod($lng - $longitudeDelta + 540, 360) - 180;
        $east = $longitudeDelta === 180 ? 180 : fmod($lng + $longitudeDelta + 540, 360) - 180;
        $query = $this->query($filters);
        $this->bounds($query, $south, $west, $north, $east);
        if (DB::getDriverName() === 'mysql') {
            $distance = '6371000 * ACOS(LEAST(1, GREATEST(-1, SIN(RADIANS(?)) * SIN(RADIANS(latitude)) + COS(RADIANS(?)) * COS(RADIANS(latitude)) * COS(RADIANS(longitude - ?)))))';
            $query->selectRaw($distance.' AS distance_meters', [$lat, $lat, $lng])->whereRaw($distance.' <= ?', [$lat, $lat, $lng, $radius])->reorder()->orderBy('distance_meters')->orderBy('id');
            $places = $query->simplePaginate($filters['per_page'] ?? 25);

            return ['data' => $places->getCollection()->map(fn ($place) => $this->serialize($place, $filters['locale'] ?? null)), 'meta' => ['current_page' => $places->currentPage(), 'has_more' => $places->hasMorePages()], 'distance_type' => 'great_circle', 'attribution' => '© OpenStreetMap contributors, ODbL'];
        }
        $candidates = $query->orderBy('id')->limit(2001)->get();
        $places = $candidates->take(2000)->map(function ($place) use ($lat, $lng) {
            $place->distance_meters = Haversine::meters($lat, $lng, $place->latitude, $place->longitude);

            return $place;
        })->filter(fn ($place) => $place->distance_meters <= $radius)->sortBy(fn ($place) => [$place->distance_meters, $place->id])->values();
        $size = $filters['per_page'] ?? 25;
        $page = $filters['page'] ?? 1;

        return ['data' => $places->slice(($page - 1) * $size, $size)->map(fn ($place) => $this->serialize($place, $filters['locale'] ?? null))->values(), 'meta' => ['current_page' => $page, 'has_more' => $places->count() > $page * $size], 'truncated' => $candidates->count() > 2000, 'distance_type' => 'great_circle', 'attribution' => '© OpenStreetMap contributors, ODbL'];
    }

    public function serialize(Place $place, ?string $locale = null, bool $detail = false): array
    {
        $data = $place->only(self::SUMMARY);
        $data['label'] = $place->displayName($locale ?? 'en');
        $data['record_type'] = 'source_place';
        $data['selection_key'] = 'source_place:'.$place->id;
        $data['verification_status'] = 'unreviewed';
        $data['url'] = route('geographic.sources.show', $place);
        $data['category'] = $place->category?->only(['slug', 'name']);
        $data['source_url'] = 'https://www.openstreetmap.org/'.$place->osm_type.'/'.$place->osm_id;
        $data['distance_meters'] = isset($place->distance_meters) ? (float) $place->distance_meters : null;
        if ($detail) {
            $data += $place->only(['address', 'description', 'opening_hours', 'website', 'phone', 'email', 'osm_tags', 'geometry', 'imported_at', 'osm_version', 'osm_updated_at']);
        }

        return $data;
    }

    private function bounds(Builder $query, float $south, float $west, float $north, float $east): void
    {
        $query->whereBetween('latitude', [$south, $north])->where(function (Builder $query) use ($west, $east) {
            if ($west > $east) {
                $query->where('longitude', '>=', $west)->orWhere('longitude', '<=', $east);
            } else {
                $query->whereBetween('longitude', [$west, $east]);
            }
        });
    }
}
