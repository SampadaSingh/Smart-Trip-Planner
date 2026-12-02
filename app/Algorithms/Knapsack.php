<?php

declare(strict_types=1);

namespace App\Algorithms;

use InvalidArgumentException;

final class Knapsack
{
    public function __construct(
        private readonly int $maxCandidates = 60,
        private readonly int $maxCapacityMinor = 100_000_000,
        private readonly int $maxStates = 50_000,
    ) {
        if (min($maxCandidates, $maxCapacityMinor, $maxStates) < 1) {
            throw new InvalidArgumentException('Knapsack limits must be positive.');
        }
    }

    /**
     * @param  array<string, array{cost_minor: ?int, utility: int}>  $items  Optional attractions only.
     * @param  array<string, ?int>  $reserve  Prepared mandatory and fixed party costs in the budget currency.
     *
     * Selection optimizes independent item costs. Route and schedule feasibility require separate validation.
     */
    public function select(array $items, int $budgetMinor, array $reserve): array
    {
        $this->nonnegative($budgetMinor);
        ksort($reserve, SORT_STRING);
        $remaining = $budgetMinor;
        $unknown = [];
        foreach ($reserve as $id => $cost) {
            if ($cost === null) {
                $unknown[] = (string) $id;

                continue;
            }
            $this->nonnegative($cost);
            if ($cost > $remaining) {
                return $this->result('infeasible', 'reserve_exceeds_budget', null, details: ['reserve_id' => (string) $id, 'shortfall_minor_at_least' => $cost - $remaining]);
            }
            $remaining -= $cost;
        }
        if ($unknown) {
            return $this->result('incomplete_data', 'unknown_reserve_cost', null, details: ['ids' => $unknown]);
        }
        if (count($items) > $this->maxCandidates || $remaining > $this->maxCapacityMinor) {
            return $this->result('resource_limit', count($items) > $this->maxCandidates ? 'candidate_limit' : 'capacity_limit', $remaining);
        }

        // With positive utility, equal-cost/equal-value inclusion of the next (smaller) ID wins lexically.
        krsort($items, SORT_STRING);
        $states = [['cost' => 0, 'value' => 0, 'item' => null, 'previous' => null]];
        $frontier = [0 => 0];
        foreach ($items as $id => $item) {
            if ((string) $id === '') {
                throw new InvalidArgumentException('Item IDs must be nonempty.');
            }
            $this->nonnegative($item['utility']);
            $cost = $item['cost_minor'] ?? null;
            if ($cost === null) {
                $unknown[] = (string) $id;

                continue;
            }
            $this->nonnegative($cost);
            if ($item['utility'] === 0 || $cost > $remaining) {
                continue;
            }
            $additions = [];
            foreach ($frontier as $spent => $previous) {
                if ($cost > $remaining - $spent) {
                    break;
                }
                if ($item['utility'] > PHP_INT_MAX - $states[$previous]['value']) {
                    throw new InvalidArgumentException('Knapsack utility sum exceeds the integer range.');
                }
                $value = $states[$previous]['value'] + $item['utility'];
                $nextCost = $spent + $cost;
                if (! isset($frontier[$nextCost]) || $value >= $states[$frontier[$nextCost]]['value']) {
                    $additions[$nextCost] = ['cost' => $nextCost, 'value' => $value, 'item' => (string) $id, 'previous' => $previous];
                }
            }
            $costs = $frontier + $additions;
            ksort($costs, SORT_NUMERIC);
            $next = [];
            $bestValue = -1;
            foreach ($costs as $spent => $_) {
                $state = $additions[$spent] ?? $states[$frontier[$spent]];
                if ($state['value'] <= $bestValue) {
                    continue;
                }
                if (isset($additions[$spent])) {
                    if (count($states) === $this->maxStates) {
                        return $this->result('resource_limit', 'state_limit', $remaining, count($states));
                    }
                    $next[$spent] = count($states);
                    $states[] = $state;
                } else {
                    $next[$spent] = $frontier[$spent];
                }
                $bestValue = $state['value'];
            }
            $frontier = $next;
        }
        $best = $states[end($frontier)];
        $selected = [];
        for ($state = $best; $state['previous'] !== null; $state = $states[$state['previous']]) {
            $selected[] = $state['item'];
        }
        sort($unknown, SORT_STRING);

        return $this->result($unknown ? 'incomplete_data' : 'selected', $unknown ? 'unknown_item_cost' : null, $remaining, count($states), $selected, $best['cost'], $best['value'], ['ids' => $unknown]);
    }

    private function nonnegative(mixed $value): void
    {
        if (! is_int($value) || $value < 0) {
            throw new InvalidArgumentException('Knapsack costs and utilities must be nonnegative integers.');
        }
    }

    private function result(string $status, ?string $reason, ?int $remaining, int $states = 0, array $ids = [], ?int $cost = null, ?int $value = null, array $details = []): array
    {
        return ['status' => $status, 'reason' => $reason, 'details' => $details, 'remaining_activity_budget_minor' => $remaining,
            'selected_ids' => $ids, 'cost_minor' => $cost, 'utility' => $value, 'states' => $states];
    }
}
