<?php

namespace Tests\Unit;

use App\Algorithms\TwoOpt;
use App\Data\DirectedTravelMatrix;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class TwoOptTest extends TestCase
{
    public function test_improving_directed_route_matches_small_exhaustive_oracle(): void
    {
        $raw = [
            's' => ['a' => 5, 'b' => 2, 'c' => 15],
            'a' => ['b' => 10, 'c' => 1, 't' => 2],
            'b' => ['a' => 2, 'c' => 8, 't' => 11],
            'c' => ['a' => 40, 'b' => 40, 't' => 2],
        ];
        $permutations = [['a', 'b', 'c'], ['a', 'c', 'b'], ['b', 'a', 'c'], ['b', 'c', 'a'], ['c', 'a', 'b'], ['c', 'b', 'a']];
        $oracle = min(array_map(fn ($order) => $raw['s'][$order[0]] + $raw[$order[0]][$order[1]] + $raw[$order[1]][$order[2]] + $raw[$order[2]]['t'], $permutations));
        $matrix = $this->matrix($raw);
        $locations = ['a' => 'a', 'b' => 'b', 'c' => 'c'];
        $callback = fn ($order) => array_diff(['a', 'b', 'c'], $order) === [];
        $optimizer = new TwoOpt;

        $result = $optimizer->improve(['a', 'b', 'c'], $locations, $matrix, 's', 't', $callback);

        $this->assertSame(25.0, $result['initial_cost']);
        $this->assertSame((float) $oracle, $result['final_cost']);
        $this->assertSame(['b', 'a', 'c'], $result['order']);
        $this->assertSame([['first' => 0, 'last' => 1, 'before' => 25.0, 'after' => 7.0]], $result['swaps']);
        $this->assertSame(4, $result['moves']);
        $this->assertSame($result, $optimizer->improve(['a', 'b', 'c'], $locations, $matrix, 's', 't', $callback));
        $this->assertSame([], $optimizer->improve(['a', 'b', 'c'], $locations, $matrix, 's', 't', $callback, [0 => 'a'])['swaps']);
        $this->assertSame([], $optimizer->improve(['a', 'b', 'c'], $locations, $matrix, 's', 't', fn () => false)['swaps']);
    }

    public function test_rejects_cheap_boundaries_when_the_reversed_internal_leg_is_expensive(): void
    {
        $matrix = $this->matrix(['s' => ['a' => 10, 'b' => 1], 'a' => ['b' => 1, 't' => 1], 'b' => ['a' => 30, 't' => 10]]);

        $result = (new TwoOpt)->improve(['a', 'b'], ['a' => 'a', 'b' => 'b'], $matrix, 's', 't',
            fn () => $this->fail('A worsening candidate must never reach the feasibility callback.'));

        $this->assertSame(21.0, $result['final_cost']);
        $this->assertSame([], $result['swaps']);
    }

    public function test_unreachable_reversal_and_unsupported_incumbent_are_reported_without_changes(): void
    {
        $matrix = $this->matrix(['s' => ['a' => 10, 'b' => 1], 'a' => ['b' => 1, 't' => 1], 'b' => ['a' => null, 't' => 10]]);
        $locations = ['a' => 'a', 'b' => 'b'];

        $reachable = (new TwoOpt)->improve(['a', 'b'], $locations, $matrix, 's', 't', fn () => true);
        $unreachable = (new TwoOpt)->improve(['b', 'a'], $locations, $matrix, 's', 't', fn () => true);

        $this->assertSame(21.0, $reachable['final_cost']);
        $this->assertSame('unsupported_initial_route', $unreachable['reason']);
        $this->assertNull($unreachable['final_cost']);
        $this->assertSame(0.0, (new TwoOpt)->improve([], [], $matrix, 's', null, fn () => true)['final_cost']);
        $this->assertSame(11.0, (new TwoOpt)->improve(['a'], $locations, $matrix, 's', 't', fn () => true)['final_cost']);
    }

    public function test_duplicate_visits_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new TwoOpt)->improve(['a', 'a'], ['a' => 'a'], new DirectedTravelMatrix([]), 's', null, fn () => true);
    }

    private function matrix(array $values): DirectedTravelMatrix
    {
        return new DirectedTravelMatrix(array_map(fn ($row) => array_map(
            fn ($cost) => $cost === null ? null : ['seconds' => $cost, 'meters' => $cost * 10], $row,
        ), $values));
    }
}
