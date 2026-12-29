<?php

namespace App\Services\Geographic;

use App\Algorithms\Haversine;
use App\Models\Destination;
use App\Models\Place;
use App\Models\PlaceCategory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class PlaceSearchService
{
    private const SUMMARY = ['id', 'osm_type', 'osm_id', 'name', 'name_en', 'names', 'place_category_id', 'subcategory', 'latitude', 'longitude', 'coordinate_source', 'city', 'country_code', 'last_synced_at'];

    /** What a traveller would look for around a destination. */
    private const AROUND = ['attractions', 'viewpoints', 'historic', 'museums', 'religious', 'parks', ...self::SERVICES];

    private const SERVICES = ['restaurants', 'cafes', 'accommodation'];

    private const AROUND_KM = 10;

    /** Destination of the last filtered query, so descriptions can say how far a place is from it. */
    private ?Destination $near = null;

    public function __construct(private ?PlaceNameNormalizer $normalizer = null)
    {
        $this->normalizer ??= new PlaceNameNormalizer;
    }

    public function query(array $filters, bool $prefix = false): Builder
    {
        $query = Place::query()
            ->select([...self::SUMMARY, 'name_ne', 'address', 'phone', 'website', 'description', 'opening_hours', 'osm_tags'])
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
        if ($id = $filters['destination_id'] ?? null) {
            $this->around($query, (int) $id, empty($filters['category']) && ! $term);
        }
        if (isset($filters['south'])) {
            $this->bounds($query, $filters['south'], $filters['west'], $filters['north'], $filters['east']);
        }

        return $query;
    }

    /** Leaves out places without a name: they are drawn on the map but never listed as results. */
    public function named(Builder $query): Builder
    {
        return $query->where(fn (Builder $query) => $query->where('name', 'not like', 'OSM node %')
            ->where('name', 'not like', 'OSM way %')->where('name', 'not like', 'OSM relation %'));
    }

    public function search(array $filters, bool $autocomplete = false): array
    {
        $query = $this->named($this->query($filters, $autocomplete))->orderBy('name')->orderBy('id');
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
        // The importer stores a place without a name as "OSM <type> <id>".
        $data['unnamed'] = (bool) preg_match('/^OSM (node|way|relation) \d+$/', (string) $data['label']);
        if ($data['unnamed']) {
            $data['label'] = $data['name'] = 'Unnamed '.str_replace('_', ' ', in_array($place->subcategory, [null, '', 'yes'], true) ? 'place' : $place->subcategory);
        }
        $data['record_type'] = 'source_place';
        $data['selection_key'] = 'source_place:'.$place->id;
        $data['verification_status'] = 'unreviewed';
        $data['category'] = $place->category?->only(['slug', 'name']);
        $summary = new SourcePlaceSummary;
        $data['description'] = $summary->describe($place, $this->near);
        $data['opening_hours'] = $summary->hours($place->opening_hours);
        $data['local_name'] = $place->name_ne;
        $data['address'] = $place->address;
        $data['phone'] = $place->phone ?: ($place->osm_tags['contact:phone'] ?? null);
        $data['website'] = preg_match('#^https?://#i', (string) $place->website) ? $place->website : null;
        $data['features'] = $summary->features($place);
        $data['selectable'] = ! $data['unnamed'] && isset(SourcePlacePromotionService::SELECTABLE[$place->category?->slug]);
        $data['source_url'] = 'https://www.openstreetmap.org/'.$place->osm_type.'/'.$place->osm_id;
        $data['distance_meters'] = isset($place->distance_meters) ? (float) $place->distance_meters : null;
        if ($detail) {
            $data += $place->only(['address', 'description', 'opening_hours', 'website', 'phone', 'email', 'osm_tags', 'geometry', 'imported_at', 'osm_version', 'osm_updated_at']);
        }

        return $data;
    }

    /** Named places within a short distance of a destination, nearest first. */
    private function around(Builder $query, int $destinationId, bool $browsing): void
    {
        $destination = $this->near = Destination::find($destinationId);
        if ($destination?->latitude === null || $destination->longitude === null) {
            $query->whereRaw('1 = 0');

            return;
        }
        $lat = (float) $destination->latitude;
        $lng = (float) $destination->longitude;
        $scale = max(0.1, cos(deg2rad($lat)));
        $dLat = self::AROUND_KM / 111;
        $this->bounds($query, $lat - $dLat, $lng - $dLat / $scale, $lat + $dLat, $lng + $dLat / $scale);
        // Sights come before places to eat and stay, which would otherwise fill the first page of a trekking village.
        $services = PlaceCategory::whereIn('slug', self::SERVICES)->pluck('id')->map(fn ($id) => (int) $id)->implode(',') ?: '0';
        $query->orderByRaw('CASE WHEN place_category_id IN ('.$services.') THEN 1 ELSE 0 END')
            ->orderByRaw('(latitude - ?) * (latitude - ?) + (longitude - ?) * (longitude - ?) * ?', [$lat, $lat, $lng, $lng, $scale * $scale]);
        if ($browsing) {
            $query->whereHas('category', fn ($category) => $category->whereIn('slug', self::AROUND));
        }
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
