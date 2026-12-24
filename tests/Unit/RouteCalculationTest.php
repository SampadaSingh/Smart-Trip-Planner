<?php

namespace Tests\Unit;

use App\Algorithms\Haversine;
use App\Algorithms\NearestNeighbor;
use App\Algorithms\ScheduleOptimizer;
use App\Algorithms\TwoOpt;
use App\Data\DirectedTravelMatrix;
use App\Services\Planning\SegmentSchedule;
use DateTimeImmutable;
use Tests\TestCase;

/** Route order, directed legs and totals, from the first order to the accepted timetable of a day. */
class RouteCalculationTest extends TestCase
{
    private const DATE = '2026-12-10';

    public function test_directed_road_times_decide_the_order_even_when_the_straight_line_order_differs(): void
    {
        // Near is next to the start but behind a one-way loop; the roads favour the farther place first.
        $matrix = $this->matrix(['start' => ['near' => 900, 'far' => 300], 'near' => ['far' => 900, 'start' => 100], 'far' => ['near' => 200, 'start' => 900]]);
        $points = ['start' => [27.70, 85.30], 'near' => [27.701, 85.30], 'far' => [27.75, 85.30]];
        $this->assertLessThan(Haversine::meters(...$points['start'], ...$points['far']), Haversine::meters(...$points['start'], ...$points['near']));

        $route = (new NearestNeighbor)->order(['near' => 'near', 'far' => 'far'], $matrix, 'start', 'start');

        $this->assertSame(['far', 'near'], $route['order']);
        $this->assertEquals(600, $route['cost']);
        // The same visits the other way round use other directed legs: 900 + 900 + 900.
        $reverse = (new TwoOpt)->improve(['near', 'far'], ['near' => 'near', 'far' => 'far'], $matrix, 'start', 'start', fn () => true);
        $this->assertEquals([2700, 600], [$reverse['initial_cost'], $reverse['final_cost']]);
        $this->assertSame(['far', 'near'], $reverse['order']);
    }

    public function test_a_return_and_an_open_end_are_each_compared_with_their_own_endpoint_rule(): void
    {
        $matrix = $this->matrix(['s' => ['a' => 10, 'b' => 12], 'a' => ['b' => 10, 's' => 90], 'b' => ['a' => 10, 's' => 10]]);
        $locations = ['a' => 'a', 'b' => 'b'];

        $open = (new TwoOpt)->improve(['b', 'a'], $locations, $matrix, 's', null, fn () => true);
        $return = (new TwoOpt)->improve(['b', 'a'], $locations, $matrix, 's', 's', fn () => true);

        $this->assertEquals([22, 20], [$open['initial_cost'], $open['final_cost']]);
        $this->assertEquals([112, 30], [$return['initial_cost'], $return['final_cost']]);
        $this->assertEquals(20, (new NearestNeighbor)->order($locations, $matrix, 's', null)['cost']);
        $this->assertEquals(30, (new NearestNeighbor)->order($locations, $matrix, 's', 's')['cost']);
    }

    public function test_the_usual_order_of_packages_only_breaks_ties_and_never_lengthens_a_shortened_day(): void
    {
        // a, b, c is shortest (400 s). Packages usually visit b first, which takes 430 s: 7.5% longer.
        $legs = ['start' => ['a' => 100, 'b' => 110, 'c' => 300], 'a' => ['b' => 100, 'c' => 110, 'start' => 300],
            'b' => ['a' => 110, 'c' => 100, 'start' => 300], 'c' => ['a' => 300, 'b' => 300, 'start' => 100]];
        $schedule = $this->schedule($legs, ['a', 'b', 'c']);
        $diagnostics = $schedule->improve(new TwoOpt, ['b' => 0.1, 'a' => 0.5, 'c' => 0.9]);

        $this->assertSame(['a', 'b', 'c'], $schedule->orders[self::DATE]);
        $this->assertSame(400, $schedule->results[self::DATE]['travel']);
        $this->assertEquals($diagnostics[self::DATE]['final_cost'], $schedule->results[self::DATE]['travel']);

        // With equal travel the usual order still decides.
        $legs['start']['b'] = 100;
        $legs['b']['a'] = 100;
        $legs['a']['c'] = 100;
        $schedule = $this->schedule($legs, ['a', 'b', 'c']);
        $diagnostics = $schedule->improve(new TwoOpt, ['b' => 0.1, 'a' => 0.5, 'c' => 0.9]);
        $this->assertSame(['b', 'a', 'c'], $schedule->orders[self::DATE]);
        $this->assertSame($schedule->orders[self::DATE], $diagnostics[self::DATE]['order'], 'The record describes the accepted order.');
    }

