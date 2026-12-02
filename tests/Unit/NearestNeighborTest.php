<?php

namespace Tests\Unit;

use App\Algorithms\NearestNeighbor;
use App\Data\DirectedTravelMatrix;
use PHPUnit\Framework\TestCase;

class NearestNeighborTest extends TestCase
{
    public function test_backtracks_when_the_cheapest_leg_strands_a_required_visit(): void
    {
        $leg = fn ($seconds) => ['seconds' => $seconds, 'meters' => $seconds * 10];
        $matrix = new DirectedTravelMatrix([
            's' => ['a' => $leg(1), 'b' => $leg(3), 'c' => $leg(1)],
            'a' => ['b' => null, 'c' => $leg(2), 't' => $leg(8)],
            'b' => ['a' => $leg(2), 'c' => null],
            'c' => ['t' => $leg(4)],
        ]);
        $router = new NearestNeighbor;

        $result = $router->order(['c' => 'c', 'a' => 'a', 'b' => 'b'], $matrix, 's', 't', [2 => 'c']);

        $this->assertSame('complete', $result['status']);
        $this->assertSame(['b', 'a', 'c'], $result['order']);
        $this->assertSame(11.0, $result['cost']);
        $this->assertSame(4, $result['attempts']);
        $this->assertSame($result, $router->order(['a' => 'a', 'b' => 'b', 'c' => 'c'], $matrix, 's', 't', [2 => 'c']));
    }

    public function test_returns_an_incomplete_prefix_with_distinct_unknown_and_unreachable_endpoints(): void
    {
        $router = new NearestNeighbor;
        $road = ['s' => ['a' => ['seconds' => 10, 'meters' => 1]]];

        $unreachable = $router->order(['a' => 'a'], new DirectedTravelMatrix($road + ['a' => ['t' => null]]), 's', 't');
        $unknown = $router->order(['a' => 'a'], new DirectedTravelMatrix($road), 's', 't');

        $this->assertSame('incomplete', $unreachable['status']);
        $this->assertSame('unreachable_route', $unreachable['reason']);
        $this->assertSame(['a'], $unreachable['order']);
        $this->assertNull($unreachable['cost']);
        $this->assertSame('unknown_leg', $unknown['reason']);
        $this->assertSame(10.0, $router->order(['a' => 'a'], new DirectedTravelMatrix($road), 's', null)['cost']);
        $this->assertSame(0.0, $router->order([], new DirectedTravelMatrix([]), 's', 's')['cost']);
    }

    public function test_preserves_the_return_endpoint_and_breaks_cost_ties_lexically(): void
    {
        $leg = ['seconds' => 1, 'meters' => 10];
        $matrix = new DirectedTravelMatrix([
            's' => ['a' => $leg, 'b' => $leg],
            'a' => ['b' => $leg, 's' => $leg],
            'b' => ['a' => $leg, 's' => $leg],
        ]);

        $result = (new NearestNeighbor)->order(['2' => 'b', '10' => 'a'], $matrix, 's', 's', objective: 'meters');
        $limited = (new NearestNeighbor(maxAttempts: 1))->order(['2' => 'b', '10' => 'a'], $matrix, 's', 's');

        $this->assertSame(['10', '2'], $result['order']);
        $this->assertSame(30.0, $result['cost']);
        $this->assertSame('attempt_limit', $limited['reason']);
        $this->assertSame(['2'], $limited['unvisited']);
    }
}
