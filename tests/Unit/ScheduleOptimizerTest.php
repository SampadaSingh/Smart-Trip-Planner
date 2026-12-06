<?php

namespace Tests\Unit;

use App\Algorithms\ScheduleOptimizer;
use App\Algorithms\TwoOpt;
use App\Data\DirectedTravelMatrix;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

class ScheduleOptimizerTest extends TestCase
{
    private const DATE = '2026-12-07';

    public function test_sequential_arrivals_follow_prior_departure_travel_and_edited_visit_duration(): void
    {
        $date = self::DATE;
        $hours = ['timezone' => 'Asia/Kathmandu', 'dates' => [$date => [[$this->at('07:00'), $this->at('12:00')]]]];
        $visit = fn (string $location, int $minutes) => [
            'location' => $location, 'destination' => 'local', 'seconds' => $minutes * 60,
            'cost_minor' => 0, 'mandatory' => true, 'hours' => $hours,
        ];
        $constraints = ['timezone' => 'Asia/Kathmandu', 'budget_minor' => 0,
            'days' => [$date => ['start' => '07:00', 'end' => '12:00', 'origin' => 'a']],
            'visits' => ['a' => $visit('a', 30), 'b' => $visit('b', 45), 'c' => $visit('c', 60)]];
        $matrix = new DirectedTravelMatrix([
            'a' => ['b' => ['seconds' => 3600, 'meters' => 10000, 'cost_minor' => 0],
                'c' => ['seconds' => 1800, 'meters' => 5000, 'cost_minor' => 0]],
            'b' => ['c' => ['seconds' => 900, 'meters' => 2500, 'cost_minor' => 0]],
            'c' => ['b' => ['seconds' => 900, 'meters' => 2500, 'cost_minor' => 0]],
        ]);
        $scheduler = new ScheduleOptimizer(maxRepairs: 0);
        $first = $scheduler->optimize($constraints, [$date => ['a', 'b', 'c']], $matrix);
        $this->assertSame('feasible', $first['status']);
        $visits = array_values(array_filter($first['timeline'][$date], fn ($event) => $event['type'] === 'visit'));
        $this->assertSame([$this->at('07:00'), $this->at('08:30'), $this->at('09:30')], array_column($visits, 'start'));
        $this->assertSame([$this->at('07:30'), $this->at('09:15'), $this->at('10:30')], array_column($visits, 'end'));

        $constraints['visits']['a']['seconds'] = 3600;
        $edited = $scheduler->optimize($constraints, [$date => ['a', 'b', 'c']], $matrix);
        $visits = array_values(array_filter($edited['timeline'][$date], fn ($event) => $event['type'] === 'visit'));
        $this->assertSame([$this->at('07:00'), $this->at('09:00'), $this->at('10:00')], array_column($visits, 'start'));
        $reordered = $scheduler->optimize($constraints, [$date => ['a', 'c', 'b']], $matrix);
        $this->assertSame(['a', 'c', 'b'], array_column(array_filter($reordered['timeline'][$date], fn ($event) => $event['type'] === 'visit'), 'id'));
        $this->assertSame('feasible', $reordered['status']);
        $constraints['days'][$date]['end'] = '09:00';
        $late = $scheduler->optimize($constraints, [$date => ['a', 'b', 'c']], $matrix);
        $this->assertSame('infeasible', $late['status']);
    }

    public function test_wait_break_travel_endpoint_and_complete_party_cost_use_the_dated_windows(): void
    {
        [$constraints, $matrix] = $this->fixture();
        $optimizer = new ScheduleOptimizer;

        $result = $optimizer->optimize($constraints, [self::DATE => ['a']], $matrix);

        $this->assertSame('feasible', $result['status']);
        $this->assertSame([], $result['reasons']);
        $this->assertSame(2080, $result['total_cost_minor']);
        $this->assertSame(541, $result['days'][self::DATE]['travel_seconds']);
        $this->assertSame(31, $result['days'][self::DATE]['walking_meters']);
        $this->assertSame(3, $result['day_states']);
        $this->assertSame(0, $result['repairs_attempted']);
        $day = $result['timeline'][self::DATE];
        $this->assertSame(['travel', 'wait', 'visit', 'travel', 'wait', 'break', 'travel'], array_column($day, 'type'));
        $this->assertSame($this->at('09:00'), $day[2]['start']);
        $this->assertSame($this->at('09:45'), $day[5]['start']);
        $this->assertSame($this->at('10:03'), $day[6]['end']);
        $this->assertSame('s', $day[6]['to']);
        $validation = $optimizer->validate($constraints, $result['timeline'], $matrix);
        $this->assertSame('feasible', $validation['status']);
        $this->assertSame(2080, $validation['total_cost_minor']);
        $this->assertSame($result, $optimizer->optimize($constraints, [self::DATE => ['a']], $matrix));
    }

