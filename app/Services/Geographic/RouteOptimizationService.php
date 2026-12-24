<?php

declare(strict_types=1);

namespace App\Services\Geographic;

use App\Algorithms\NearestNeighbor;
use App\Algorithms\TwoOpt;
use App\Data\DirectedTravelMatrix;

final class RouteOptimizationService
{
    public function __construct(private readonly DistanceMatrixService $matrix, private readonly RoutingService $routing) {}

    /** The first and last point stay in place unless $freeEnds lets any place come first and last. */
    public function optimize(array $points, string $profile = 'driving', bool $freeEnds = false): array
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
        $requestedOrder = $ids;
        $requestedCost = $this->cost($travel, $requestedOrder);
        $end = $freeEnds ? null : $ids[array_key_last($ids)];
        $best = $reason = null;
        // With free ends every place is tried as the first one, and the last one follows from the shortest order.
        foreach ($freeEnds ? $ids : [$ids[0]] as $start) {
            $rest = array_values(array_diff($ids, array_filter([$start, $end], is_string(...))));
            $stops = array_combine($rest, $rest);
            $nearest = (new NearestNeighbor(maxStops: max(1, count($stops))))->order($stops, $travel, $start, $end, [], 'seconds');
            $asked = $start === $ids[0] ? $requestedCost : null;
            if ($nearest['status'] !== 'complete' && $asked === null) {
                $reason = $nearest['reason'];

                continue;
            }
            // Improve the better of the two starting orders, so the answer is never longer than what was asked for.
            $initial = $nearest['status'] !== 'complete' || ($asked !== null && $asked <= $nearest['cost']) ? $rest : $nearest['order'];
            $improved = (new TwoOpt(maxStops: max(1, count($initial))))->improve(
                $initial, $stops, $travel, $start, $end, static fn (array $order): bool => true, [], 'seconds'
            );
            // Less than a second is rounding, not a reason to turn the route around.
            if ($best === null || $improved['final_cost'] <= $best['final_cost'] - 1) {
                $best = ['order' => [$start, ...$improved['order'], ...($end === null ? [] : [$end])]] + $improved;
            }
        }
        if ($best === null) {
            throw new GeographicException($reason === 'attempt_limit'
                ? 'No connected order was found within the search limit. Try fewer stops.'
                : 'The selected attractions cannot be connected by supported road routes.', 422);
        }
        $optimizedIds = $best['order'];
        $pointsById = array_combine($ids, $points);

        return [
            'order' => $optimizedIds,
            'points' => array_values(array_map(static fn (string $id): array => $pointsById[$id], $optimizedIds)),
            'initial_order' => $requestedOrder,
            // Null when the requested order has a leg without a supported route.
            'initial_duration_seconds' => $requestedCost,
            'initial_distance_meters' => $this->cost($travel, $requestedOrder, 'meters'),
            'optimized_duration_seconds' => $this->cost($travel, $optimizedIds),
            'optimized_distance_meters' => $this->cost($travel, $optimizedIds, 'meters'),
            'objective' => 'shortest travel time',
            'reason' => $best['reason'],
            'swaps' => $best['swaps'],
            'provider' => $matrix['provider'],
            'profile' => $matrix['profile'],
        ];
    }

    private function cost(DirectedTravelMatrix $matrix, array $order, string $metric = 'seconds'): ?float
    {
        $cost = 0.0;
        for ($index = 0; isset($order[$index + 1]); $index++) {
            $leg = $matrix->leg($order[$index], $order[$index + 1]);
            if ($leg === null) {
                return null;
            }
            $cost += $leg[$metric];
        }

        return $cost;
    }
}
