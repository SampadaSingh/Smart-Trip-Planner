<?php

namespace App\Services\Geographic;

use App\Algorithms\Haversine;
use App\Contracts\Geographic\GeocodingProviderInterface;
use InvalidArgumentException;

class GeocodingService implements GeocodingProviderInterface
{
    public function __construct(
        private ProviderClient $client,
        private ?NepalBoundaryValidator $boundary = null,
    ) {
        $this->boundary ??= new NepalBoundaryValidator;
    }

    public function search(string $query, string $country = 'np'): array
    {
        $query = trim($query);
        if (mb_strlen($query) < 2 || mb_strlen($query) > 200 || ! preg_match('/\A[a-z]{2}\z/i', $country)) {
            throw new InvalidArgumentException('Enter a location between 2 and 200 characters and a two-letter country code.');
        }

        $driver = config('geographic.drivers.geocoder', 'nominatim');
        if ($driver === 'maptiler') {
            return $this->searchMapTiler($query, $country);
        }

        $results = $this->client->request('nominatim', '/search', [
            'q' => $query,
            'format' => 'jsonv2',
            'addressdetails' => 1,
            'limit' => 5,
            'countrycodes' => strtolower($country),
        ], function (array $data): array {
            if (! array_is_list($data) || count($data) > 5) {
                throw new GeographicException('The location search returned invalid data.');
            }

            return array_map(fn ($place) => $this->normalize($place), $data);
        }, expectsList: true);

        return $this->flagAmbiguity($results);
    }

    public function reverse(float $latitude, float $longitude): array
    {
        Haversine::validate($latitude, $longitude);

        $result = $this->client->request('nominatim', '/reverse', [
            'lat' => $latitude,
            'lon' => $longitude,
            'format' => 'jsonv2',
            'addressdetails' => 1,
        ], fn (array $data) => $this->normalize($data));

        return $this->flagAmbiguity([$result])[0];
    }

    /**
     * Guard against bulk geocoding against public Nominatim during imports.
     */
    public function assertBatchGeocodingAllowed(): void
    {
        $driver = config('geographic.drivers.geocoder', 'nominatim');
        $url = (string) config('geographic.providers.nominatim.url', '');
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        if ($driver === 'nominatim' && ($host === 'nominatim.openstreetmap.org' || str_ends_with($host, '.openstreetmap.org'))) {
            throw new GeographicException(
                'Bulk geocoding against the public Nominatim service is prohibited. Use a local Geofabrik PBF extract, self-hosted Nominatim instance, or paid geocoding provider.',
                422
            );
        }
    }

    private function searchMapTiler(string $query, string $country): array
    {
        $apiKey = trim((string) config('geographic.tiles.api_key', ''));
        if ($apiKey === '') {
            throw new GeographicException('MapTiler geocoding requires MAPTILER_API_KEY.');
        }

        $results = $this->client->request('maptiler_geocoding', '/geocoding/'.rawurlencode($query).'.json', [
            'key' => $apiKey,
            'country' => strtolower($country),
            'limit' => 5,
            'language' => 'en',
        ], function (array $data): array {
            $features = $data['features'] ?? null;
            if (! is_array($features)) {
                throw new GeographicException('The geocoding provider returned invalid feature data.');
            }

            $out = [];
            foreach (array_slice($features, 0, 5) as $feature) {
                $center = $feature['center'] ?? null;
                if (! is_array($center) || count($center) < 2 || ! is_numeric($center[0]) || ! is_numeric($center[1])) {
                    continue;
                }
                $lng = (float) $center[0];
                $lat = (float) $center[1];
                Haversine::validate($lat, $lng);
                $bounds = $this->boundary->validate($lat, $lng);
                $out[] = [
                    'name' => mb_substr((string) ($feature['place_name'] ?? $feature['text'] ?? 'Unknown location'), 0, 1000),
                    'latitude' => $lat,
                    'longitude' => $lng,
                    'bbox' => isset($feature['bbox']) && is_array($feature['bbox']) && count($feature['bbox']) === 4
                        ? [(float) $feature['bbox'][1], (float) $feature['bbox'][0], (float) $feature['bbox'][3], (float) $feature['bbox'][2]]
                        : null,
                    'osm_type' => null,
                    'osm_id' => null,
                    'address' => [],
                    'type' => $feature['place_type'][0] ?? null,
                    'category' => 'place',
                    'provider' => 'maptiler',
                    'retrieved_at' => now()->toIso8601String(),
                    'nepal_bounds' => $bounds,
                ];
            }

            return $out;
        });

        return $this->flagAmbiguity($results);
    }