    public function test_a_kathmandu_day_is_never_longer_than_with_the_earlier_known_good_planner(): void
    {
        // Same input run through commit 90272fc: patan, durbar, swayambhu, boudha, pashupati, garden (it stopped at its pass limit).
        $knownGood = ['seconds' => 6511, 'meters' => 33826, 'cost_minor' => 3380];
        $points = ['start' => [27.7172, 85.3240], 'swayambhu' => [27.7149, 85.2904], 'durbar' => [27.7045, 85.3075], 'patan' => [27.6727, 85.3254],
            'pashupati' => [27.7105, 85.3488], 'boudha' => [27.7215, 85.3620], 'garden' => [27.7142, 85.3145]];
        $legs = [];
        foreach ($points as $from => $a) {
            foreach ($points as $to => $b) {
                if ($from !== $to) {
                    // Roads at 20 km/h, 15% slower westwards.
                    $meters = (int) round(111_000 * 1.4 * hypot($a[0] - $b[0], ($a[1] - $b[1]) * 0.885));
                    $legs[$from][$to] = ['seconds' => (int) round($meters * 0.18 * ($b[1] < $a[1] ? 1.15 : 1)), 'meters' => $meters, 'cost_minor' => intdiv($meters, 10)];
                }
            }
        }
        $matrix = new DirectedTravelMatrix($legs);
        $order = ['boudha', 'swayambhu', 'patan', 'durbar', 'pashupati', 'garden'];
        $schedule = $this->schedule($matrix, $order);

        $diagnostics = $schedule->improve(new TwoOpt, ['swayambhu' => 0.1, 'durbar' => 0.3, 'patan' => 0.5, 'pashupati' => 0.6, 'boudha' => 0.8, 'garden' => 0.9])[self::DATE];

        $accepted = $schedule->orders[self::DATE];
        $total = ['seconds' => 0, 'meters' => 0, 'cost_minor' => 0];
        foreach ([...$accepted, 'start'] as $index => $to) {
            $leg = $matrix->leg($index ? $accepted[$index - 1] : 'start', $to);
            foreach ($total as $metric => $_) {
                $total[$metric] += (int) $leg[$metric];
            }
        }
        $this->assertSame(['garden', 'swayambhu', 'durbar', 'patan', 'pashupati', 'boudha'], $accepted);
        $this->assertSame(['seconds' => 5227, 'meters' => 27539, 'cost_minor' => 2750], $total);
        foreach ($knownGood as $metric => $value) {
            $this->assertLessThan($value, $total[$metric], $metric);
        }
        $this->assertEquals([$total['seconds'], $total['seconds']], [$diagnostics['final_cost'], $schedule->results[self::DATE]['travel']]);
        $this->assertSame($this->shortest($order, $matrix), $total['seconds']);
        $this->assertSame('no_improving_feasible_move', $diagnostics['reason']);
    }

    public function test_optimizing_a_day_finds_a_reversal_that_neighbour_swaps_cannot_reach(): void
    {
        [$legs, $order] = $this->line();
        $matrix = $this->matrix($legs);

        $result = (new ScheduleOptimizer)->optimizeDay($this->constraints($order), [self::DATE => $order], self::DATE, $matrix);

        $this->assertSame('feasible', $result['status']);
        $optimization = $result['optimization'];
        $best = $this->shortest($order, $matrix);
        $this->assertSame($best, $result['days'][self::DATE]['travel_seconds']);
        $this->assertSame($order, $optimization['before']['order']);
        $this->assertSame($result['orders'][self::DATE], $optimization['after']['order']);
        $this->assertSame($best, $optimization['after']['travel_seconds']);
        $this->assertGreaterThan($best, $optimization['before']['travel_seconds']);
        $this->assertNotEmpty($optimization['swaps']);
        $this->assertTrue($optimization['improved']);
    }

    public function test_optimizing_an_already_shortest_day_changes_nothing_and_says_why(): void
    {
        $matrix = $this->matrix(['start' => ['a' => 100, 'b' => 200], 'a' => ['b' => 100, 'start' => 100], 'b' => ['a' => 100, 'start' => 100]]);
        $result = (new ScheduleOptimizer)->optimizeDay($this->constraints(['a', 'b']), [self::DATE => ['a', 'b']], self::DATE, $matrix);

        $this->assertFalse($result['optimization']['improved']);
        $this->assertSame('no_improving_feasible_move', $result['optimization']['reason']);
        $this->assertSame($result['optimization']['before'], $result['optimization']['after']);
        $this->assertSame([], $result['optimization']['swaps']);
    }

