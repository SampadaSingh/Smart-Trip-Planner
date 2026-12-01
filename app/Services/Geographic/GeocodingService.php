<?php

namespace App\Services\Geographic;

use App\Algorithms\Haversine;
use InvalidArgumentException;

class GeocodingService
{
    public function __construct(private ProviderClient $client) {}

    public function search(string $query, string $country = 'np'): array
    {
        $query = trim($query);
        if (mb_strlen($query) < 2 || mb_strlen($query) > 200 || ! preg_match('/\A[a-z]{2}\z/i', $country)) {
            throw new InvalidArgumentException('Enter a location between 2 and 200 characters and a two-letter country code.');
        }

        return $this->client->request('nominatim', '/search', [
            'q' => $query, 'format' => 'jsonv2', 'addressdetails' => 1, 'limit' => 5, 'countrycodes' => strtolower($country),
        ], function (array $data): array {
            if (! array_is_list($data) || count($data) > 5) {
                throw new GeographicException('The location search returned invalid data.');
            }

            return array_map(fn ($place) => $this->normalize($place), $data);
        }, expectsList: true);
    }

    public function reverse(float $latitude, float $longitude): array
    {
        Haversine::validate($latitude, $longitude);

        return $this->client->request('nominatim', '/reverse', [
            'lat' => $latitude, 'lon' => $longitude, 'format' => 'jsonv2', 'addressdetails' => 1,
        ], fn (array $data) => $this->normalize($data));
    }

    private function normalize(mixed $place): array
    {
        if (! is_array($place) || isset($place['error']) || ! is_string($place['display_name'] ?? null)
            || ! is_numeric($place['lat'] ?? null) || ! is_numeric($place['lon'] ?? null)
            || ! in_array($place['osm_type'] ?? null, ['node', 'way', 'relation'], true)
            || ! is_numeric($place['osm_id'] ?? null) || $place['osm_id'] < 1) {
            throw new GeographicException('No valid location was returned for this search.', 404);
        }
        try {
            Haversine::validate((float) $place['lat'], (float) $place['lon']);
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
            'latitude' => (float) $place['lat'], 'longitude' => (float) $place['lon'],
            'bbox' => $bbox, 'osm_type' => $place['osm_type'], 'osm_id' => (int) $place['osm_id'],
            'address' => is_array($place['address'] ?? null) ? $place['address'] : [],
            'type' => $place['type'] ?? null, 'category' => $place['category'] ?? $place['class'] ?? null,
            'provider' => 'nominatim', 'retrieved_at' => now()->toIso8601String(),
        ];
    }
}