    private function normalize(mixed $place): array
    {
        if (! is_array($place) || isset($place['error']) || ! is_string($place['display_name'] ?? null)
            || ! is_numeric($place['lat'] ?? null) || ! is_numeric($place['lon'] ?? null)
            || ! in_array($place['osm_type'] ?? null, ['node', 'way', 'relation'], true)
            || ! is_numeric($place['osm_id'] ?? null) || $place['osm_id'] < 1) {
            throw new GeographicException('No valid location was returned for this search.', 404);
        }
        $lat = (float) $place['lat'];
        $lng = (float) $place['lon'];
        try {
            Haversine::validate($lat, $lng);
        } catch (InvalidArgumentException) {
            throw new GeographicException('The location provider returned invalid coordinates.');
        }
        $bbox = $place['boundingbox'] ?? null;
        if ($bbox !== null) {
            if (! is_array($bbox) || count($bbox) !== 4 || count(array_filter($bbox, 'is_numeric')) !== 4) {
                throw new GeographicException('The location provider returned invalid boundaries.');
            }
            [$south, $north, $west, $east] = array_map('floatval', $bbox);
            try {
                Haversine::validate($south, $west);
                Haversine::validate($north, $east);
            } catch (InvalidArgumentException) {
                throw new GeographicException('The location provider returned invalid boundaries.');
            }
            if ($south > $north || $west > $east) {
                throw new GeographicException('The location provider returned invalid boundaries.');
            }
            $bbox = [$south, $west, $north, $east];
        }

        return [
            'name' => mb_substr($place['display_name'], 0, 1000),
            'latitude' => $lat,
            'longitude' => $lng,
            'bbox' => $bbox,
            'osm_type' => $place['osm_type'],
            'osm_id' => (int) $place['osm_id'],
            'address' => is_array($place['address'] ?? null) ? $place['address'] : [],
            'type' => $place['type'] ?? null,
            'category' => $place['category'] ?? $place['class'] ?? null,
            'provider' => 'nominatim',
            'retrieved_at' => now()->toIso8601String(),
            'nepal_bounds' => $this->boundary->validate($lat, $lng),
        ];
    }

    /**
     * Mark broad/multi-candidate or cross-border geocoding results as requiring human confirmation.
     *
     * @param  list<array<string, mixed>>  $results
     * @return list<array<string, mixed>>
     */
    private function flagAmbiguity(array $results): array
    {
        $multiple = count($results) > 1;
        foreach ($results as &$item) {
            $reasons = [];
            if ($multiple) {
                $reasons[] = 'multiple_candidates';
            }
            $bbox = $item['bbox'] ?? null;
            if (is_array($bbox) && (($bbox[2] - $bbox[0]) > 0.25 || ($bbox[3] - $bbox[1]) > 0.25)) {
                $reasons[] = 'broad_bounding_area';
            }
            if (in_array($item['type'] ?? null, ['administrative', 'county', 'state', 'region', 'country'], true)) {
                $reasons[] = 'coarse_administrative_level';
            }
            $bounds = $item['nepal_bounds'] ?? ['in_nepal' => true, 'status' => 'valid'];
            if (! ($bounds['in_nepal'] ?? true)) {
                $reasons[] = 'outside_nepal_boundary';
            } elseif (($bounds['status'] ?? 'valid') === 'border_proximity') {
                $reasons[] = 'border_proximity';
            }

            $item['ambiguous'] = $reasons !== [];
            $item['requires_confirmation'] = $reasons !== [];
            $item['confirmation_reasons'] = $reasons;
        }

        return $results;
    }
}
