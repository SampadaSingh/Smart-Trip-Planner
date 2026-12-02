<?php

declare(strict_types=1);

namespace App\Algorithms;

use App\Data\DirectedTravelMatrix;
use InvalidArgumentException;

final class NearestNeighbor
{
    public function __construct(private readonly int $maxStops = 12, private readonly int $maxAttempts = 2_000)
    {
        if (min($maxStops, $maxAttempts) < 1) {
            throw new InvalidArgumentException('Route limits must be positive.');
        }
    }

    /**
     * @param  array<string, string>  $stops  Visit ID to travel location ID; includes all required visits.
     * @param  array<int, string>  $anchors  Zero-based visit index to fixed visit ID.
     */
    public function order(array $stops, DirectedTravelMatrix $matrix, string $start, ?string $end, array $anchors = [], string $objective = 'seconds'): array
    {
        if (! in_array($objective, ['seconds', 'meters'], true) || $start === '' || $end === '') {
            throw new InvalidArgumentException('Provide valid route endpoints and a supported objective.');
        }
        if (count($stops) > $this->maxStops) {
            return $this->result('resource_limit', 'stop_limit', [], array_keys($stops), null, $objective, 0);
        }
        ksort($stops, SORT_STRING);
        foreach ($stops as $id => $location) {
            if ((string) $id === '' || ! is_string($location) || $location === '') {
                throw new InvalidArgumentException('Visit and location IDs must be nonempty strings.');
            }
        }
        foreach ($anchors as $index => $id) {
            if (! is_int($index) || $index < 0 || $index >= count($stops) || ! isset($stops[$id])) {
                throw new InvalidArgumentException('An anchor must name an existing visit at a valid index.');
            }
        }
        if (count(array_unique($anchors)) !== count($anchors)) {
            throw new InvalidArgumentException('Each anchor visit must be unique.');
        }

        $attempts = 0;
        $best = [];
        $unknown = false;
        $truncated = false;
        $search = function (string $from, array $path, array $remaining, float $cost) use (&$search, &$attempts, &$best, &$unknown, &$truncated, $anchors, $end, $matrix, $objective): ?array {
            if (count($path) > count($best)) {
                $best = $path;
            }
            if (! $remaining) {
                $leg = $end === null ? [$objective => 0] : $matrix->leg($from, $end);
                if ($leg !== null) {
                    return [$path, $cost + $leg[$objective]];
                }
                $unknown = $unknown || $matrix->status($from, $end) === 'unknown';

                return null;
            }

            $index = count($path);
            $choices = [];
            foreach ($remaining as $id => $to) {
                $id = (string) $id;
                if (isset($anchors[$index]) ? $anchors[$index] !== $id : in_array($id, $anchors, true)) {
                    continue;
                }
                $leg = $matrix->leg($from, $to);
                if ($leg === null) {
                    $unknown = $unknown || $matrix->status($from, $to) === 'unknown';

                    continue;
                }
                $choices[] = ['id' => $id, 'cost' => $leg[$objective]];
            }
            usort($choices, fn ($a, $b) => ($a['cost'] <=> $b['cost']) ?: strcmp($a['id'], $b['id']));
            foreach ($choices as $choice) {
                if ($attempts >= $this->maxAttempts) {
                    $truncated = true;

                    return null;
                }
                $attempts++;
                $id = $choice['id'];
                $result = $search($remaining[$id], [...$path, $id], array_diff_key($remaining, [$id => true]), $cost + $choice['cost']);
                if ($result !== null) {
                    return $result;
                }
            }

            return null;
        };
        $result = $search($start, [], $stops, 0.0);
        if ($result !== null) {
            return $this->result('complete', null, $result[0], [], $result[1], $objective, $attempts);
        }
        $reason = $truncated ? 'attempt_limit' : ($unknown ? 'unknown_leg' : 'unreachable_route');
        $unvisited = array_diff(array_keys($stops), $best);

        return $this->result('incomplete', $reason, $best, $unvisited, null, $objective, $attempts);
    }

    private function result(string $status, ?string $reason, array $order, array $unvisited, ?float $cost, string $objective, int $attempts): array
    {
        $unvisited = array_map('strval', array_values($unvisited));
        sort($unvisited, SORT_STRING);

        return ['status' => $status, 'reason' => $reason, 'order' => $order, 'unvisited' => $unvisited,
            'cost' => $cost, 'objective' => $objective, 'attempts' => $attempts];
    }
}
