<?php

namespace App\Services\Geographic;

use App\Algorithms\Haversine;
use App\Contracts\Geographic\RoutingProviderInterface;
use InvalidArgumentException;

class RoutingService implements RoutingProviderInterface
{
    public function __construct(private ProviderClient $client) {}

    /** $provider 'osrm_foot' uses the walking router; its path segment is still named 'driving'. */
    public function route(array $coordinates, string $profile = 'driving', string $provider = 'osrm'): array
    {
        if ($profile === 'walking') {
            $provider = 'osrm_foot';
            $profile = 'driving';
        }
        $coordinates = $this->coordinates($coordinates, (int) config('geographic.max_route_points', 10));
        $this->validateProfile($profile);
        if (! in_array($provider, ['osrm', 'osrm_foot'], true)) {
            throw new InvalidArgumentException('Unsupported routing provider.');
        }

        $result = $this->client->request($provider, '/route/v1/'.rawurlencode($profile).'/'.$this->coordinatePath($coordinates), [
            'overview' => 'full', 'geometries' => 'geojson', 'steps' => 'true', 'alternatives' => 'false',
        ], function (array $data) use ($coordinates, $profile, $provider): array {
            $this->checkCode($data);
            $route = $data['routes'][0] ?? null;
            if (! is_array($route) || ! $this->metric($route['distance'] ?? null) || ! $this->metric($route['duration'] ?? null)) {
                throw new GeographicException('The route provider returned invalid distance or duration data.');
            }
            $geometry = $route['geometry'] ?? [];
            if (! is_array($geometry) || ($geometry['type'] ?? null) !== 'LineString' || ! is_array($geometry['coordinates'] ?? null)
                || count($geometry['coordinates']) < 2 || count($geometry['coordinates']) > config('geographic.max_geometry_points', 20000)) {
                throw new GeographicException('The route provider returned invalid route geometry.');
            }
            foreach ($geometry['coordinates'] as $point) {
                $this->validateGeoJsonPoint($point);
            }
            $legs = $route['legs'] ?? null;
            if (! is_array($legs) || count($legs) !== count($coordinates) - 1) {
                throw new GeographicException('The route provider returned incomplete route legs.');
            }
            $normalizedLegs = [];
            foreach ($legs as $leg) {
                if (! is_array($leg) || ! $this->metric($leg['distance'] ?? null) || ! $this->metric($leg['duration'] ?? null)) {
                    throw new GeographicException('The route provider returned invalid route legs.');
                }
                $legCoordinates = [];
                foreach (($leg['steps'] ?? []) as $step) {
                    $stepGeometry = $step['geometry'] ?? null;
                    if (($stepGeometry['type'] ?? null) !== 'LineString' || ! is_array($stepGeometry['coordinates'] ?? null)) {
                        continue;
                    }
                    foreach ($stepGeometry['coordinates'] as $coordinate) {
                        $this->validateGeoJsonPoint($coordinate);
                        if ($legCoordinates === [] || $legCoordinates[array_key_last($legCoordinates)] !== $coordinate) {
                            $legCoordinates[] = $coordinate;
                        }
                    }
                }
                $normalizedLegs[] = ['distance_meters' => (float) $leg['distance'], 'duration_seconds' => (float) $leg['duration'],
                    'geometry' => count($legCoordinates) >= 2 ? ['type' => 'LineString', 'coordinates' => $legCoordinates] : null];
            }
            $waypoints = $data['waypoints'] ?? null;
            if (! is_array($waypoints) || count($waypoints) !== count($coordinates)) {
                throw new GeographicException('The route provider returned incomplete waypoints.');
            }
            $normalizedWaypoints = [];
            foreach ($waypoints as $point) {
                $this->validateGeoJsonPoint($point['location'] ?? null);
                $normalizedWaypoints[] = [
                    'latitude' => (float) $point['location'][1], 'longitude' => (float) $point['location'][0],
                    'name' => is_string($point['name'] ?? null) ? mb_substr($point['name'], 0, 255) : null,
                ];
            }

            return [
                'distance_meters' => (float) $route['distance'], 'duration_seconds' => (float) $route['duration'],
                'geometry' => ['type' => 'LineString', 'coordinates' => $geometry['coordinates']],
                'legs' => $normalizedLegs, 'waypoints' => $normalizedWaypoints,
                'profile' => $provider === 'osrm_foot' ? 'foot' : $profile, 'provider' => $provider,
                'distance_type' => $provider === 'osrm_foot' ? 'path' : 'road', 'retrieved_at' => now()->toIso8601String(),
            ];
        });
        $result['coordinates'] = $coordinates;

        return $result;
    }

    public function coordinates(array $coordinates, int $limit): array
    {
        if (! array_is_list($coordinates) || count($coordinates) < 2 || count($coordinates) > $limit) {
            throw new InvalidArgumentException("Select between 2 and {$limit} route locations.");
        }
        foreach ($coordinates as $index => $point) {
            if (! is_array($point) || ! is_numeric($point['latitude'] ?? null) || ! is_numeric($point['longitude'] ?? null)) {
                throw new InvalidArgumentException('Every route location requires latitude and longitude.');
            }
            Haversine::validate((float) $point['latitude'], (float) $point['longitude']);
            $coordinates[$index] = ['latitude' => (float) $point['latitude'], 'longitude' => (float) $point['longitude']];
            if (isset($point['id']) && (is_string($point['id']) || is_int($point['id']))) {
                $coordinates[$index]['id'] = $point['id'];
            }
        }

        return $coordinates;
    }

    public function validateProfile(string $profile): void
    {
        if (! in_array($profile, config('geographic.osrm.profiles', ['driving']), true)) {
            throw new InvalidArgumentException('This transport mode is not supported by the configured routing provider.');
        }
    }

    public function coordinatePath(array $coordinates): string
    {
        return implode(';', array_map(static fn (array $point) => sprintf('%.7F,%.7F', $point['longitude'], $point['latitude']), $coordinates));
    }

    public function checkCode(array $data): void
    {
        if (in_array($data['code'] ?? null, ['NoRoute', 'NoTable', 'NoSegment'], true)) {
            throw new GeographicException('No road route is available between these locations.', 422);
        }
        if (($data['code'] ?? null) === 'NotImplemented') {
            throw new GeographicException('The configured routing provider does not support this road-distance matrix.');
        }
        if (($data['code'] ?? null) !== 'Ok') {
            throw new GeographicException('The routing provider returned an invalid result.');
        }
    }

    public function metric(mixed $value): bool
    {
        return (is_int($value) || is_float($value)) && is_finite((float) $value) && $value >= 0;
    }

    private function validateGeoJsonPoint(mixed $point): void
    {
        if (! is_array($point) || ! array_is_list($point) || count($point) !== 2 || ! is_numeric($point[0]) || ! is_numeric($point[1])) {
            throw new GeographicException('The routing provider returned invalid geographic coordinates.');
        }
        try {
            Haversine::validate((float) $point[1], (float) $point[0]);
        } catch (InvalidArgumentException) {
            throw new GeographicException('The routing provider returned invalid geographic coordinates.');
        }
    }
}
