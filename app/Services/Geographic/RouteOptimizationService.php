<?php

declare(strict_types=1);

namespace App\Services\Geographic;

use App\Algorithms\NearestNeighbor;
use App\Algorithms\TwoOpt;
use App\Data\DirectedTravelMatrix;
use App\Services\Geographic\GeographicException;

final class RouteOptimizationService
{
    public function __construct(private readonly DistanceMatrixService $matrix, private readonly RoutingService $routing) {}

    public function optimize(array $points, string $profile = 'driving'): array
    {
        $points = $this->routing->coordinates($points, (int) config('geographic.max_route_points', 10));
        $ids = array_map(static fn (array $point, int $index): string => (string) ($point['id'] ?? "point:{$index}"), $points, array_keys($points));

        if (count(array_unique($ids)) !== count($ids)) {
            throw new GeographicException('Route locations must have unique identifiers.', 422);
        }

        $matrix = $this->matrix->matrix($points, $profile);
        $legs = [];
        foreach ($ids as $fromIndex => $from) {
            foreach ($ids as $toIndex => $to) {
                $distance = $matrix['distances'][$fromIndex][$toIndex] ?? null;
                $duration = $matrix['durations'][$fromIndex][$toIndex] ?? null;
                $legs[$from][$to] = $distance === null || $duration === null ? null : [
                    'meters' => (float) $distance,
                    'seconds' => (float) $duration,
                ];
            }
        }

        $travel = new DirectedTravelMatrix($legs, [
            'provider' => $matrix['provider'],
            'profile' => $matrix['profile'],
        ]);
        $start = $ids[0];
        $end = $ids[array_key_last($ids)];
        $requestedOrder = $ids;
        $stops = [];
        foreach (array_slice($ids, 1, -1) as $id) {
            $stops[$id] = $id;
        }

        $nearest = (new NearestNeighbor(maxStops: max(1, count($stops))))->order($stops, $travel, $start, $end, [], 'seconds');
        if ($nearest['status'] !== 'complete') {
            throw new GeographicException('The selected attractions cannot be connected by supported road routes.', 422);
        }

        $locations = array_fill_keys($nearest['order'], null);
        foreach ($locations as $id => $_) {
            $locations[$id] = $id;
        }
        $improved = (new TwoOpt(maxStops: max(1, count($nearest['order'])))->improve(
            $nearest['order'], $locations, $travel, $start, $end, static fn (array $order): bool => true, [], 'seconds'
        ));
        $optimizedIds = [$start, ...$improved['order'], $end];
        $pointsById = array_combine($ids, $points);

        return [
            'order' => $optimizedIds,
            'points' => array_values(array_map(static fn (string $id): array => $pointsById[$id], $optimizedIds)),
            'initial_order' => $requestedOrder,
            'initial_duration_seconds' => $this->cost($travel, $requestedOrder),
            'optimized_duration_seconds' => $this->cost($travel, $optimizedIds),
            'objective' => 'shorter and faster road travel',
            'reason' => $improved['reason'],
            'swaps' => $improved['swaps'],
            'provider' => $matrix['provider'],
            'profile' => $matrix['profile'],
        ];
    }

    private function cost(DirectedTravelMatrix $matrix, array $order): float
    {
        $cost = 0.0;
        for ($index = 0; isset($order[$index + 1]); $index++) {
            $leg = $matrix->leg($order[$index], $order[$index + 1]);
            if ($leg === null) {
                return INF;
            }
            $cost += $leg['seconds'];
        }

        return $cost;
    }
}