    public function test_a_shorter_day_is_refused_for_hours_locked_times_anchors_and_the_day_limit(): void
    {
        // b, a is much shorter than a, b.
        $matrix = $this->matrix(['start' => ['a' => 1800, 'b' => 60], 'a' => ['b' => 1800, 'start' => 60], 'b' => ['a' => 60, 'start' => 1800]]);
        $order = ['a', 'b'];
        $free = $this->constraints($order);
        $optimize = fn (array $constraints, array $anchors = []) => (new ScheduleOptimizer)
            ->optimizeDay($constraints, [self::DATE => $order], self::DATE, $matrix, $anchors);
        $this->assertSame(['b', 'a'], $optimize($free)['orders'][self::DATE]);

        $hours = $free;
        $hours['visits']['a']['hours']['dates'][self::DATE] = [[$this->at('08:00'), $this->at('09:35')]];
        $locked = $free;
        $locked['visits']['a']['lock'] = ['date' => self::DATE, 'start' => $this->at('08:30')];
        $anchored = $free;
        $anchored['days'][self::DATE]['anchors'] = ['a', 'b'];
        foreach (['hours' => $optimize($hours), 'locked' => $optimize($locked), 'anchor' => $optimize($anchored), 'fixed position' => $optimize($free, [0 => 'a'])] as $case => $result) {
            $this->assertSame('feasible', $result['status'], $case);
            $this->assertSame($order, $result['orders'][self::DATE], $case);
            $this->assertFalse($result['optimization']['improved'], $case);
        }

        $short = $free;
        $short['days'][self::DATE]['end'] = '09:30';
        $result = $optimize($short);
        $this->assertNotSame('feasible', $result['status']);
        $this->assertNull($result['optimization']['after']);
        $this->assertSame('no_feasible_order', $result['optimization']['reason']);
    }

    /** Places on a line, visited in a zigzag. @return array{array, list<string>} */
    private function line(): array
    {
        $at = ['start' => 0, 'a' => 1, 'b' => 2, 'c' => 3, 'd' => 4, 'e' => 5, 'f' => 6];
        $legs = [];
        foreach ($at as $from => $x) {
            foreach ($at as $to => $y) {
                if ($from !== $to) {
                    // 7% slower backwards, so direction matters.
                    $legs[$from][$to] = ($y < $x ? 107 : 100) * abs($x - $y);
                }
            }
        }

        return [$legs, ['d', 'e', 'f', 'a', 'b', 'c']];
    }

    private function shortest(array $ids, DirectedTravelMatrix $matrix): int
    {
        $best = PHP_INT_MAX;
        $walk = function (array $path, array $left) use (&$walk, &$best, $matrix) {
            if (! $left) {
                $cost = 0;
                foreach ([...$path, 'start'] as $index => $to) {
                    $cost += (int) $matrix->leg($index ? $path[$index - 1] : 'start', $to)['seconds'];
                }
                $best = min($best, $cost);
            }
            foreach ($left as $index => $id) {
                $walk([...$path, $id], array_values(array_diff_key($left, [$index => 1])));
            }
        };
        $walk([], $ids);

        return $best;
    }

    private function schedule(array|DirectedTravelMatrix $legs, array $order): SegmentSchedule
    {
        $constraints = $this->constraints($order);
        $visits = array_map(fn ($visit) => $visit + ['tier' => 1, 'latitude' => 27.7, 'longitude' => 85.3], $constraints['visits']);
        $day = $constraints['days'][self::DATE] + ['rest' => false, 'transfer' => false];
        $schedule = new SegmentSchedule(new ScheduleOptimizer, is_array($legs) ? $this->matrix($legs) : $legs, 'Asia/Kathmandu', [self::DATE => $day], $visits, 1_000_000, 1_000_000, 500);
        $schedule->plan([self::DATE => $order]);

        return $schedule;
    }

    private function constraints(array $ids): array
    {
        $visit = fn (string $id) => ['location' => $id, 'destination' => 'city', 'seconds' => 3600, 'cost_minor' => 0, 'mandatory' => false, 'utility' => 1,
            'hours' => ['timezone' => 'Asia/Kathmandu', 'dates' => [self::DATE => [[$this->at('08:00'), $this->at('20:00')]]]]];

        return ['timezone' => 'Asia/Kathmandu', 'budget_minor' => 1_000_000, 'visits' => array_combine($ids, array_map($visit, $ids)),
            'days' => [self::DATE => ['start' => '08:00', 'end' => '20:00', 'origin' => 'start', 'endpoint' => 'start', 'destination' => 'city', 'max_visits' => 8, 'breaks' => []]]];
    }

    private function matrix(array $seconds): DirectedTravelMatrix
    {
        return new DirectedTravelMatrix(array_map(fn ($row) => array_map(fn ($value) => $value === null ? null
            : ['seconds' => $value, 'meters' => $value * 10, 'cost_minor' => $value], $row), $seconds));
    }

    private function at(string $time): int
    {
        return (new DateTimeImmutable(self::DATE.' '.$time.' Asia/Kathmandu'))->getTimestamp();
    }
}