    public function test_validator_recalculates_tampered_travel_breaks_endpoints_and_budget(): void
    {
        [$constraints, $matrix] = $this->fixture();
        $optimizer = new ScheduleOptimizer;
        $timeline = $optimizer->optimize($constraints, [self::DATE => ['a']], $matrix)['timeline'];
        $timeline[self::DATE][0]['end']--;
        $timeline[self::DATE][0]['cost_minor'] = 0;
        array_pop($timeline[self::DATE]);
        array_pop($timeline[self::DATE]);
        $constraints['budget_minor'] = 1400;

        $result = $optimizer->validate($constraints, $timeline, $matrix);

        $this->assertSame('infeasible', $result['status']);
        $this->assertSame(['travel_duration', 'unrecorded_wait', 'break_missing', 'endpoint_missing', 'budget_exceeded'], array_column($result['reasons'], 'code'));
        $this->assertSame(1620, $result['known_cost_minor']);
        $this->assertNull($result['total_cost_minor']);
    }

    public function test_overnight_visit_uses_attraction_timezone_and_a_closure_suppresses_next_day_hours(): void
    {
        $date = self::DATE;
        $tomorrow = '2026-12-08';
        $midnight = $this->at('00:00', $tomorrow);
        $constraints = [
            'timezone' => 'UTC', 'budget_minor' => 0,
            'days' => [$date => ['start' => '17:00', 'end' => '20:00', 'origin' => 'a', 'endpoint' => 'a']],
            'visits' => ['a' => [
                'location' => 'a', 'destination' => 'local', 'seconds' => 1800, 'cost_minor' => 0, 'mandatory' => true,
                'lock' => ['date' => $date, 'start' => $this->at('23:50')],
                'hours' => ['timezone' => 'Asia/Kathmandu', 'dates' => [
                    $date => [[$this->at('22:00'), $midnight]],
                    $tomorrow => [[$midnight, $this->at('02:00', $tomorrow)]],
                ]],
            ]],
        ];
        $matrix = new DirectedTravelMatrix([]);
        $optimizer = new ScheduleOptimizer;

        $open = $optimizer->optimize($constraints, [$date => ['a']], $matrix);
        $constraints['visits']['a']['hours']['dates'][$tomorrow] = [];
        $closed = $optimizer->optimize($constraints, [$date => ['a']], $matrix);
        $independent = $optimizer->validate($constraints, $open['timeline'], $matrix);

        $this->assertSame('feasible', $open['status']);
        $this->assertSame($this->at('00:20', $tomorrow), $open['timeline'][$date][1]['end']);
        $this->assertSame('infeasible', $closed['status']);
        $this->assertSame(['opening_window'], array_column($closed['reasons'], 'code'));
        $this->assertSame(['a'], $closed['orders'][$date]);
        $this->assertSame([], $closed['removed']);
        $this->assertContains('opening_window', array_column($independent['reasons'], 'code'));
    }

    public function test_unknown_hours_costs_legs_and_walks_have_explicit_incomplete_outcomes(): void
    {
        [$constraints, $matrix] = $this->fixture();
        $optimizer = new ScheduleOptimizer(maxRepairs: 0);
        $valid = $optimizer->optimize($constraints, [self::DATE => ['a']], $matrix);
        $unknown = $optimizer->validate($constraints, $valid['timeline'], new DirectedTravelMatrix([]));

        $this->assertSame('incomplete_data', $unknown['status']);
        $this->assertContains('unknown_leg', array_column($unknown['reasons'], 'code'));
        $this->assertNull($unknown['total_cost_minor']);

        $constraints['visits']['a']['walking_meters'] = null;
        $constraints['visits']['a']['cost_minor'] = null;
        $validation = $optimizer->validate($constraints, $valid['timeline'], $matrix);
        $this->assertSame('incomplete_data', $validation['status']);
        $this->assertSame(['unknown_cost', 'unknown_walking_distance'], array_column($validation['reasons'], 'code'));
        $this->assertSame(1680, $validation['known_cost_minor']);

        $constraints['visits']['a']['hours'] = null;
        $plan = $optimizer->optimize($constraints, [self::DATE => ['a']], $matrix);
        $this->assertSame('incomplete_data', $plan['status']);
        $this->assertContains('unknown_opening_hours', array_column($plan['reasons'], 'code'));
        $this->assertNull($plan['total_cost_minor']);
    }

