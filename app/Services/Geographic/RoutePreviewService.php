<?php

declare(strict_types=1);

namespace App\Services\Geographic;

final class RoutePreviewService
{
    public function __construct(private readonly RoutingService $routing) {}

    public function segments(array $points, string $profile = 'driving'): array
    {
        $points = $this->routing->coordinates($points, (int) config('geographic.max_route_points', 10));
        $segments = [];

        $result = $this->routing->route($points, $profile);
        foreach (array_keys($points) as $index) {
            if (! isset($points[$index + 1], $result['legs'][$index])) {
                break;
            }
            $leg = $result['legs'][$index];
            if (! is_array($leg['geometry'] ?? null)) {
                throw new GeographicException('The routing provider did not return geometry for every road leg.', 422);
            }
            $segments[] = [
                'from' => $points[$index]['id'] ?? $index,
                'to' => $points[$index + 1]['id'] ?? $index + 1,
                'distance_meters' => $leg['distance_meters'],
                'duration_seconds' => $leg['duration_seconds'],
                'geometry' => $leg['geometry'],
                'provider' => $result['provider'],
                'profile' => $result['profile'],
                'retrieved_at' => $result['retrieved_at'],
            ];
        }

        return [
            'segments' => $segments,
            'distance_meters' => array_sum(array_column($segments, 'distance_meters')),
            'duration_seconds' => array_sum(array_column($segments, 'duration_seconds')),
            'provider' => $segments[0]['provider'] ?? 'osrm',
            'profile' => $segments[0]['profile'] ?? $profile,
            'retrieved_at' => $segments[0]['retrieved_at'] ?? now()->toIso8601String(),
        ];
    }
}
