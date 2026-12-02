<?php

declare(strict_types=1);

namespace App\Algorithms;

use App\Data\DirectedTravelMatrix;
use InvalidArgumentException;

final class TwoOpt
{
    public function __construct(
        private readonly int $maxStops = 12,
        private readonly int $maxPasses = 50,
        private readonly int $maxMoves = 3_300,
        private readonly float $epsilon = 1e-9,
    ) {
        if (min($maxStops, $maxPasses, $maxMoves) < 1 || ! is_finite($epsilon) || $epsilon < 0) {
            throw new InvalidArgumentException('Invalid 2-opt limits or tolerance.');
        }
    }

    /**
     * @param  list<string>  $order  All visits, including mandatory visits, in initial order.
     * @param  array<string, string>  $locations  Visit ID to travel location ID.
     * @param  callable(list<string>): bool  $feasible  Feasibility of the entire proposed order.
     * @param  array<int, string>  $anchors  Zero-based visit index to fixed visit ID.
     */
    public function improve(array $order, array $locations, DirectedTravelMatrix $matrix, string $start, ?string $end, callable $feasible, array $anchors = [], string $objective = 'seconds'): array
    {
        if (! in_array($objective, ['seconds', 'meters'], true) || $start === '' || $end === ''
            || ! array_is_list($order) || count(array_unique($order)) !== count($order)) {
            throw new InvalidArgumentException('Provide valid endpoints, a supported objective, and a list of unique visits.');
        }
        if (count($order) > $this->maxStops) {
            return $this->result($order, $objective, null, null, [], 0, 0, 'stop_limit');
        }
        foreach ($order as $id) {
            if (! is_string($id) || $id === '' || ! is_string($locations[$id] ?? null) || $locations[$id] === '') {
                throw new InvalidArgumentException('Every visit requires a nonempty travel location.');
            }
        }
        foreach ($anchors as $index => $id) {
            if (! isset($order[$index]) || $order[$index] !== $id) {
                throw new InvalidArgumentException('The initial route must preserve all fixed anchors.');
            }
        }
        $initialCost = $this->cost($order, $locations, $matrix, $start, $end, $objective);
        if ($initialCost === null) {
            return $this->result($order, $objective, null, null, [], 0, 0, 'unsupported_initial_route');
        }

        $currentCost = $initialCost;
        $moves = $passes = 0;
        $swaps = [];
        $reason = 'pass_limit';
        $count = count($order);
        while ($passes < $this->maxPasses) {
            $passes++;
            $improved = false;
            for ($first = 0; $first < $count - 1; $first++) {
                for ($last = $first + 1; $last < $count; $last++) {
                    if ($moves === $this->maxMoves) {
                        $reason = 'move_limit';
                        break 3;
                    }
                    $moves++;
                    $candidate = $order;
                    $length = $last - $first + 1;
                    array_splice($candidate, $first, $length, array_reverse(array_slice($order, $first, $length)));
                    foreach ($anchors as $index => $id) {
                        if ($candidate[$index] !== $id) {
                            continue 2;
                        }
                    }
                    // Reversal changes each internal directed edge as well as the boundary edges.
                    $cost = $this->cost($candidate, $locations, $matrix, $start, $end, $objective);
                    if ($cost === null || $cost >= $currentCost - $this->epsilon || $feasible($candidate) !== true) {
                        continue;
                    }
                    $swaps[] = ['first' => $first, 'last' => $last, 'before' => $currentCost, 'after' => $cost];
                    $order = $candidate;
                    $currentCost = $cost;
                    $improved = true;
                    break 2;
                }
            }
            if (! $improved) {
                $reason = 'no_improving_feasible_move';
                break;
            }
        }

        return $this->result($order, $objective, $initialCost, $currentCost, $swaps, $moves, $passes, $reason);
    }

    private function cost(array $order, array $locations, DirectedTravelMatrix $matrix, string $start, ?string $end, string $objective): ?float
    {
        $points = array_map(fn ($id) => $locations[$id], $order);
        if ($end !== null) {
            $points[] = $end;
        }
        $cost = 0.0;
        $from = $start;
        foreach ($points as $to) {
            $leg = $matrix->leg($from, $to);
            if ($leg === null) {
                return null;
            }
            $cost += $leg[$objective];
            $from = $to;
        }

        return $cost;
    }

    private function result(array $order, string $objective, ?float $initial, ?float $final, array $swaps, int $moves, int $passes, string $reason): array
    {
        return ['order' => $order, 'objective' => $objective, 'initial_cost' => $initial, 'final_cost' => $final,
            'swaps' => $swaps, 'moves' => $moves, 'passes' => $passes, 'reason' => $reason];
    }
}