    public function test_repairs_a_closed_first_day_by_moving_the_mandatory_visit_to_an_open_day(): void
    {
        $tomorrow = '2026-12-08';
        $day = ['start' => '08:00', 'end' => '11:00', 'origin' => 's', 'endpoint' => 's'];
        $visit = $this->visit('s', 0, [$tomorrow => [[$this->at('09:00', $tomorrow), $this->at('10:00', $tomorrow)]]]);
        $visit['mandatory'] = true;
        $visit['hours']['dates'][self::DATE] = [];
        $constraints = ['timezone' => 'Asia/Kathmandu', 'budget_minor' => 0,
            'days' => [self::DATE => $day, $tomorrow => $day], 'visits' => ['a' => $visit], 'required_destinations' => ['local' => 1]];
        $optimizer = new ScheduleOptimizer;

        $result = $optimizer->optimize($constraints, [self::DATE => ['a']], new DirectedTravelMatrix([]));

        $this->assertSame('feasible', $result['status']);
        $this->assertSame([self::DATE => [], $tomorrow => ['a']], $result['orders']);
        $this->assertSame(1, $result['repairs_attempted']);
        $this->assertSame([], $result['removed']);
    }

    public function test_removes_only_optional_visits_when_actual_costs_exceed_the_provisional_budget(): void
    {
        $hours = [self::DATE => [[$this->at('08:00'), $this->at('11:00')]]];
        $constraints = [
            'timezone' => 'Asia/Kathmandu', 'budget_minor' => 45, 'fixed_costs_minor' => ['lodging' => 10],
            'days' => [self::DATE => ['start' => '08:00', 'end' => '11:00', 'origin' => 's']],
            'visits' => [
                'mandatory' => $this->visit('s', 30, $hours) + ['mandatory' => true],
                'one' => $this->visit('s', 40, $hours) + ['utility' => 2],
                'two' => $this->visit('s', 40, $hours) + ['utility' => 1],
            ],
        ];

        $result = (new ScheduleOptimizer)->optimize($constraints, [self::DATE => ['two', 'mandatory', 'one']], new DirectedTravelMatrix([]));

        $this->assertSame('feasible', $result['status']);
        $this->assertSame(40, $result['total_cost_minor']);
        $this->assertSame(['two', 'one'], array_column($result['removed'], 'visit'));
        $this->assertSame(['mandatory'], $result['orders'][self::DATE]);
        $this->assertSame(2, $result['repairs_attempted']);
    }

    public function test_bounds_interleaving_states_and_requires_meals_even_on_a_rest_day(): void
    {
        [$constraints, $matrix] = $this->fixture();
        $limited = (new ScheduleOptimizer(maxDayStates: 1, maxRepairs: 0))->optimize($constraints, [self::DATE => ['a']], $matrix);
        $this->assertSame('incomplete_data', $limited['status']);
        $this->assertContains('day_state_limit', array_column($limited['reasons'], 'code'));
        $this->assertSame(1, $limited['day_states']);

        $constraints['days'][self::DATE]['max_visits'] = 0;
        $constraints['visits'] = $constraints['required_destinations'] = [];
        $rest = (new ScheduleOptimizer)->validate($constraints, [self::DATE => []], $matrix);
        $this->assertSame(['break_missing'], array_column($rest['reasons'], 'code'));
    }

    public function test_uses_an_earlier_break_when_visit_first_exceeds_daily_travel_limits(): void
    {
        [$constraints] = $this->fixture();
        $constraints['days'][self::DATE]['max_travel_seconds'] = 90;
        $leg = $this->leg(30, 0, 0);
        $longLeg = $this->leg(300, 0, 0);
        $matrix = new DirectedTravelMatrix([
            's' => ['a' => $longLeg, 'l' => $leg],
            'a' => ['l' => $longLeg, 's' => $leg],
            'l' => ['a' => $leg, 's' => $longLeg],
        ]);
        $constraints['visits']['a']['hours']['dates'][self::DATE][0][1] = $this->at('11:00');

        $result = (new ScheduleOptimizer)->optimize($constraints, [self::DATE => ['a']], $matrix);

        $this->assertSame('feasible', $result['status']);
        $this->assertSame(90, $result['days'][self::DATE]['travel_seconds']);
        $this->assertSame(['meal', 'a'], array_column($result['timeline'][self::DATE], 'id'));
        $this->assertSame(5, $result['day_states']);
    }

    public function test_repairs_fixed_anchor_order_and_rejects_missing_or_duplicated_locked_visits(): void
    {
        $date = self::DATE;
        $hours = [$date => [[$this->at('08:00'), $this->at('11:00')]]];
        $constraints = [
            'timezone' => 'Asia/Kathmandu', 'budget_minor' => 0,
            'days' => [$date => ['start' => '08:00', 'end' => '11:00', 'origin' => 's', 'anchors' => ['a', 'b']]],
            'visits' => ['a' => $this->visit('s', 0, $hours), 'b' => $this->visit('s', 0, $hours)],
        ];
        $optimizer = new ScheduleOptimizer;
        $matrix = new DirectedTravelMatrix([]);
        $valid = $optimizer->optimize($constraints, [$date => ['b', 'a']], $matrix);
        $altered = $valid['timeline'];
        $altered[$date][1]['id'] = 'a';

        $result = $optimizer->validate($constraints, $altered, $matrix);

        $this->assertSame('feasible', $valid['status']);
        $this->assertSame(['a', 'b'], $valid['orders'][$date]);
        $this->assertSame('infeasible', $result['status']);
        $this->assertSame(['duplicate_visit', 'anchor_order', 'required_visit_missing'], array_column($result['reasons'], 'code'));
    }

