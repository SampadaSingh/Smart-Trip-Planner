<?php

namespace Tests\Unit;

use App\Algorithms\Knapsack;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class KnapsackTest extends TestCase
{
    public function test_sparse_selection_matches_exhaustive_small_subsets(): void
    {
        $selector = new Knapsack;
        for ($fixture = 0; $fixture < 16; $fixture++) {
            $items = [];
            for ($index = 0; $index < 7; $index++) {
                $items[chr(ord('a') + $index)] = ['cost_minor' => ($fixture * $index + $index * $index + 3) % 8, 'utility' => 1 + (($fixture + 7) * ($index + 2) % 11)];
            }
            $capacity = $fixture + 2;
            $expected = $this->exhaustive($items, $capacity);

            $result = $selector->select(array_reverse($items, true), $capacity + 9, ['mandatory' => 7, 'fixed' => 2]);

            $this->assertSame('selected', $result['status']);
            $this->assertSame($expected, [$result['selected_ids'], $result['cost_minor'], $result['utility']]);
            $this->assertSame($result['selected_ids'], array_values(array_unique($result['selected_ids'])));
        }
    }

    public function test_exhausted_budget_keeps_each_positive_free_item_once(): void
    {
        $result = (new Knapsack)->select([
            'b' => ['cost_minor' => 0, 'utility' => 3],
            'a' => ['cost_minor' => 0, 'utility' => 2],
            'extra' => ['cost_minor' => 1, 'utility' => 100],
            'irrelevant' => ['cost_minor' => 0, 'utility' => 0],
        ], 5, ['mandatory' => 5]);

        $this->assertSame(['a', 'b'], $result['selected_ids']);
        $this->assertSame(0, $result['remaining_activity_budget_minor']);
        $this->assertSame(0, $result['cost_minor']);
        $this->assertSame(5, $result['utility']);
        $this->assertSame(3, $result['states']);
    }

    public function test_exact_fit_uses_lower_cost_then_lexical_id_for_ties(): void
    {
        $result = (new Knapsack)->select([
            'b' => ['cost_minor' => 2, 'utility' => 4],
            'a' => ['cost_minor' => 2, 'utility' => 4],
            'too_expensive' => ['cost_minor' => 3, 'utility' => 10],
        ], 2, []);

        $this->assertSame(['a'], $result['selected_ids']);
        $this->assertSame(2, $result['cost_minor']);
        $this->assertSame([], (new Knapsack)->select([], 0, [])['selected_ids']);
        $this->assertSame(['z'], (new Knapsack)->select([
            'a' => ['cost_minor' => 2, 'utility' => 4], 'z' => ['cost_minor' => 1, 'utility' => 4],
        ], 2, [])['selected_ids']);
    }

    public function test_reports_unknown_and_excess_reserves_and_keeps_unknown_optional_costs_out(): void
    {
        $selector = new Knapsack;
        $items = ['unknown' => ['cost_minor' => null, 'utility' => 3]];

        $this->assertSame('reserve_exceeds_budget', $selector->select($items, 5, ['mandatory' => 6])['reason']);
        $this->assertSame('unknown_reserve_cost', $selector->select($items, 5, ['mandatory' => null])['reason']);
        $this->assertSame('unknown_item_cost', $selector->select($items, 5, ['mandatory' => 0])['reason']);
    }

    public function test_state_limit_produces_an_explicit_diagnostic(): void
    {
        $result = (new Knapsack(maxStates: 1))->select(['a' => ['cost_minor' => 1, 'utility' => 1]], 5, []);

        $this->assertSame('state_limit', $result['reason']);
        $this->assertSame(1, $result['states']);
        $this->assertNull($result['utility']);
    }

    public function test_rejects_negative_values(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new Knapsack)->select(['a' => ['cost_minor' => -1, 'utility' => 1]], 5, []);
    }

    private function exhaustive(array $items, int $capacity): array
    {
        $ids = array_keys($items);
        $best = [[], 0, 0];
        for ($mask = 0; $mask < (1 << count($ids)); $mask++) {
            $chosen = [];
            $cost = $utility = 0;
            foreach ($ids as $index => $id) {
                if ($mask & (1 << $index)) {
                    $chosen[] = $id;
                    $cost += $items[$id]['cost_minor'];
                    $utility += $items[$id]['utility'];
                }
            }
            if ($cost <= $capacity && ([-$utility, $cost, implode('', $chosen)] < [-$best[2], $best[1], implode('', $best[0])])) {
                $best = [$chosen, $cost, $utility];
            }
        }

        return $best;
    }
}