    public function test_rejects_faster_two_opt_move_that_misses_the_mandatory_opening_window(): void
    {
        $date = self::DATE;
        $constraints = [
            'timezone' => 'Asia/Kathmandu', 'budget_minor' => 0,
            'days' => [$date => ['start' => '08:00', 'end' => '11:00', 'origin' => 's', 'endpoint' => 's']],
            'visits' => [
                'a' => $this->visit('a', 0, [$date => [[$this->at('08:00'), $this->at('08:40')]]]) + ['mandatory' => true],
                'b' => $this->visit('b', 0, [$date => [[$this->at('08:00'), $this->at('11:00')]]]),
            ],
        ];
        $matrix = new DirectedTravelMatrix([
            's' => ['a' => $this->leg(300, 0, 0), 'b' => $this->leg(60, 0, 0)],
            'a' => ['b' => $this->leg(300, 0, 0), 's' => $this->leg(60, 0, 0)],
            'b' => ['a' => $this->leg(60, 0, 0), 's' => $this->leg(300, 0, 0)],
        ]);
        $scheduler = new ScheduleOptimizer(maxRepairs: 0);
        $candidate = fn ($order) => $scheduler->optimize($constraints, [$date => $order], $matrix);
        $optimizer = new TwoOpt;
        $locations = ['a' => 'a', 'b' => 'b'];

        $rejected = $optimizer->improve(['a', 'b'], $locations, $matrix, 's', 's', fn ($order) => $candidate($order)['status'] === 'feasible');
        $constraints['visits']['a']['hours']['dates'][$date][0][1] = $this->at('09:30');
        $accepted = $optimizer->improve(['a', 'b'], $locations, $matrix, 's', 's',
            fn ($order) => $scheduler->optimize($constraints, [$date => $order], $matrix)['status'] === 'feasible');

        $this->assertSame('feasible', $candidate(['a', 'b'])['status']);
        $this->assertSame('infeasible', $candidate(['b', 'a'])['status']);
        $this->assertSame(900.0, $rejected['final_cost']);
        $this->assertSame(['b', 'a'], $accepted['order']);
        $this->assertSame(180.0, $accepted['final_cost']);
        $timeline = $scheduler->optimize($constraints, [$date => $accepted['order']], $matrix)['timeline'];
        $this->assertSame('feasible', $scheduler->validate($constraints, $timeline, $matrix)['status']);
    }

    private function fixture(): array
    {
        $day = [
            'start' => '08:00', 'end' => '11:00', 'origin' => 's', 'endpoint' => 's', 'max_walking_meters' => 31,
            'breaks' => ['meal' => ['location' => 'l', 'earliest' => '09:45', 'latest' => '10:15', 'seconds' => 900, 'cost_minor' => 300]],
        ];
        $matrix = new DirectedTravelMatrix([
            's' => ['a' => $this->leg(300, 100, 5)],
            'a' => ['l' => $this->leg(60.25, 120, 7)],
            'l' => ['s' => $this->leg(180, 160, 9)],
        ]);
        $constraints = [
            'timezone' => 'Asia/Kathmandu', 'days' => [self::DATE => $day], 'budget_minor' => 2080,
            'fixed_costs_minor' => ['lodging' => 1000],
            'required_destinations' => ['local' => 1],
            'visits' => ['a' => array_replace($this->visit('a', 400, [self::DATE => [[$this->at('09:00'), $this->at('10:00')]]]), ['mandatory' => true, 'walking_meters' => 10])],
        ];

        return [$constraints, $matrix];
    }

    private function visit(string $location, int $cost, array $dates): array
    {
        return ['location' => $location, 'destination' => 'local', 'seconds' => 1800,
            'cost_minor' => $cost, 'walking_meters' => 0, 'hours' => ['timezone' => 'Asia/Kathmandu', 'dates' => $dates]];
    }

    private function leg(float $seconds, int $cost, int $walking): array
    {
        return ['seconds' => $seconds, 'meters' => 1000, 'cost_minor' => $cost, 'walking_meters' => $walking];
    }

    private function at(string $time, string $date = self::DATE): int
    {
        return (new DateTimeImmutable("{$date} {$time}:00 Asia/Kathmandu"))->getTimestamp();
    }
}
